# Manual de Operação — Stars Polaris na Oracle Cloud Always Free

## 1. Como acessar a Oracle Cloud
1. Acesse `https://cloud.oracle.com/` com a conta **Macedo Stars** (e MFA).
2. No menu lateral: **Compute → Instances** (para ver IP público, CPU, RAM e console serial) e **Networking → Virtual Cloud Networks** (Security Lists / portas `22`, `80`, `443`).

## 2. Como acessar o servidor (SSH)
A chave privada foi gerada em `~/.ssh/polaris_oracle_ed25519` (nunca compartilhe este arquivo):
```bash
ssh -i ~/.ssh/polaris_oracle_ed25519 polaris@SEU_IP_PUBLICO
```

## 3. Como iniciar e parar serviços
Na pasta `/opt/stars-polaris/app/infra/oracle-cloud`:
```bash
docker compose up -d --build   # Iniciar tudo em segundo plano
docker compose down            # Parar mantendo volumes de dados
```

## 4. Como reiniciar containers
```bash
docker compose restart nginx php mysql postgres
```

## 5. Como consultar logs
```bash
docker compose logs -f --tail=100
docker compose logs -f nginx php
```

## 6. Como verificar uso de CPU, RAM e disco
```bash
htop || top -bn1 | head -n 20
free -h
df -h
docker stats --no-stream
```

## 7. Como atualizar o sistema operacional
```bash
sudo apt update && sudo apt upgrade -y
```

## 8. Como realizar backups
```bash
bash /opt/stars-polaris/app/infra/oracle-cloud/scripts/backup.sh
```
Agendamento diário (03:00) no `crontab -e`:
```cron
0 3 * * * /opt/stars-polaris/app/infra/oracle-cloud/scripts/backup.sh >> /opt/stars-polaris/backups/cron.log 2>&1
```

## 9. Como restaurar backups
```bash
bash /opt/stars-polaris/app/infra/oracle-cloud/scripts/restore.sh \
  /opt/stars-polaris/backups/mysql_YYYYMMDD_HHMMSS.sql.gz \
  /opt/stars-polaris/backups/postgres_YYYYMMDD_HHMMSS.sql.gz
```

## 10. Como administrar o PostgreSQL (e MySQL)
```bash
# PostgreSQL
docker exec -it polaris-postgres psql -U polaris_pg -d polaris_core
# MariaDB / MySQL (polaris.php + Polaris Bank)
docker exec -it polaris-mysql mysql -upolaris_app -p polaris
```

## 11. Como cadastrar novos módulos
1. Adicione o serviço no `infra/oracle-cloud/docker-compose.yml` na rede interna `polaris_net` (sem expor porta direta no host).
2. Crie o bloco `location /novo-modulo/` em `infra/oracle-cloud/nginx/starspolaris.conf`.
3. Recarregue o Nginx: `docker exec polaris-nginx nginx -s reload`.

## 12. Como identificar falhas
```bash
docker compose ps
docker inspect --format='{{json .State.Health}}' polaris-nginx polaris-mysql polaris-postgres
```

## 13. Como publicar novas versões
```bash
cd /opt/stars-polaris/app
git pull origin main
cd infra/oracle-cloud
docker compose up -d --build
```

## 14. Como realizar rollback
```bash
cd /opt/stars-polaris/app
git checkout COMMIT_ANTERIOR
cd infra/oracle-cloud
docker compose up -d --build
```

## 15. Como controlar custos e cotas gratuitas
- **Always Free ARM64 (`VM.Standard.A1.Flex`):** limite gratuito total da conta é de até **4 OCPUs e 24 GB RAM** (usando 2 OCPUs / 12 GB RAM, sobra folga).
- **Boot Volume:** manter até 200 GB totais gratuitos na conta.
- **Tráfego de saída:** 10 TB/mês gratuitos.
- **Regra:** manter **Pay-As-You-Go desativado** ou criar **Budget Alert** em *Billing & Cost Management → Budgets* com alerta em `$0.01`.
