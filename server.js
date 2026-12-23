require('dotenv').config();
const express = require('express');
const http = require('http');
const path = require('path');
const crypto = require('crypto');
const { createClient } = require('@libsql/client');
const { Server } = require('socket.io');

const app = express();
const server = http.createServer(app);
const io = new Server(server);

const PORT = Number(process.env.PORT) || 3000;
const BASE_URL = process.env.BASE_URL || `http://localhost:${PORT}`;
const ADMIN_PASSWORD = process.env.ADMIN_PASSWORD || 'admin123';
const IS_DEV = process.env.NODE_ENV !== 'production';
const MP_ACCESS_TOKEN = (process.env.MP_ACCESS_TOKEN && process.env.MP_ACCESS_TOKEN !== 'seu_token_aqui')
  ? process.env.MP_ACCESS_TOKEN.trim()
  : '';

// Regras financeiras e de partida
const RAKE_PERCENT = 0.15;
const ALLOWED_FEES_1V1 = [2, 5, 10, 25, 50];
const ALLOWED_FEES_TOURNEY = [5, 10, 25];
const TURN_DURATION_MS = 15000;
const MAX_CONSECUTIVE_TIMEOUTS = 3;

const BOT_NAMES = ['Bot Carlos', 'Bot Ana', 'Bot Marcos', 'Bot Sofia'];

// ==================== BANCO DE DADOS TURSO / LIBSQL ====================

const db = createClient({
  url: process.env.TURSO_DATABASE_URL || 'file:database.sqlite',
  authToken: process.env.TURSO_AUTH_TOKEN || undefined
});

async function queryOne(sql, args = []) {
  const res = await db.execute({ sql, args });
  return res.rows[0] || null;
}

async function queryAll(sql, args = []) {
  const res = await db.execute({ sql, args });
  return res.rows;
}

async function execSql(sql, args = []) {
  return db.execute({ sql, args });
}

async function initDatabase() {
  await execSql(`
    CREATE TABLE IF NOT EXISTS users (
      id TEXT PRIMARY KEY,
      name TEXT UNIQUE,
      balance REAL,
      password_hash TEXT,
      cpf TEXT UNIQUE,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )
  `);

  await execSql(`
    CREATE TABLE IF NOT EXISTS transactions (
      id TEXT PRIMARY KEY,
      user_id TEXT,
      type TEXT,
      amount REAL,
      status TEXT,
      pix_key TEXT,
      mp_payment_id TEXT,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )
  `);

  await execSql(`
    CREATE TABLE IF NOT EXISTS system_ledger (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      tourney_id TEXT,
      rake_amount REAL,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )
  `);

  await execSql(`
    CREATE TABLE IF NOT EXISTS match_history (
      id TEXT PRIMARY KEY,
      mode TEXT,
      entry_fee REAL,
      prize_paid REAL,
      winner_id TEXT,
      winner_name TEXT,
      loser_names TEXT,
      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )
  `);

  // Migração segura para bancos existentes
  try { await execSql('ALTER TABLE users ADD COLUMN password_hash TEXT'); } catch {}
  try { await execSql('ALTER TABLE users ADD COLUMN cpf TEXT'); } catch {}
  try { await execSql('CREATE UNIQUE INDEX IF NOT EXISTS idx_users_cpf ON users(cpf)'); } catch {}
}

// Estado em memória
const userSockets = new Map();
const botRegistry = new Map();
const openTables = new Map();
const tournaments = new Map();
const matches = new Map();
const userMatchMap = new Map();

app.use(express.json());
app.use(express.static(path.join(__dirname, 'public')));

// ==================== HELPERS DE SEGURANÇA, CPF E MOEDA ====================

function roundMoney(val) {
  return Math.round(Number(val) * 100) / 100;
}

function hashPassword(password) {
  const salt = crypto.randomBytes(16).toString('hex');
  const hash = crypto.scryptSync(String(password), salt, 64).toString('hex');
  return `${salt}:${hash}`;
}

function verifyPassword(password, stored) {
  if (!stored || !stored.includes(':')) return false;
  const [salt, key] = stored.split(':');
  const keyBuf = Buffer.from(key, 'hex');
  const derived = crypto.scryptSync(String(password), salt, 64);
  if (keyBuf.length !== derived.length) return false;
  return crypto.timingSafeEqual(keyBuf, derived);
}

function normalizeCpf(raw) {
  return String(raw || '').replace(/\D/g, '');
}

function isValidCpf(raw) {
  const cpf = normalizeCpf(raw);
  if (cpf.length !== 11) return false;
  if (/^(\d)\1{10}$/.test(cpf)) return false;

  let sum = 0;
  for (let i = 0; i < 9; i++) sum += Number(cpf[i]) * (10 - i);
  let rev = 11 - (sum % 11);
  if (rev >= 10) rev = 0;
  if (rev !== Number(cpf[9])) return false;

  sum = 0;
  for (let i = 0; i < 10; i++) sum += Number(cpf[i]) * (11 - i);
  rev = 11 - (sum % 11);
  if (rev >= 10) rev = 0;
  return rev === Number(cpf[10]);
}

function maskCpf(cpf) {
  const digits = normalizeCpf(cpf);
  if (digits.length !== 11) return '-';
  return `***.${digits.slice(3, 6)}.${digits.slice(6, 9)}-**`;
}

function sanitizeUser(user) {
  return {
    id: user.id,
    name: user.name,
    balance: roundMoney(user.balance),
    cpf: user.cpf || null,
    maskedCpf: maskCpf(user.cpf)
  };
}

async function getParticipant(id) {
  const bot = botRegistry.get(id);
  if (bot) return bot;
  const user = await queryOne('SELECT id, name, balance, cpf, created_at FROM users WHERE id = ?', [id]);
  return user ? { ...user, isBot: false } : null;
}

function isBotId(id) {
  return botRegistry.has(id);
}

async function getHouseBalance() {
  const row = await queryOne('SELECT COALESCE(SUM(rake_amount), 0) AS total FROM system_ledger');
  return roundMoney(row ? row.total : 0);
}

async function emitWalletUpdate(userId) {
  if (isBotId(userId)) return;
  const [user, houseBalance] = await Promise.all([
    queryOne('SELECT id, name, balance FROM users WHERE id = ?', [userId]),
    getHouseBalance()
  ]);
  const payload = {
    userId,
    balance: user ? roundMoney(user.balance) : 0,
    houseBalance
  };
  const socketId = userSockets.get(userId);
  if (socketId) {
    io.to(socketId).emit('wallet_update', payload);
  }
  io.emit('house_update', { houseBalance });
}

async function getSerializedTables() {
  const list = [];
  for (const t of openTables.values()) {
    const players = await Promise.all(
      t.players.map(async (uid) => {
        const p = await getParticipant(uid);
        return { id: uid, name: p ? p.name : 'Jogador' };
      })
    );
    list.push({
      id: t.id,
      game: t.game,
      mode: t.mode,
      maxPlayers: t.maxPlayers,
      entryFee: t.entryFee,
      totalPot: t.totalPot,
      rake: t.rake,
      prizePool: t.prizePool,
      creatorId: t.creatorId,
      creatorName: t.creatorName,
      players,
      createdAt: t.createdAt
    });
  }
  return list.sort((a, b) => a.entryFee - b.entryFee || a.createdAt - b.createdAt);
}

async function broadcastTablesUpdate() {
  const [tables, houseBalance] = await Promise.all([
    getSerializedTables(),
    getHouseBalance()
  ]);
  io.emit('tables_update', { tables, houseBalance });
}

function findUserOpenTable(userId) {
  for (const t of openTables.values()) {
    if (t.players.includes(userId)) return t;
  }
  return null;
}

// ==================== ROTAS REST DE CONTA, HISTÓRICO E RANKING ====================

app.post('/api/register', async (req, res) => {
  try {
    const { name, cpf, password, adultConfirmed } = req.body || {};
    const cleanName = String(name || '').trim().slice(0, 24);
    const cleanCpf = normalizeCpf(cpf);
    const rawPwd = String(password || '');

    if (cleanName.length < 2) {
      return res.status(400).json({ error: 'Apelido deve ter pelo menos 2 caracteres.' });
    }
    if (!isValidCpf(cleanCpf)) {
      return res.status(400).json({ error: 'CPF inválido. Verifique os 11 dígitos.' });
    }
    if (rawPwd.length < 4) {
      return res.status(400).json({ error: 'A senha deve ter pelo menos 4 caracteres.' });
    }
    if (adultConfirmed === false) {
      return res.status(400).json({ error: 'É obrigatório confirmar ter 18 anos ou mais.' });
    }

    if (await queryOne('SELECT id FROM users WHERE name = ?', [cleanName])) {
      return res.status(409).json({ error: 'Este apelido já está em uso.' });
    }
    if (await queryOne('SELECT id FROM users WHERE cpf = ?', [cleanCpf])) {
      return res.status(409).json({ error: 'Este CPF já possui cadastro.' });
    }

    const id = 'usr_' + crypto.randomBytes(4).toString('hex');
    const pwdHash = hashPassword(rawPwd);
    await execSql(
      'INSERT INTO users (id, name, balance, password_hash, cpf, created_at) VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
      [id, cleanName, 0.00, pwdHash, cleanCpf]
    );
    const user = await queryOne('SELECT id, name, balance, cpf, created_at FROM users WHERE id = ?', [id]);

    return res.json({
      user: sanitizeUser(user),
      houseBalance: await getHouseBalance(),
      isDev: IS_DEV
    });
  } catch (err) {
    return res.status(500).json({ error: 'Erro interno ao criar conta.' });
  }
});

app.post('/api/login', async (req, res) => {
  try {
    const { login, name, password } = req.body || {};
    const identifier = String(login || name || '').trim();
    const rawPwd = String(password || '');

    if (!identifier || !rawPwd) {
      return res.status(400).json({ error: 'Informe apelido/CPF e senha.' });
    }

    const digits = normalizeCpf(identifier);
    let user = await queryOne('SELECT id, name, balance, cpf, password_hash FROM users WHERE name = ?', [identifier]);
    if (!user && digits.length === 11) {
      user = await queryOne('SELECT id, name, balance, cpf, password_hash FROM users WHERE cpf = ?', [digits]);
    }

    if (!user || !verifyPassword(rawPwd, user.password_hash)) {
      return res.status(401).json({ error: 'Apelido/CPF ou senha inválidos.' });
    }

    return res.json({
      user: sanitizeUser(user),
      houseBalance: await getHouseBalance(),
      isDev: IS_DEV
    });
  } catch {
    return res.status(500).json({ error: 'Erro interno ao realizar login.' });
  }
});

app.post('/api/dev/add-test-balance', async (req, res) => {
  if (!IS_DEV) {
    return res.status(403).json({ error: 'Indisponível em produção.' });
  }
  const { userId } = req.body || {};
  const user = await queryOne('SELECT id FROM users WHERE id = ?', [userId]);
  if (!user) return res.status(404).json({ error: 'Usuário não encontrado.' });

  await execSql('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?', [20.00, userId]);
  await emitWalletUpdate(userId);
  const updated = await queryOne('SELECT balance FROM users WHERE id = ?', [userId]);
  return res.json({ success: true, balance: roundMoney(updated.balance) });
});

app.get('/api/transactions/:userId', async (req, res) => {
  const user = await queryOne('SELECT id FROM users WHERE id = ?', [req.params.userId]);
  if (!user) return res.status(404).json({ error: 'Usuário não encontrado.' });
  const transactions = await queryAll(
    'SELECT id, type, amount, status, pix_key, created_at FROM transactions WHERE user_id = ? ORDER BY rowid DESC LIMIT 30',
    [user.id]
  );
  return res.json({ transactions });
});

app.get('/api/matches/history/:userId', async (req, res) => {
  const user = await queryOne('SELECT id, name FROM users WHERE id = ?', [req.params.userId]);
  if (!user) return res.status(404).json({ error: 'Usuário não encontrado.' });

  const pattern = `%, ${user.name},%`;
  const rows = await queryAll(
    `SELECT id, mode, entry_fee, prize_paid, winner_id, winner_name, loser_names, created_at
     FROM match_history
     WHERE winner_id = ? OR (', ' || loser_names || ',') LIKE ?
     ORDER BY rowid DESC
     LIMIT 30`,
    [user.id, pattern]
  );
  return res.json({ history: rows });
});

app.get('/api/ranking', async (req, res) => {
  const ranking = await queryAll(`
    SELECT
      winner_id AS user_id,
      winner_name AS name,
      COUNT(*) AS wins,
      ROUND(COALESCE(SUM(prize_paid), 0), 2) AS total_prize
    FROM match_history
    GROUP BY winner_id, winner_name
    ORDER BY wins DESC, total_prize DESC
    LIMIT 20
  `);
  return res.json({ ranking });
});

// ==================== ROTAS REST DE CARTEIRA E PIX ====================

app.post('/api/pix/deposit', async (req, res) => {
  const { userId, amount } = req.body || {};
  const user = await queryOne('SELECT id, name FROM users WHERE id = ?', [userId]);
  if (!user) return res.status(404).json({ error: 'Usuário não encontrado.' });

  const numAmount = roundMoney(amount);
  if (!Number.isFinite(numAmount) || numAmount < 5.00) {
    return res.status(400).json({ error: 'O depósito mínimo via Pix é de R$ 5,00.' });
  }

  const txId = 'pix_' + crypto.randomBytes(6).toString('hex').toUpperCase();
  await execSql(
    'INSERT INTO transactions (id, user_id, type, amount, status, pix_key, mp_payment_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
    [txId, userId, 'DEPOSIT', numAmount, 'PENDING', null, null]
  );

  if (MP_ACCESS_TOKEN) {
    try {
      const mpRes = await fetch('https://api.mercadopago.com/v1/payments', {
        method: 'POST',
        headers: {
          'Authorization': `Bearer ${MP_ACCESS_TOKEN}`,
          'Content-Type': 'application/json',
          'X-Idempotency-Key': txId
        },
        body: JSON.stringify({
          transaction_amount: numAmount,
          description: `Depósito Domino Cup - ${user.name}`,
          payment_method_id: 'pix',
          notification_url: `${BASE_URL}/api/pix/webhook`,
          external_reference: txId,
          payer: { email: `${user.id}@dominocup.com.br` }
        })
      });

      const mpData = await mpRes.json();
      if (!mpRes.ok) {
        return res.status(502).json({
          error: mpData.message || 'Erro ao criar cobrança Pix no Mercado Pago.'
        });
      }

      const mpPaymentId = String(mpData.id);
      const txData = mpData.point_of_interaction?.transaction_data || {};
      const qrCode = txData.qr_code || '';
      const qrCodeBase64 = txData.qr_code_base64 || null;

      await execSql('UPDATE transactions SET mp_payment_id = ? WHERE id = ?', [mpPaymentId, txId]);

      return res.json({
        txId,
        mpPaymentId,
        amount: numAmount,
        status: 'PENDING',
        payload: qrCode,
        qr_code: qrCode,
        qr_code_base64: qrCodeBase64,
        mode: 'mercadopago'
      });
    } catch {
      return res.status(502).json({ error: 'Falha de comunicação com o Mercado Pago.' });
    }
  }

  const amountStr = numAmount.toFixed(2);
  const payload = `00020126580014BR.GOV.BCB.PIX0136${txId}@dominocup.com.br520400005303986540${amountStr.length}${amountStr}5802BR5910DOMINO CUP6009SAO PAULO62070503***6304ABCD`;

  return res.json({
    txId,
    amount: numAmount,
    status: 'PENDING',
    payload,
    qr_code: payload,
    qr_code_base64: null,
    mode: 'simulation'
  });
});

async function confirmDepositTx(txId) {
  const tx = await db.transaction('write');
  try {
    const resTx = await tx.execute({ sql: 'SELECT * FROM transactions WHERE id = ?', args: [txId] });
    const row = resTx.rows[0];
    if (!row) {
      await tx.rollback();
      return { ok: false, code: 404, error: 'Transação Pix não encontrada.' };
    }
    if (row.status === 'PAID') {
      await tx.rollback();
      return { ok: true, alreadyPaid: true, tx: row };
    }

    const updated = await tx.execute({
      sql: "UPDATE transactions SET status = 'PAID' WHERE id = ? AND status != 'PAID'",
      args: [row.id]
    });
    if (updated.rowsAffected === 0) {
      await tx.rollback();
      return { ok: true, alreadyPaid: true, tx: row };
    }

    await tx.execute({
      sql: 'UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?',
      args: [row.amount, row.user_id]
    });
    const resUser = await tx.execute({
      sql: 'SELECT id, name, balance FROM users WHERE id = ?',
      args: [row.user_id]
    });
    await tx.commit();
    return { ok: true, alreadyPaid: false, tx: row, user: resUser.rows[0] };
  } catch (err) {
    await tx.rollback();
    throw err;
  }
}

app.post('/api/pix/webhook', async (req, res) => {
  try {
    const body = req.body || {};
    let targetTxId = body.txId || null;

    const mpId = body.data?.id || req.query?.['data.id'] || req.query?.id;
    if (!targetTxId && mpId && MP_ACCESS_TOKEN) {
      const mpRes = await fetch(`https://api.mercadopago.com/v1/payments/${mpId}`, {
        headers: { 'Authorization': `Bearer ${MP_ACCESS_TOKEN}` }
      });
      if (!mpRes.ok) {
        return res.status(502).json({ error: 'Erro ao consultar pagamento no Mercado Pago.' });
      }
      const payment = await mpRes.json();
      if (payment.status !== 'approved') {
        return res.json({ received: true, status: payment.status });
      }

      const txByMp = await queryOne('SELECT id FROM transactions WHERE mp_payment_id = ?', [String(mpId)]);
      targetTxId = txByMp ? txByMp.id : payment.external_reference;
    }

    if (!targetTxId) {
      return res.status(400).json({ error: 'txId ou notificação Mercado Pago válida é obrigatória.' });
    }

    const result = await confirmDepositTx(targetTxId);
    if (!result.ok) {
      return res.status(result.code).json({ error: result.error });
    }

    if (!result.alreadyPaid && result.user) {
      await emitWalletUpdate(result.user.id);
    }

    const finalUser = await queryOne('SELECT balance FROM users WHERE id = ?', [result.tx.user_id]);
    return res.json({
      success: true,
      alreadyPaid: result.alreadyPaid,
      txId: result.tx.id,
      userId: result.tx.user_id,
      amount: result.tx.amount,
      balance: finalUser ? roundMoney(finalUser.balance) : 0
    });
  } catch {
    return res.status(500).json({ error: 'Erro interno no processamento do webhook Pix.' });
  }
});

async function processWithdrawTx(userId, pixKey, amount) {
  const tx = await db.transaction('write');
  try {
    const debited = await tx.execute({
      sql: 'UPDATE users SET balance = ROUND(balance - ?, 2) WHERE id = ? AND balance >= ?',
      args: [amount, userId, amount]
    });
    if (debited.rowsAffected === 0) {
      await tx.rollback();
      return { ok: false, code: 400, error: 'Saldo insuficiente para saque.' };
    }

    const txId = 'wd_' + crypto.randomBytes(6).toString('hex').toUpperCase();
    await tx.execute({
      sql: 'INSERT INTO transactions (id, user_id, type, amount, status, pix_key, mp_payment_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
      args: [txId, userId, 'WITHDRAW', amount, 'PROCESSING', pixKey, null]
    });
    const resUser = await tx.execute({
      sql: 'SELECT id, balance FROM users WHERE id = ?',
      args: [userId]
    });
    await tx.commit();
    return { ok: true, txId, user: resUser.rows[0] };
  } catch (err) {
    await tx.rollback();
    throw err;
  }
}

app.post('/api/pix/withdraw', async (req, res) => {
  try {
    const { userId, pixKey, amount, password } = req.body || {};
    const user = await queryOne('SELECT id, password_hash FROM users WHERE id = ?', [userId]);
    if (!user) return res.status(404).json({ error: 'Usuário não encontrado.' });

    if (!password || !verifyPassword(password, user.password_hash)) {
      return res.status(401).json({ error: 'Senha da conta incorreta.' });
    }

    if (!pixKey || !String(pixKey).trim()) {
      return res.status(400).json({ error: 'Informe uma chave Pix válida.' });
    }

    const numAmount = roundMoney(amount);
    if (!Number.isFinite(numAmount) || numAmount < 10.00) {
      return res.status(400).json({ error: 'O saque mínimo é de R$ 10,00.' });
    }

    const cleanKey = String(pixKey).trim();
    const result = await processWithdrawTx(userId, cleanKey, numAmount);
    if (!result.ok) {
      return res.status(result.code).json({ error: result.error });
    }

    await emitWalletUpdate(userId);

    return res.json({
      success: true,
      txId: result.txId,
      status: 'PROCESSING',
      userId,
      pixKey: cleanKey,
      amount: numAmount,
      balance: roundMoney(result.user.balance)
    });
  } catch {
    return res.status(500).json({ error: 'Erro interno ao processar saque.' });
  }
});

// ==================== PAINEL ADMINISTRATIVO ====================

app.get('/admin', (req, res) => {
  res.sendFile(path.join(__dirname, 'public', 'admin.html'));
});

app.post('/api/admin/login', (req, res) => {
  const { password } = req.body || {};
  if (!password || password !== ADMIN_PASSWORD) {
    return res.status(401).json({ error: 'Senha de administrador incorreta.' });
  }
  return res.json({ ok: true });
});

function requireAdmin(req, res, next) {
  const pwd = req.headers['x-admin-password'];
  if (!pwd || pwd !== ADMIN_PASSWORD) {
    return res.status(401).json({ error: 'Acesso não autorizado.' });
  }
  next();
}

app.use('/api/admin', requireAdmin);

app.get('/api/admin/dashboard', async (req, res) => {
  try {
    const [stats, pendingWithdraws, recentTransactions, allUsers] = await Promise.all([
      queryOne(`
        SELECT
          (SELECT COALESCE(SUM(rake_amount), 0) FROM system_ledger) AS houseProfit,
          (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'DEPOSIT' AND status = 'PAID') AS totalDeposited,
          (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'WITHDRAW' AND status = 'PAID') AS totalWithdrawn,
          (SELECT COUNT(*) FROM transactions WHERE type = 'WITHDRAW' AND status = 'PROCESSING') AS pendingWithdrawCount,
          (SELECT COALESCE(SUM(amount), 0) FROM transactions WHERE type = 'WITHDRAW' AND status = 'PROCESSING') AS pendingWithdrawAmount,
          (SELECT COUNT(*) FROM users) AS userCount
      `),
      queryAll(`
        SELECT t.id, t.user_id, u.name AS user_name, t.amount, t.pix_key, t.created_at
        FROM transactions t
        JOIN users u ON u.id = t.user_id
        WHERE t.type = 'WITHDRAW' AND t.status = 'PROCESSING'
        ORDER BY t.created_at ASC
      `),
      queryAll(`
        SELECT t.id, t.user_id, u.name AS user_name, t.type, t.amount, t.status, t.pix_key, t.created_at
        FROM transactions t
        LEFT JOIN users u ON u.id = t.user_id
        ORDER BY t.rowid DESC
        LIMIT 30
      `),
      queryAll('SELECT id, name, balance, cpf, created_at FROM users ORDER BY balance DESC')
    ]);

    const activeMatches = [];
    for (const m of matches.values()) {
      if (m.status === 'ACTIVE') {
        const pNames = await Promise.all(m.players.map(async (pid) => (await getParticipant(pid))?.name || pid));
        activeMatches.push({ id: m.id, stage: m.stage, players: pNames });
      }
    }

    const activeTournaments = [];
    for (const t of tournaments.values()) {
      if (t.status === 'IN_PROGRESS') {
        activeTournaments.push({
          id: t.id,
          playersCount: t.players.length,
          finalistsCount: t.finalists.length
        });
      }
    }

    let waitingPlayers = 0;
    for (const t of openTables.values()) waitingPlayers += t.players.length;

    return res.json({
      stats: {
        houseProfit: roundMoney(stats.houseProfit),
        totalDeposited: roundMoney(stats.totalDeposited),
        totalWithdrawn: roundMoney(stats.totalWithdrawn),
        pendingWithdrawCount: Number(stats.pendingWithdrawCount),
        pendingWithdrawAmount: roundMoney(stats.pendingWithdrawAmount),
        userCount: Number(stats.userCount)
      },
      pendingWithdraws,
      recentTransactions,
      users: allUsers.map((u) => ({
        id: u.id,
        name: u.name,
        balance: roundMoney(u.balance),
        maskedCpf: maskCpf(u.cpf),
        created_at: u.created_at
      })),
      live: {
        queueCount: waitingPlayers,
        activeMatches,
        activeTournaments
      }
    });
  } catch {
    return res.status(500).json({ error: 'Erro ao carregar painel administrativo.' });
  }
});

app.post('/api/admin/withdraw/:id/approve', async (req, res) => {
  const txId = req.params.id;
  const result = await execSql(
    "UPDATE transactions SET status = 'PAID' WHERE id = ? AND type = 'WITHDRAW' AND status = 'PROCESSING'",
    [txId]
  );
  if (result.rowsAffected === 0) {
    return res.status(404).json({ error: 'Saque pendente não encontrado.' });
  }
  return res.json({ success: true, txId, status: 'PAID' });
});

async function rejectWithdrawTx(txId) {
  const tx = await db.transaction('write');
  try {
    const resTx = await tx.execute({ sql: 'SELECT * FROM transactions WHERE id = ?', args: [txId] });
    const row = resTx.rows[0];
    if (!row || row.type !== 'WITHDRAW' || row.status !== 'PROCESSING') {
      await tx.rollback();
      return { ok: false, code: 404, error: 'Saque pendente não encontrado.' };
    }
    const updated = await tx.execute({
      sql: "UPDATE transactions SET status = 'REJECTED' WHERE id = ? AND type = 'WITHDRAW' AND status = 'PROCESSING'",
      args: [txId]
    });
    if (updated.rowsAffected === 0) {
      await tx.rollback();
      return { ok: false, code: 400, error: 'Saque já processado.' };
    }
    await tx.execute({
      sql: 'UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?',
      args: [row.amount, row.user_id]
    });
    const resUser = await tx.execute({
      sql: 'SELECT id, balance FROM users WHERE id = ?',
      args: [row.user_id]
    });
    await tx.commit();
    return { ok: true, tx: row, user: resUser.rows[0] };
  } catch (err) {
    await tx.rollback();
    throw err;
  }
}

app.post('/api/admin/withdraw/:id/reject', async (req, res) => {
  try {
    const result = await rejectWithdrawTx(req.params.id);
    if (!result.ok) return res.status(result.code).json({ error: result.error });
    await emitWalletUpdate(result.tx.user_id);
    return res.json({
      success: true,
      txId: result.tx.id,
      status: 'REJECTED',
      userId: result.tx.user_id,
      balance: result.user ? roundMoney(result.user.balance) : 0
    });
  } catch {
    return res.status(500).json({ error: 'Erro ao recusar saque.' });
  }
});

async function adjustUserBalanceTx(userId, delta) {
  const tx = await db.transaction('write');
  try {
    const resUser = await tx.execute({
      sql: 'SELECT id, name, balance, cpf FROM users WHERE id = ?',
      args: [userId]
    });
    const user = resUser.rows[0];
    if (!user) {
      await tx.rollback();
      return { ok: false, code: 404, error: 'Usuário não encontrado.' };
    }
    const newBalance = roundMoney(Number(user.balance) + delta);
    if (newBalance < 0) {
      await tx.rollback();
      return { ok: false, code: 400, error: 'O saldo não pode ficar negativo.' };
    }
    await tx.execute({ sql: 'UPDATE users SET balance = ? WHERE id = ?', args: [newBalance, userId] });
    const updatedRes = await tx.execute({
      sql: 'SELECT id, name, balance, cpf FROM users WHERE id = ?',
      args: [userId]
    });
    await tx.commit();
    return { ok: true, user: updatedRes.rows[0] };
  } catch (err) {
    await tx.rollback();
    throw err;
  }
}

app.post('/api/admin/users/:id/balance', async (req, res) => {
  try {
    const delta = roundMoney(req.body?.delta);
    if (!Number.isFinite(delta) || delta === 0) {
      return res.status(400).json({ error: 'Informe um valor de ajuste válido (diferente de zero).' });
    }

    const result = await adjustUserBalanceTx(req.params.id, delta);
    if (!result.ok) return res.status(result.code).json({ error: result.error });

    await emitWalletUpdate(result.user.id);
    return res.json({ success: true, user: sanitizeUser(result.user) });
  } catch {
    return res.status(500).json({ error: 'Erro ao ajustar saldo.' });
  }
});

// ==================== MOTOR COMUM DE TIMERS E FINALIZAÇÃO ====================

function clearMatchTimers(match) {
  if (match.turnTimer) {
    clearTimeout(match.turnTimer);
    match.turnTimer = null;
  }
  if (match.botTimer) {
    clearTimeout(match.botTimer);
    match.botTimer = null;
  }
}

function getActiveActorId(match) {
  if (match.game === 'TRUCO') {
    if (match.pendingCall) return match.pendingCall.responderId;
    if (match.maoDe11PlayerId) return match.maoDe11PlayerId;
  }
  return match.turn;
}

function startTurnTimer(match) {
  clearMatchTimers(match);
  if (match.status !== 'ACTIVE') return;

  match.turnDeadline = Date.now() + TURN_DURATION_MS;
  match.turnTimer = setTimeout(() => { handleMatchTimeout(match).catch(console.error); }, TURN_DURATION_MS);

  const actorId = getActiveActorId(match);
  if (isBotId(actorId)) {
    const botDelay = Math.floor(1100 + Math.random() * 1200);
    match.botTimer = setTimeout(() => {
      if (match.game === 'TRUCO') executeTrucoBotTurn(match).catch(console.error);
      else executeDominoBotTurn(match).catch(console.error);
    }, botDelay);
  }
}

async function handleMatchTimeout(match) {
  if (match.status !== 'ACTIVE') return;
  const actorId = getActiveActorId(match);
  const [p1Id, p2Id] = match.players;
  const oppId = actorId === p1Id ? p2Id : p1Id;

  match.timeouts[actorId] = (match.timeouts[actorId] || 0) + 1;
  if (match.timeouts[actorId] >= MAX_CONSECUTIVE_TIMEOUTS) {
    await finishMatch(
      match,
      oppId,
      `Vitória por W.O. (${MAX_CONSECUTIVE_TIMEOUTS} estouros de tempo seguidos)`
    );
    return;
  }

  if (match.game === 'TRUCO') {
    await handleTrucoTimeout(match, actorId);
  } else {
    await handleDominoTimeout(match, actorId);
  }
}

async function finishMatch(match, winnerId, reason) {
  clearMatchTimers(match);
  match.status = 'FINISHED';
  match.winnerId = winnerId;
  match.turnDeadline = null;

  const [p1Id, p2Id] = match.players;
  const loserId = winnerId === p1Id ? p2Id : p1Id;

  userMatchMap.delete(p1Id);
  userMatchMap.delete(p2Id);

  const [winner, loser] = await Promise.all([getParticipant(winnerId), getParticipant(loserId)]);

  match.lastAction = `${winner ? winner.name : 'Vencedor'} venceu! (${reason})`;
  if (match.game === 'TRUCO') await sendTrucoState(match);
  else await sendDominoState(match);

  if (match.isTraining) {
    const humanId = isBotId(p1Id) ? p2Id : p1Id;
    const humanSocket = userSockets.get(humanId);
    if (humanSocket) {
      const won = winnerId === humanId;
      io.to(humanSocket).emit('tournament_status', {
        status: won ? 'TRAINING_WIN' : 'TRAINING_LOSS',
        stage: match.stage,
        message: won
          ? `Parabéns! Você venceu o treino (${reason}).`
          : `Fim do treino! ${winner?.name || 'Bot'} venceu (${reason}).`
      });
    }
    return;
  }

  if (match.mode === '1V1' || match.mode === 'TRUCO_1V1') {
    if (winner && !isBotId(winnerId)) {
      await execSql('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?', [match.prizePool, winner.id]);
      await emitWalletUpdate(winner.id);

      await execSql(
        'INSERT INTO match_history (id, mode, entry_fee, prize_paid, winner_id, winner_name, loser_names, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
        [match.id, match.mode, match.entryFee, match.prizePool, winner.id, winner.name, loser ? loser.name : 'Oponente']
      );

      const winnerSocket = userSockets.get(winner.id);
      if (winnerSocket) {
        io.to(winnerSocket).emit('tournament_status', {
          status: 'CHAMPION',
          stage: match.stage,
          prize: match.prizePool,
          message: `VITÓRIA! Você venceu (${reason}) e ganhou R$ ${match.prizePool.toFixed(2)}!`
        });
      }
    }

    if (loser && !isBotId(loserId)) {
      const loserSocket = userSockets.get(loserId);
      if (loserSocket) {
        io.to(loserSocket).emit('tournament_status', {
          status: 'ELIMINATED',
          stage: match.stage,
          message: `Você perdeu para ${winner ? winner.name : 'seu oponente'}. (${reason})`
        });
      }
    }
    return;
  }

  const tournament = tournaments.get(match.tournamentId);
  if (!tournament) return;

  if (match.stage === 'SEMIFINAL') {
    tournament.finalists.push(winnerId);

    const loserSocket = userSockets.get(loserId);
    if (loser && loserSocket) {
      io.to(loserSocket).emit('tournament_status', {
        tournamentId: tournament.id,
        status: 'ELIMINATED',
        stage: 'SEMIFINAL',
        message: `Você foi eliminado na Semifinal por ${winner ? winner.name : 'seu oponente'}. (${reason})`
      });
    }

    if (tournament.finalists.length === 1) {
      const winnerSocket = userSockets.get(winnerId);
      if (winner && winnerSocket) {
        io.to(winnerSocket).emit('tournament_status', {
          tournamentId: tournament.id,
          status: 'WAITING_FINAL',
          stage: 'SEMIFINAL',
          message: `Parabéns! Você venceu a Semifinal (${reason}). Aguardando o vencedor da outra semifinal...`
        });
      }
    } else if (tournament.finalists.length === 2) {
      const [f1, f2] = tournament.finalists;
      const finalMatch = await createDominoMatch({
        tournamentId: tournament.id,
        mode: 'TOURNEY4',
        stage: 'FINAL',
        p1Id: f1,
        p2Id: f2,
        entryFee: tournament.entryFee,
        prizePool: tournament.prizePool
      });
      tournament.finalMatchId = finalMatch.id;
    }
  } else if (match.stage === 'FINAL') {
    tournament.status = 'FINISHED';
    tournament.championId = winnerId;

    if (winner) {
      await execSql('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?', [tournament.prizePool, winner.id]);
      await emitWalletUpdate(winner.id);

      const loserNamesArr = await Promise.all(
        tournament.players
          .filter((pid) => pid !== winner.id)
          .map(async (pid) => (await getParticipant(pid))?.name || pid)
      );

      await execSql(
        'INSERT INTO match_history (id, mode, entry_fee, prize_paid, winner_id, winner_name, loser_names, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)',
        [tournament.id, 'TOURNEY4', tournament.entryFee, tournament.prizePool, winner.id, winner.name, loserNamesArr.join(', ')]
      );

      const winnerSocket = userSockets.get(winner.id);
      if (winnerSocket) {
        io.to(winnerSocket).emit('tournament_status', {
          tournamentId: tournament.id,
          status: 'CHAMPION',
          stage: 'FINAL',
          prize: tournament.prizePool,
          message: `CAMPEÃO DO TORNEIO! Você venceu a Grande Final (${reason}) e ganhou R$ ${tournament.prizePool.toFixed(2)}!`
        });
      }
    }

    const loserSocket = userSockets.get(loserId);
    if (loser && loserSocket) {
      io.to(loserSocket).emit('tournament_status', {
        tournamentId: tournament.id,
        status: 'RUNNER_UP',
        stage: 'FINAL',
        message: `Vice-campeão! ${winner ? winner.name : 'Seu oponente'} venceu a Grande Final (${reason}).`
      });
    }
  }
}

// ==================== MOTOR DE DOMINÓ ====================

function createDominoDeck() {
  const deck = [];
  for (let i = 0; i <= 6; i++) {
    for (let j = i; j <= 6; j++) deck.push([i, j]);
  }
  for (let i = deck.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [deck[i], deck[j]] = [deck[j], deck[i]];
  }
  return deck;
}

function getTileScore(tile) { return tile[0] + tile[1]; }
function getHandScore(hand) { return hand.reduce((sum, t) => sum + t[0] + t[1], 0); }

function canPlayTile(tile, leftEnd, rightEnd, boardLength) {
  if (boardLength === 0) return true;
  return tile[0] === leftEnd || tile[1] === leftEnd || tile[0] === rightEnd || tile[1] === rightEnd;
}

function hasValidDominoMove(hand, leftEnd, rightEnd, boardLength) {
  return hand.some((t) => canPlayTile(t, leftEnd, rightEnd, boardLength));
}

function pickDominoStarter(p1Id, hand1, p2Id, hand2) {
  let bestDouble = -1;
  let starter = p1Id;
  for (const t of hand1) {
    if (t[0] === t[1] && t[0] > bestDouble) { bestDouble = t[0]; starter = p1Id; }
  }
  for (const t of hand2) {
    if (t[0] === t[1] && t[0] > bestDouble) { bestDouble = t[0]; starter = p2Id; }
  }
  if (bestDouble !== -1) return starter;
  const max1 = Math.max(...hand1.map(getTileScore));
  const max2 = Math.max(...hand2.map(getTileScore));
  return max2 > max1 ? p2Id : p1Id;
}

async function createDominoMatch({ tournamentId = null, mode, stage, p1Id, p2Id, entryFee = 0, prizePool = 0, isTraining = false }) {
  const matchId = 'm_' + crypto.randomBytes(4).toString('hex');
  const deck = createDominoDeck();
  const hand1 = deck.slice(0, 7);
  const hand2 = deck.slice(7, 14);
  const boneyard = deck.slice(14);

  const match = {
    id: matchId,
    game: 'DOMINO',
    tournamentId,
    mode,
    stage,
    entryFee,
    prizePool,
    isTraining,
    players: [p1Id, p2Id],
    hands: { [p1Id]: hand1, [p2Id]: hand2 },
    timeouts: { [p1Id]: 0, [p2Id]: 0 },
    boneyard,
    board: [],
    leftEnd: null,
    rightEnd: null,
    turn: pickDominoStarter(p1Id, hand1, p2Id, hand2),
    turnDeadline: null,
    turnTimer: null,
    botTimer: null,
    lastPlayerId: null,
    lastAction: `Partida (${stage}) iniciada!`,
    status: 'ACTIVE',
    winnerId: null
  };

  matches.set(matchId, match);
  if (!isBotId(p1Id)) userMatchMap.set(p1Id, matchId);
  if (!isBotId(p2Id)) userMatchMap.set(p2Id, matchId);

  startTurnTimer(match);
  await sendDominoState(match);
  return match;
}

async function sendDominoState(match) {
  const [p1Id, p2Id] = match.players;
  const [p1, p2] = await Promise.all([getParticipant(p1Id), getParticipant(p2Id)]);
  const pairs = [
    { me: p1, myId: p1Id, opp: p2, oppId: p2Id },
    { me: p2, myId: p2Id, opp: p1, oppId: p1Id }
  ];

  for (const { me, myId, opp, oppId } of pairs) {
    if (isBotId(myId)) continue;
    const socketId = userSockets.get(myId);
    if (!me || !socketId) continue;

    const myHand = match.hands[myId];
    const oppHand = match.hands[oppId];

    io.to(socketId).emit('match_state', {
      matchId: match.id,
      game: 'DOMINO',
      stage: match.stage,
      isTraining: match.isTraining,
      board: match.board,
      leftEnd: match.leftEnd,
      rightEnd: match.rightEnd,
      hand: myHand,
      oppCount: oppHand.length,
      boneyardCount: match.boneyard.length,
      turn: match.turn,
      turnDeadline: match.turnDeadline,
      you: { id: myId, name: me.name },
      opponent: { id: oppId, name: opp ? opp.name : 'Oponente' },
      lastAction: match.lastAction,
      status: match.status,
      hasValidMove: hasValidDominoMove(myHand, match.leftEnd, match.rightEnd, match.board.length)
    });
  }
}

function chooseBestDominoBotMove(match, botId) {
  const hand = match.hands[botId];
  const candidates = [];
  hand.forEach((tile, idx) => {
    const [a, b] = tile;
    if (match.board.length === 0) {
      candidates.push({ idx, side: 'right', tile, exposedEnds: [a, b] });
    } else {
      if (b === match.leftEnd || a === match.leftEnd) {
        candidates.push({ idx, side: 'left', tile, exposedEnds: [b === match.leftEnd ? a : b] });
      }
      if (a === match.rightEnd || b === match.rightEnd) {
        candidates.push({ idx, side: 'right', tile, exposedEnds: [a === match.rightEnd ? b : a] });
      }
    }
  });
  if (candidates.length === 0) return null;

  let best = candidates[0];
  let bestScore = -Infinity;
  for (const cand of candidates) {
    const [a, b] = cand.tile;
    const isDouble = a === b ? 1000 : 0;
    const pipSum = (a + b) * 10;
    let maxSuitCount = 0;
    for (const endVal of cand.exposedEnds) {
      const count = hand.filter((t, i) => i !== cand.idx && (t[0] === endVal || t[1] === endVal)).length;
      if (count > maxSuitCount) maxSuitCount = count;
    }
    const score = isDouble + pipSum + maxSuitCount * 15;
    if (score > bestScore) { bestScore = score; best = cand; }
  }
  return best;
}

async function executeDominoBotTurn(match) {
  if (match.status !== 'ACTIVE' || !isBotId(match.turn)) return;
  const botId = match.turn;
  const bestMove = chooseBestDominoBotMove(match, botId);
  if (bestMove) await executeDominoMove(match, botId, bestMove.idx, bestMove.side, false);
  else await executeDominoDrawOrPass(match, botId, false);
}

async function handleDominoTimeout(match, userId) {
  const hand = match.hands[userId];
  const playableOptions = [];
  hand.forEach((tile, idx) => {
    if (match.board.length === 0) {
      playableOptions.push({ idx, side: 'right' });
    } else {
      if (tile[0] === match.leftEnd || tile[1] === match.leftEnd) playableOptions.push({ idx, side: 'left' });
      if (tile[0] === match.rightEnd || tile[1] === match.rightEnd) playableOptions.push({ idx, side: 'right' });
    }
  });
  if (playableOptions.length > 0) {
    const pick = playableOptions[Math.floor(Math.random() * playableOptions.length)];
    await executeDominoMove(match, userId, pick.idx, pick.side, true);
  } else {
    await executeDominoDrawOrPass(match, userId, true);
  }
}

async function checkDominoLockedGame(match) {
  if (match.boneyard.length > 0) return false;
  const [p1Id, p2Id] = match.players;
  const p1Can = hasValidDominoMove(match.hands[p1Id], match.leftEnd, match.rightEnd, match.board.length);
  const p2Can = hasValidDominoMove(match.hands[p2Id], match.leftEnd, match.rightEnd, match.board.length);
  if (!p1Can && !p2Can) {
    const s1 = getHandScore(match.hands[p1Id]);
    const s2 = getHandScore(match.hands[p2Id]);
    const winnerId = s1 < s2 ? p1Id : s2 < s1 ? p2Id : (match.lastPlayerId || p1Id);
    const [p1, p2] = await Promise.all([getParticipant(p1Id), getParticipant(p2Id)]);
    await finishMatch(match, winnerId, `Jogo trancado! Pontos: ${p1?.name || 'J1'} (${s1}) x ${p2?.name || 'J2'} (${s2})`);
    return true;
  }
  return false;
}

async function executeDominoMove(match, userId, tileIndex, side, isAuto = false) {
  const hand = match.hands[userId];
  if (!Number.isInteger(tileIndex) || tileIndex < 0 || tileIndex >= hand.length) return 'Peça inválida.';
  const [a, b] = hand[tileIndex];

  if (match.board.length === 0) {
    match.board.push([a, b]);
    match.leftEnd = a;
    match.rightEnd = b;
  } else {
    if (side !== 'left' && side !== 'right') return 'Lado inválido.';
    if (side === 'left') {
      if (b === match.leftEnd) { match.board.unshift([a, b]); match.leftEnd = a; }
      else if (a === match.leftEnd) { match.board.unshift([b, a]); match.leftEnd = b; }
      else return 'Essa peça não encaixa na ponta esquerda.';
    } else {
      if (a === match.rightEnd) { match.board.push([a, b]); match.rightEnd = b; }
      else if (b === match.rightEnd) { match.board.push([b, a]); match.rightEnd = a; }
      else return 'Essa peça não encaixa na ponta direita.';
    }
  }

  if (!isAuto) match.timeouts[userId] = 0;
  hand.splice(tileIndex, 1);
  match.lastPlayerId = userId;
  const playerName = (await getParticipant(userId))?.name || 'Jogador';
  const sideLabel = match.board.length === 1 ? 'na mesa' : (side === 'left' ? 'na esquerda' : 'na direita');
  match.lastAction = `${playerName} jogou [${a}|${b}] ${sideLabel}${isAuto ? ' (tempo esgotado)' : ''}.`;

  if (hand.length === 0) {
    await finishMatch(match, userId, 'Bateu!');
    return null;
  }

  const [p1Id, p2Id] = match.players;
  match.turn = userId === p1Id ? p2Id : p1Id;
  if (!(await checkDominoLockedGame(match))) {
    startTurnTimer(match);
    await sendDominoState(match);
  }
  return null;
}

async function executeDominoDrawOrPass(match, userId, isAuto = false) {
  const hand = match.hands[userId];
  if (!isAuto && hasValidDominoMove(hand, match.leftEnd, match.rightEnd, match.board.length)) {
    return 'Você possui peça jogável na mão.';
  }
  if (!isAuto) match.timeouts[userId] = 0;
  const playerName = (await getParticipant(userId))?.name || 'Jogador';
  const autoTag = isAuto ? ' (tempo esgotado)' : '';

  if (match.boneyard.length > 0) {
    hand.push(match.boneyard.pop());
    match.lastAction = `${playerName} comprou uma peça do monte${autoTag}.`;
    startTurnTimer(match);
    await sendDominoState(match);
  } else {
    const [p1Id, p2Id] = match.players;
    match.turn = userId === p1Id ? p2Id : p1Id;
    match.lastAction = `${playerName} passou a vez (monte vazio)${autoTag}.`;
    if (!(await checkDominoLockedGame(match))) {
      startTurnTimer(match);
      await sendDominoState(match);
    }
  }
  return null;
}

// ==================== MOTOR DO TRUCO PAULISTA 1x1 ====================

const TRUCO_RANKS = ['4', '5', '6', '7', 'Q', 'J', 'K', 'A', '2', '3'];
const TRUCO_SUITS = ['♦', '♠', '♥', '♣'];
const SUIT_STRENGTH = { '♦': 0, '♠': 1, '♥': 2, '♣': 3 };

function createTrucoDeck() {
  const deck = [];
  for (const rank of TRUCO_RANKS) {
    for (const suit of TRUCO_SUITS) deck.push({ rank, suit });
  }
  for (let i = deck.length - 1; i > 0; i--) {
    const j = Math.floor(Math.random() * (i + 1));
    [deck[i], deck[j]] = [deck[j], deck[i]];
  }
  return deck;
}

function getManilhaRank(vira) {
  const idx = TRUCO_RANKS.indexOf(vira.rank);
  return TRUCO_RANKS[(idx + 1) % TRUCO_RANKS.length];
}

function getTrucoCardStrength(card, manilhaRank) {
  if (card.rank === manilhaRank) return 100 + SUIT_STRENGTH[card.suit];
  return TRUCO_RANKS.indexOf(card.rank);
}

function nextTrucoValue(current) {
  if (current === 1) return 3;
  if (current === 3) return 6;
  if (current === 6) return 9;
  if (current === 9) return 12;
  return null;
}

async function dealNewTrucoHand(match) {
  const deck = createTrucoDeck();
  const [p1Id, p2Id] = match.players;
  match.hands[p1Id] = deck.slice(0, 3);
  match.hands[p2Id] = deck.slice(3, 6);
  match.vira = deck[6];
  match.manilhaRank = getManilhaRank(match.vira);
  match.trickCards = [];
  match.trickResults = [];
  match.lastRaiserId = null;
  match.pendingCall = null;

  const s1 = match.scores[p1Id];
  const s2 = match.scores[p2Id];
  match.isMaoDeFerro = (s1 === 11 && s2 === 11);
  match.maoDe11PlayerId = null;

  if (match.isMaoDeFerro) {
    match.handValue = 1;
    match.lastAction = '🔥 MÃO DE FERRO (11x11)! Cartas no escuro valendo a partida!';
  } else if (s1 === 11 || s2 === 11) {
    match.handValue = 1;
    match.maoDe11PlayerId = s1 === 11 ? p1Id : p2Id;
    const m11Name = (await getParticipant(match.maoDe11PlayerId))?.name || 'Jogador';
    match.lastAction = `⚡ MÃO DE 11! ${m11Name} decide se joga valendo 3 pontos ou corre.`;
  } else {
    match.handValue = 1;
  }

  match.handStarter = match.handStarter === p1Id ? p2Id : p1Id;
  match.turn = match.handStarter;
}

async function createTrucoMatch({ mode, stage, p1Id, p2Id, entryFee = 0, prizePool = 0, isTraining = false }) {
  const matchId = 'm_' + crypto.randomBytes(4).toString('hex');
  const match = {
    id: matchId,
    game: 'TRUCO',
    tournamentId: null,
    mode,
    stage,
    entryFee,
    prizePool,
    isTraining,
    players: [p1Id, p2Id],
    scores: { [p1Id]: 0, [p2Id]: 0 },
    hands: { [p1Id]: [], [p2Id]: [] },
    timeouts: { [p1Id]: 0, [p2Id]: 0 },
    vira: null,
    manilhaRank: null,
    trickCards: [],
    trickResults: [],
    handValue: 1,
    lastRaiserId: null,
    pendingCall: null,
    maoDe11PlayerId: null,
    isMaoDeFerro: false,
    handStarter: p2Id,
    turn: p1Id,
    turnDeadline: null,
    turnTimer: null,
    botTimer: null,
    lastAction: `Truco Paulista (${stage}) iniciado!`,
    status: 'ACTIVE',
    winnerId: null
  };

  await dealNewTrucoHand(match);
  matches.set(matchId, match);
  if (!isBotId(p1Id)) userMatchMap.set(p1Id, matchId);
  if (!isBotId(p2Id)) userMatchMap.set(p2Id, matchId);

  startTurnTimer(match);
  await sendTrucoState(match);
  return match;
}

async function sendTrucoState(match) {
  const [p1Id, p2Id] = match.players;
  const [p1, p2] = await Promise.all([getParticipant(p1Id), getParticipant(p2Id)]);
  const pairs = [
    { me: p1, myId: p1Id, opp: p2, oppId: p2Id },
    { me: p2, myId: p2Id, opp: p1, oppId: p1Id }
  ];

  const callerName = match.pendingCall
    ? ((await getParticipant(match.pendingCall.callerId))?.name || 'Oponente')
    : null;

  for (const { me, myId, opp, oppId } of pairs) {
    if (isBotId(myId)) continue;
    const socketId = userSockets.get(myId);
    if (!me || !socketId) continue;

    const myHand = match.hands[myId];
    const oppHand = match.hands[oppId];
    const sentHand = match.isMaoDeFerro ? myHand.map(() => ({ hidden: true })) : myHand;

    const nextCall = nextTrucoValue(match.handValue);
    const canCallTruco =
      match.status === 'ACTIVE' &&
      !match.pendingCall &&
      !match.maoDe11PlayerId &&
      !match.isMaoDeFerro &&
      match.turn === myId &&
      nextCall !== null &&
      match.lastRaiserId !== myId;

    io.to(socketId).emit('match_state', {
      matchId: match.id,
      game: 'TRUCO',
      stage: match.stage,
      isTraining: match.isTraining,
      vira: match.vira,
      manilhaRank: match.manilhaRank,
      hand: sentHand,
      oppCount: oppHand.length,
      trickCards: match.trickCards,
      trickResults: match.trickResults.map((r) => (r === myId ? 'YOU' : r === oppId ? 'OPP' : 'TIE')),
      scores: { you: match.scores[myId], opp: match.scores[oppId] },
      handValue: match.handValue,
      nextTrucoValue: nextCall,
      canCallTruco,
      pendingCall: match.pendingCall
        ? {
            isResponder: match.pendingCall.responderId === myId,
            callerName,
            targetValue: match.pendingCall.targetValue,
            canRaise: nextTrucoValue(match.pendingCall.targetValue) !== null
          }
        : null,
      isMaoDe11Decision: match.maoDe11PlayerId === myId,
      isMaoDeFerro: match.isMaoDeFerro,
      turn: getActiveActorId(match),
      turnDeadline: match.turnDeadline,
      you: { id: myId, name: me.name },
      opponent: { id: oppId, name: opp ? opp.name : 'Oponente' },
      lastAction: match.lastAction,
      status: match.status
    });
  }
}

async function awardTrucoHand(match, winnerId, points, reason) {
  const winnerName = (await getParticipant(winnerId))?.name || 'Jogador';
  match.scores[winnerId] += points;

  if (match.scores[winnerId] >= 12) {
    match.scores[winnerId] = 12;
    await finishMatch(match, winnerId, `${reason} — Placar final 12`);
    return;
  }

  await dealNewTrucoHand(match);
  match.lastAction = `${winnerName} ganhou +${points} pt(s) (${reason})! Nova mão iniciada.`;
  startTurnTimer(match);
  await sendTrucoState(match);
}

function resolveTrickWinner(match) {
  const [c1, c2] = match.trickCards;
  const s1 = getTrucoCardStrength(c1.card, match.manilhaRank);
  const s2 = getTrucoCardStrength(c2.card, match.manilhaRank);
  if (s1 > s2) return c1.playerId;
  if (s2 > s1) return c2.playerId;
  return 'TIE';
}

function checkHandWinnerFromTricks(match) {
  const res = match.trickResults;
  const [p1Id, p2Id] = match.players;
  const p1Wins = res.filter((r) => r === p1Id).length;
  const p2Wins = res.filter((r) => r === p2Id).length;

  if (p1Wins === 2) return p1Id;
  if (p2Wins === 2) return p2Id;

  if (res.length === 2) {
    if (res[0] === 'TIE' && res[1] !== 'TIE') return res[1];
    if (res[0] !== 'TIE' && res[1] === 'TIE') return res[0];
  }
  if (res.length === 3) {
    if (res[2] !== 'TIE') return res[2];
    if (res[0] !== 'TIE') return res[0];
    return 'ALL_TIE';
  }
  return null;
}

async function executeTrucoPlayCard(match, userId, cardIndex, isAuto = false) {
  if (match.pendingCall || match.maoDe11PlayerId) return 'Aguarde a decisão da aposta.';
  const hand = match.hands[userId];
  if (!Number.isInteger(cardIndex) || cardIndex < 0 || cardIndex >= hand.length) return 'Carta inválida.';

  if (!isAuto) match.timeouts[userId] = 0;
  const card = hand.splice(cardIndex, 1)[0];
  match.trickCards.push({ playerId: userId, card });

  const playerName = (await getParticipant(userId))?.name || 'Jogador';
  match.lastAction = `${playerName} jogou ${card.rank}${card.suit}${isAuto ? ' (tempo esgotado)' : ''}.`;

  if (match.trickCards.length < 2) {
    const [p1Id, p2Id] = match.players;
    match.turn = userId === p1Id ? p2Id : p1Id;
    startTurnTimer(match);
    await sendTrucoState(match);
    return null;
  }

  const trickWinner = resolveTrickWinner(match);
  match.trickResults.push(trickWinner);

  const handWinner = checkHandWinnerFromTricks(match);
  if (handWinner === 'ALL_TIE') {
    await dealNewTrucoHand(match);
    match.lastAction = 'Todas as vazas empataram! Ninguém pontuou. Nova mão.';
    startTurnTimer(match);
    await sendTrucoState(match);
    return null;
  }
  if (handWinner) {
    await awardTrucoHand(match, handWinner, match.handValue, 'Venceu a mão');
    return null;
  }

  const prevCards = match.trickCards;
  match.trickCards = [];
  match.turn = trickWinner === 'TIE' ? prevCards[0].playerId : trickWinner;
  match.lastAction = trickWinner === 'TIE'
    ? 'Vaza empatada!'
    : `${(await getParticipant(trickWinner))?.name || 'Jogador'} levou a vaza!`;

  startTurnTimer(match);
  await sendTrucoState(match);
  return null;
}

async function executeTrucoCall(match, userId) {
  if (match.pendingCall || match.maoDe11PlayerId || match.isMaoDeFerro) {
    return 'Não é possível pedir Truco agora.';
  }
  if (match.turn !== userId) return 'Só é possível pedir na sua vez.';
  if (match.lastRaiserId === userId) return 'Você já fez o último aumento.';
  const nextVal = nextTrucoValue(match.handValue);
  if (!nextVal) return 'Valor máximo (12) já atingido.';

  const [p1Id, p2Id] = match.players;
  const oppId = userId === p1Id ? p2Id : p1Id;
  match.timeouts[userId] = 0;
  match.pendingCall = { callerId: userId, responderId: oppId, targetValue: nextVal };

  const callerName = (await getParticipant(userId))?.name || 'Jogador';
  const callLabel = nextVal === 3 ? 'TRUCO!' : nextVal === 6 ? 'SEIS!' : nextVal === 9 ? 'NOVE!' : 'DOZE!';
  match.lastAction = `🔥 ${callerName} pediu ${callLabel} (${nextVal} pts)`;

  startTurnTimer(match);
  await sendTrucoState(match);
  return null;
}

async function executeTrucoResponse(match, userId, choice) {
  if (!match.pendingCall || match.pendingCall.responderId !== userId) {
    return 'Nenhum pedido de Truco pendente para você.';
  }
  match.timeouts[userId] = 0;
  const { callerId, targetValue } = match.pendingCall;
  const responderName = (await getParticipant(userId))?.name || 'Jogador';

  if (choice === 'run') {
    match.pendingCall = null;
    await awardTrucoHand(match, callerId, match.handValue, `${responderName} correu`);
    return null;
  }

  if (choice === 'accept') {
    match.handValue = targetValue;
    match.lastRaiserId = callerId;
    match.pendingCall = null;
    match.lastAction = `${responderName} aceitou! Mão valendo ${targetValue} pontos.`;
    startTurnTimer(match);
    await sendTrucoState(match);
    return null;
  }

  if (choice === 'raise') {
    const nextVal = nextTrucoValue(targetValue);
    if (!nextVal) return 'Não é possível aumentar além de 12.';
    match.handValue = targetValue;
    match.lastRaiserId = userId;
    match.pendingCall = { callerId: userId, responderId: callerId, targetValue: nextVal };
    const callLabel = nextVal === 6 ? 'SEIS!' : nextVal === 9 ? 'NOVE!' : 'DOZE!';
    match.lastAction = `🔥 ${responderName} aceitou e pediu ${callLabel} (${nextVal} pts)`;
    startTurnTimer(match);
    await sendTrucoState(match);
    return null;
  }
  return 'Resposta inválida.';
}

async function executeMao11Response(match, userId, choice) {
  if (match.maoDe11PlayerId !== userId) return 'Não é sua decisão de Mão de 11.';
  match.timeouts[userId] = 0;
  const [p1Id, p2Id] = match.players;
  const oppId = userId === p1Id ? p2Id : p1Id;
  const playerName = (await getParticipant(userId))?.name || 'Jogador';

  match.maoDe11PlayerId = null;
  if (choice === 'run') {
    await awardTrucoHand(match, oppId, 1, `${playerName} correu da Mão de 11`);
    return null;
  }
  match.handValue = 3;
  match.lastAction = `${playerName} aceitou jogar a Mão de 11 (valendo 3 pts)!`;
  startTurnTimer(match);
  await sendTrucoState(match);
  return null;
}

async function handleTrucoTimeout(match, actorId) {
  if (match.pendingCall && match.pendingCall.responderId === actorId) {
    await executeTrucoResponse(match, actorId, 'run');
    return;
  }
  if (match.maoDe11PlayerId === actorId) {
    await executeMao11Response(match, actorId, 'play');
    return;
  }
  const hand = match.hands[actorId];
  if (hand.length > 0) {
    const idx = Math.floor(Math.random() * hand.length);
    await executeTrucoPlayCard(match, actorId, idx, true);
  }
}

async function executeTrucoBotTurn(match) {
  if (match.status !== 'ACTIVE') return;
  const actorId = getActiveActorId(match);
  if (!isBotId(actorId)) return;

  const hand = match.hands[actorId];
  const strengths = hand.map((c, idx) => ({
    idx,
    card: c,
    str: getTrucoCardStrength(c, match.manilhaRank)
  }));
  strengths.sort((a, b) => a.str - b.str);

  if (match.maoDe11PlayerId === actorId) {
    const hasStrong = strengths.some((s) => s.str >= 8);
    await executeMao11Response(match, actorId, hasStrong ? 'play' : 'run');
    return;
  }

  if (match.pendingCall && match.pendingCall.responderId === actorId) {
    const hasManilha = strengths.some((s) => s.str >= 100);
    const hasHigh = strengths.some((s) => s.str >= 8);
    await executeTrucoResponse(match, actorId, (hasManilha || hasHigh) ? 'accept' : 'run');
    return;
  }

  const canCall =
    !match.pendingCall &&
    !match.maoDe11PlayerId &&
    !match.isMaoDeFerro &&
    nextTrucoValue(match.handValue) !== null &&
    match.lastRaiserId !== actorId;

  if (canCall && strengths.some((s) => s.str >= 100) && Math.random() < 0.35) {
    await executeTrucoCall(match, actorId);
    return;
  }

  if (match.trickCards.length === 1) {
    const oppStr = getTrucoCardStrength(match.trickCards[0].card, match.manilhaRank);
    const winner = strengths.find((s) => s.str > oppStr);
    const chosen = winner || strengths[0];
    await executeTrucoPlayCard(match, actorId, chosen.idx, false);
  } else {
    const chosen = strengths[strengths.length - 1];
    await executeTrucoPlayCard(match, actorId, chosen.idx, false);
  }
}

// ==================== INÍCIO DE MESAS ====================

async function startTableMatchOrTournament(table) {
  await execSql('INSERT INTO system_ledger (tourney_id, rake_amount, created_at) VALUES (?, ?, CURRENT_TIMESTAMP)', [table.id, table.rake]);
  io.emit('house_update', { houseBalance: await getHouseBalance() });

  if (table.mode === 'TRUCO_1V1') {
    await createTrucoMatch({
      mode: 'TRUCO_1V1',
      stage: 'TRUCO 1x1',
      p1Id: table.players[0],
      p2Id: table.players[1],
      entryFee: table.entryFee,
      prizePool: table.prizePool
    });
  } else if (table.mode === '1V1') {
    await createDominoMatch({
      mode: '1V1',
      stage: 'DUELO 1x1',
      p1Id: table.players[0],
      p2Id: table.players[1],
      entryFee: table.entryFee,
      prizePool: table.prizePool
    });
  } else {
    const tournamentId = 'trn_' + crypto.randomBytes(4).toString('hex');
    const tournament = {
      id: tournamentId,
      players: table.players,
      entryFee: table.entryFee,
      prizePool: table.prizePool,
      finalists: [],
      semifinalMatchIds: [],
      finalMatchId: null,
      status: 'IN_PROGRESS',
      championId: null
    };
    tournaments.set(tournamentId, tournament);

    const sf1 = await createDominoMatch({
      tournamentId,
      mode: 'TOURNEY4',
      stage: 'SEMIFINAL',
      p1Id: table.players[0],
      p2Id: table.players[1],
      entryFee: table.entryFee,
      prizePool: table.prizePool
    });
    const sf2 = await createDominoMatch({
      tournamentId,
      mode: 'TOURNEY4',
      stage: 'SEMIFINAL',
      p1Id: table.players[2],
      p2Id: table.players[3],
      entryFee: table.entryFee,
      prizePool: table.prizePool
    });
    tournament.semifinalMatchIds = [sf1.id, sf2.id];
  }
}

// ==================== SOCKET.IO ====================

io.on('connection', (socket) => {
  socket.on('register', async ({ userId }) => {
    const user = await queryOne('SELECT id FROM users WHERE id = ?', [userId]);
    if (!user) {
      socket.emit('session_invalid');
      return;
    }
    userSockets.set(userId, socket.id);
    socket.userId = userId;

    await emitWalletUpdate(userId);
    socket.emit('tables_update', {
      tables: await getSerializedTables(),
      houseBalance: await getHouseBalance()
    });

    const activeMatchId = userMatchMap.get(userId);
    if (activeMatchId) {
      const match = matches.get(activeMatchId);
      if (match && match.status === 'ACTIVE') {
        if (match.game === 'TRUCO') await sendTrucoState(match);
        else await sendDominoState(match);
      }
    }
  });

  socket.on('create_table', async ({ userId, mode, entryFee }) => {
    const user = await queryOne('SELECT id, name FROM users WHERE id = ?', [userId]);
    if (!user) return socket.emit('error_msg', 'Sessão inválida.');
    if (userMatchMap.has(userId)) return socket.emit('error_msg', 'Você já está em uma partida ativa.');
    if (findUserOpenTable(userId)) return socket.emit('error_msg', 'Você já está aguardando em uma mesa aberta.');

    const fee = roundMoney(entryFee);
    if ((mode === '1V1' || mode === 'TRUCO_1V1') && !ALLOWED_FEES_1V1.includes(fee)) {
      return socket.emit('error_msg', 'Valor inválido para duelo 1x1.');
    }
    if (mode === 'TOURNEY4' && !ALLOWED_FEES_TOURNEY.includes(fee)) {
      return socket.emit('error_msg', 'Valor inválido para Torneio 4J.');
    }
    if (!['1V1', 'TOURNEY4', 'TRUCO_1V1'].includes(mode)) {
      return socket.emit('error_msg', 'Formato de mesa inválido.');
    }

    const debited = await execSql(
      'UPDATE users SET balance = ROUND(balance - ?, 2) WHERE id = ? AND balance >= ?',
      [fee, userId, fee]
    );
    if (debited.rowsAffected === 0) {
      return socket.emit('error_msg', `Saldo insuficiente. Entrada: R$ ${fee.toFixed(2)}.`);
    }

    const maxPlayers = mode === 'TOURNEY4' ? 4 : 2;
    const totalPot = roundMoney(fee * maxPlayers);
    const rake = roundMoney(totalPot * RAKE_PERCENT);
    const prizePool = roundMoney(totalPot - rake);

    const table = {
      id: 'tbl_' + crypto.randomBytes(4).toString('hex'),
      game: mode === 'TRUCO_1V1' ? 'TRUCO' : 'DOMINO',
      mode,
      maxPlayers,
      entryFee: fee,
      totalPot,
      rake,
      prizePool,
      creatorId: userId,
      creatorName: user.name,
      players: [userId],
      createdAt: Date.now()
    };
    openTables.set(table.id, table);

    await emitWalletUpdate(userId);
    await broadcastTablesUpdate();
  });

  socket.on('join_table', async ({ userId, tableId }) => {
    const user = await queryOne('SELECT id FROM users WHERE id = ?', [userId]);
    if (!user) return socket.emit('error_msg', 'Sessão inválida.');
    if (userMatchMap.has(userId)) return socket.emit('error_msg', 'Você já está em uma partida ativa.');
    if (findUserOpenTable(userId)) return socket.emit('error_msg', 'Você já está em uma mesa aberta.');

    const table = openTables.get(tableId);
    if (!table) return socket.emit('error_msg', 'Mesa não encontrada ou já iniciada.');
    if (table.players.length >= table.maxPlayers) return socket.emit('error_msg', 'Mesa já está cheia.');

    const debited = await execSql(
      'UPDATE users SET balance = ROUND(balance - ?, 2) WHERE id = ? AND balance >= ?',
      [table.entryFee, userId, table.entryFee]
    );
    if (debited.rowsAffected === 0) {
      return socket.emit('error_msg', `Saldo insuficiente. Entrada: R$ ${table.entryFee.toFixed(2)}.`);
    }

    table.players.push(userId);
    await emitWalletUpdate(userId);

    if (table.players.length === table.maxPlayers) {
      openTables.delete(table.id);
      await broadcastTablesUpdate();
      await startTableMatchOrTournament(table);
    } else {
      await broadcastTablesUpdate();
    }
  });

  socket.on('cancel_table', async ({ userId, tableId }) => {
    const table = openTables.get(tableId);
    if (!table) return;

    if (table.creatorId === userId) {
      const tx = await db.transaction('write');
      try {
        for (const pid of table.players) {
          await tx.execute({
            sql: 'UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?',
            args: [table.entryFee, pid]
          });
        }
        await tx.commit();
      } catch (err) {
        await tx.rollback();
        return;
      }
      openTables.delete(table.id);
      await Promise.all(table.players.map((pid) => emitWalletUpdate(pid)));
      await broadcastTablesUpdate();
    } else if (table.players.includes(userId)) {
      table.players = table.players.filter((pid) => pid !== userId);
      await execSql('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?', [table.entryFee, userId]);
      await emitWalletUpdate(userId);
      await broadcastTablesUpdate();
    }
  });

  socket.on('start_training', async ({ userId, game = 'DOMINO' }) => {
    const user = await queryOne('SELECT id FROM users WHERE id = ?', [userId]);
    if (!user) return socket.emit('error_msg', 'Sessão inválida.');
    if (userMatchMap.has(userId)) return socket.emit('error_msg', 'Você já está em uma partida ativa.');
    if (findUserOpenTable(userId)) return socket.emit('error_msg', 'Saia da mesa aberta antes de treinar.');

    const botId = 'bot_' + crypto.randomBytes(4).toString('hex');
    const botName = BOT_NAMES[Math.floor(Math.random() * BOT_NAMES.length)];
    botRegistry.set(botId, { id: botId, name: botName, isBot: true });

    if (game === 'TRUCO') {
      await createTrucoMatch({
        mode: 'TRAINING_TRUCO',
        stage: 'TREINO TRUCO',
        p1Id: userId,
        p2Id: botId,
        isTraining: true
      });
    } else {
      await createDominoMatch({
        mode: 'TRAINING',
        stage: 'TREINO DOMINÓ',
        p1Id: userId,
        p2Id: botId,
        isTraining: true
      });
    }
  });

  socket.on('play_tile', async ({ matchId, tileIndex, side }) => {
    const userId = socket.userId;
    const match = matches.get(matchId);
    if (!match || match.status !== 'ACTIVE' || match.game !== 'DOMINO') return socket.emit('error_msg', 'Partida inválida.');
    if (match.turn !== userId) return socket.emit('error_msg', 'Não é a sua vez!');
    const err = await executeDominoMove(match, userId, tileIndex, side, false);
    if (err) socket.emit('error_msg', err);
  });

  socket.on('draw_or_pass', async ({ matchId }) => {
    const userId = socket.userId;
    const match = matches.get(matchId);
    if (!match || match.status !== 'ACTIVE' || match.game !== 'DOMINO') return socket.emit('error_msg', 'Partida inválida.');
    if (match.turn !== userId) return socket.emit('error_msg', 'Não é a sua vez!');
    const err = await executeDominoDrawOrPass(match, userId, false);
    if (err) socket.emit('error_msg', err);
  });

  socket.on('truco_play_card', async ({ matchId, cardIndex }) => {
    const userId = socket.userId;
    const match = matches.get(matchId);
    if (!match || match.status !== 'ACTIVE' || match.game !== 'TRUCO') return socket.emit('error_msg', 'Partida inválida.');
    if (match.turn !== userId) return socket.emit('error_msg', 'Não é a sua vez!');
    const err = await executeTrucoPlayCard(match, userId, cardIndex, false);
    if (err) socket.emit('error_msg', err);
  });

  socket.on('truco_call', async ({ matchId }) => {
    const userId = socket.userId;
    const match = matches.get(matchId);
    if (!match || match.status !== 'ACTIVE' || match.game !== 'TRUCO') return socket.emit('error_msg', 'Partida inválida.');
    const err = await executeTrucoCall(match, userId);
    if (err) socket.emit('error_msg', err);
  });

  socket.on('truco_response', async ({ matchId, choice }) => {
    const userId = socket.userId;
    const match = matches.get(matchId);
    if (!match || match.status !== 'ACTIVE' || match.game !== 'TRUCO') return socket.emit('error_msg', 'Partida inválida.');
    const err = await executeTrucoResponse(match, userId, choice);
    if (err) socket.emit('error_msg', err);
  });

  socket.on('mao11_response', async ({ matchId, choice }) => {
    const userId = socket.userId;
    const match = matches.get(matchId);
    if (!match || match.status !== 'ACTIVE' || match.game !== 'TRUCO') return socket.emit('error_msg', 'Partida inválida.');
    const err = await executeMao11Response(match, userId, choice);
    if (err) socket.emit('error_msg', err);
  });

  socket.on('disconnect', async () => {
    if (socket.userId) {
      if (userSockets.get(socket.userId) === socket.id) {
        userSockets.delete(socket.userId);
      }
      const table = findUserOpenTable(socket.userId);
      if (table) {
        if (table.creatorId === socket.userId) {
          const tx = await db.transaction('write');
          try {
            for (const pid of table.players) {
              await tx.execute({
                sql: 'UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?',
                args: [table.entryFee, pid]
              });
            }
            await tx.commit();
          } catch {
            await tx.rollback();
          }
          openTables.delete(table.id);
          await Promise.all(table.players.map((pid) => emitWalletUpdate(pid)));
        } else {
          table.players = table.players.filter((pid) => pid !== socket.userId);
          await execSql('UPDATE users SET balance = ROUND(balance + ?, 2) WHERE id = ?', [table.entryFee, socket.userId]);
        }
        await broadcastTablesUpdate();
      }
    }
  });
});

initDatabase()
  .then(() => {
    server.listen(PORT, () => {
      console.log(`Domino Cup rodando em http://localhost:${PORT}`);
    });
  })
  .catch((err) => {
    console.error('Falha ao inicializar banco de dados Turso/libSQL:', err);
    process.exit(1);
  });
