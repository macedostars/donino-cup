#!/usr/bin/env bash
# Hardening e preparação inicial para Oracle Cloud Always Free (Ubuntu 22.04/24.04 ARM64)
set -euo pipefail

ADMIN_USER="${ADMIN_USER:-polaris}"

echo "[1/6] Atualizando pacotes de segurança..."
apt-get update && DEBIAN_FRONTEND=noninteractive apt-get upgrade -y
apt-get install -y ca-certificates curl gnupg ufw fail2ban unattended-upgrades jq

echo "[2/6] Criando usuário administrativo ($ADMIN_USER) sem login por senha..."
if ! id "$ADMIN_USER" >/dev/null 2>&1; then
  adduser --disabled-password --gecos "" "$ADMIN_USER"
  usermod -aG sudo "$ADMIN_USER"
fi
mkdir -p "/home/$ADMIN_USER/.ssh"
if [ -f /home/ubuntu/.ssh/authorized_keys ]; then
  cp /home/ubuntu/.ssh/authorized_keys "/home/$ADMIN_USER/.ssh/authorized_keys"
fi
chown -R "$ADMIN_USER:$ADMIN_USER" "/home/$ADMIN_USER/.ssh"
chmod 700 "/home/$ADMIN_USER/.ssh"
chmod 600 "/home/$ADMIN_USER/.ssh/authorized_keys" || true

echo "[3/6] Reforçando SSH (somente chave, sem root)..."
sed -i 's/^#\?PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config
sed -i 's/^#\?PermitRootLogin.*/PermitRootLogin no/' /etc/ssh/sshd_config
systemctl restart ssh || systemctl restart sshd

echo "[4/6] Configurando Firewall UFW (22, 80, 443) e Fail2Ban..."
ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp
ufw allow 80/tcp
ufw allow 443/tcp
ufw --force enable
systemctl enable --now fail2ban

echo "[5/6] Instalando Docker Engine e Docker Compose Plugin..."
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg | gpg --dearmor -o /etc/apt/keyrings/docker.gpg
chmod a+r /etc/apt/keyrings/docker.gpg
echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" > /etc/apt/sources.list.d/docker.list
apt-get update
apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
usermod -aG docker "$ADMIN_USER"

echo "[6/6] Preparando diretórios /opt/stars-polaris..."
mkdir -p /opt/stars-polaris/secrets /opt/stars-polaris/backups
chown -R "$ADMIN_USER:$ADMIN_USER" /opt/stars-polaris

echo "Bootstrap concluído. Próximo passo: clonar o repositório em /opt/stars-polaris/app e subir docker compose."
