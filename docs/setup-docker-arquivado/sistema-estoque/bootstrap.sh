#!/usr/bin/env bash
# Cria ~/apps/sistema-estoque, instala o Laravel 12 e os pacotes, sobe os containers e faz o primeiro commit.
# Rodar DENTRO do Ubuntu (WSL2), depois que `docker run hello-world` funcionar:
#   bash /mnt/c/Users/<voce>/Documents/<pasta-do-projeto>/setup/sistema-estoque/bootstrap.sh
set -euo pipefail

SRC="$(cd "$(dirname "$0")" && pwd)"
DOCS="$(cd "$SRC/../.." && pwd)"
DEST="$HOME/apps/sistema-estoque"

if [ -e "$DEST/artisan" ]; then
  echo "Ja existe um Laravel em $DEST. Nada a fazer." >&2
  exit 1
fi
if ! git config user.name >/dev/null || ! git config user.email >/dev/null; then
  echo "Configure antes: git config --global user.name \"Seu Nome\" e git config --global user.email \"seu@email\"" >&2
  exit 1
fi

mkdir -p "$DEST" /mnt/c/Backups/SistemaEstoque
cd "$DEST"

# 1) Imagem PHP com o UID/GID deste usuario
cp -r "$SRC/docker" "$SRC/docker-compose.yml" .
GID="$(id -g)"
# docker build direto: o compose exige DB_PASSWORD no .env, que so existe no passo 3.
docker build -t sistema-estoque-app:local --build-arg UID="$UID" --build-arg GID="$GID" -f docker/php/Dockerfile .

run() { docker run --rm -u www-data -v "$DEST":/var/www/html -w /var/www/html sistema-estoque-app:local "$@"; }

# 2) Laravel 12 (create-project exige pasta vazia: instala em /tmp e copia)
run sh -c 'composer create-project --no-interaction --prefer-dist laravel/laravel:^12.0 /tmp/l \
           && cp -a /tmp/l/. /var/www/html/'

# 3) Ajustes do .env e do .env.example a partir de env.overrides
set_key() {  # set_key ARQUIVO CHAVE VALOR
  local f="$1" k="$2" v="$3"
  if grep -qE "^#? ?${k}=" "$f"; then
    K="$k" V="$v" perl -i -pe 's/^#? ?\Q$ENV{K}\E=.*/$ENV{K}=$ENV{V}/' "$f"
  else
    printf '%s=%s\n' "$k" "$v" >> "$f"
  fi
}
while IFS='=' read -r k v; do
  [[ -z "$k" || "$k" == \#* ]] && continue
  set_key .env "$k" "$v"
  set_key .env.example "$k" "$v"
done < "$SRC/env.overrides"
set_key .env DB_PASSWORD "$(openssl rand -hex 24)"
set_key .env UID "$UID"
set_key .env GID "$GID"

# Fuso no config (o Laravel 12 pode ter 'UTC' fixo em config/app.php)
sed -i -E "s/'timezone' => .*$/'timezone' => env('APP_TIMEZONE', 'America\/Sao_Paulo'),/" config/app.php

# 4) Pacotes da secao 7.2
run composer require --no-interaction \
  "filament/filament:^3.2" "spatie/laravel-permission:^6.0" "spatie/laravel-activitylog:^4.8" \
  "barryvdh/laravel-dompdf:^3.0" "openspout/openspout:^4.24"
run composer require --no-interaction --dev -W "pestphp/pest:^3.0" "pestphp/pest-plugin-laravel:^3.0"

# 5) Sobe a stack e migra
docker compose up -d
docker compose exec -T -u www-data app php artisan key:generate --force
docker compose exec -T -u www-data app php artisan migrate --force

# 6) Documentos e Git
cp "$DOCS/decisoes-arquitetura.md" "$DOCS/DECISOES.md" .
cp -r "$DOCS/docs" .
git init -b main
git commit --allow-empty -m "Inicio do repositorio"   # main precisa existir antes da branch de trabalho
git checkout -b fase-0
git add -A
git commit -m "Fase 0: Laravel 12, Docker (PHP 8.3, Nginx, PostgreSQL 16) e documentos"

echo
docker compose ps
docker compose exec -T app php artisan --version
curl -s -o /dev/null -w "HTTP %{http_code} em http://localhost:8080\n" http://localhost:8080
