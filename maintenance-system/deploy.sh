#!/usr/bin/env bash
# Envia o código deste Mac para o servidor (VPS Mozout) e actualiza a app.
# Uso:  ./deploy.sh
# NÃO envia a base de dados nem os ficheiros carregados: esses ficam como estão no servidor.
set -euo pipefail

SERVIDOR="fem"              # atalho definido em ~/.ssh/config (162.35.55.116, chave ~/.ssh/femoperacoes)
PASTA="/var/www/sgo"

cd "$(dirname "$0")"

echo "→ A compilar o CSS/JS (npm run build)…"
npm run build >/dev/null

echo "→ A enviar o código…"
rsync -rlptz --delete \
  --exclude /.git --exclude /node_modules --exclude /vendor --exclude .env --exclude '.env.*' \
  --exclude 'database/*.sqlite' --exclude 'database/*.sqlite-*' \
  --exclude /bootstrap/cache/ --exclude /storage/ --exclude /public/storage --exclude 'public/_preview*' \
  --exclude '*.bak' --exclude .DS_Store --exclude .claude \
  ./ "$SERVIDOR:$PASTA/"

echo "→ A actualizar no servidor…"
ssh "$SERVIDOR" "set -e
cd $PASTA
# Cópia fiel mesmo em modo WAL (.backup), feita como nginx para os ficheiros -wal/-shm continuarem dele
sudo -u nginx sqlite3 database/database.sqlite \".backup '/tmp/sgo-antes-deploy.sqlite'\"
mv /tmp/sgo-antes-deploy.sqlite /root/database.antes-deploy-\$(date +%Y%m%d-%H%M).sqlite
ls -1t /root/database.antes-deploy-*.sqlite | tail -n +21 | xargs -r rm --
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction --no-progress -q
chown -R nginx:nginx $PASTA
restorecon -RF $PASTA >/dev/null
sudo -u nginx php artisan migrate --force
sudo -u nginx php artisan optimize >/dev/null
systemctl reload php-fpm
systemctl restart sgo-queue
"

echo "✓ Feito: https://femoperacoes.com"
