#!/bin/bash
# Despliegue en Plesk. Lo ejecuta la extensión Git de Plesk tras cada "git pull":
#   Git > Configuración del repositorio > Acciones de despliegue adicionales:  bash deploy.sh
# Es seguro ejecutarlo varias veces.
set -euo pipefail
cd "$(dirname "$0")"

# PHP 8.3+ de Plesk (se puede forzar con PHP_BIN=/ruta/a/php)
PHP="${PHP_BIN:-}"
if [ -z "$PHP" ]; then
  for candidate in /opt/plesk/php/8.4/bin/php /opt/plesk/php/8.3/bin/php "$(command -v php || true)"; do
    if [ -n "$candidate" ] && [ -x "$candidate" ]; then PHP="$candidate"; break; fi
  done
fi
[ -n "$PHP" ] || { echo "No se encontró PHP 8.3+. Indica PHP_BIN."; exit 1; }

# Composer de Plesk o del sistema
COMPOSER="${COMPOSER_BIN:-}"
if [ -z "$COMPOSER" ]; then
  for candidate in /usr/lib/plesk-9.0/composer.phar /usr/lib64/plesk-9.0/composer.phar "$(command -v composer || true)"; do
    if [ -n "$candidate" ] && [ -f "$candidate" ]; then COMPOSER="$candidate"; break; fi
  done
fi
[ -n "$COMPOSER" ] || { echo "No se encontró Composer. Instala la extensión PHP Composer de Plesk o indica COMPOSER_BIN."; exit 1; }

echo "== PHP: $($PHP -r 'echo PHP_VERSION;') · Composer: $COMPOSER"

echo "== Dependencias"
"$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress

mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache
chmod -R u+rwX storage bootstrap/cache

if [ ! -f .env ]; then
  cp .env.example .env
  "$PHP" artisan key:generate --force
  echo "!! Se ha creado .env a partir de .env.example. Rellena la base de datos, el correo y Stripe y vuelve a desplegar."
fi

# Sin base de datos configurada no se puede migrar: se deja la web lista para cuando se rellene el .env.
if ! grep -Eq '^DB_DATABASE=.+' .env; then
  "$PHP" artisan optimize:clear
  echo "!! Falta DB_DATABASE en .env: no se han ejecutado las migraciones."
  exit 0
fi

echo "== Migraciones"
"$PHP" artisan migrate --force

echo "== Cachés"
"$PHP" artisan optimize

echo "== Despliegue completado"
