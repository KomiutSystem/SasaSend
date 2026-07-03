#!/bin/sh
# SasaSend API image boot. ONE image, selectable role via $CONTAINER_ROLE:
#   web (default) → nginx + php-fpm on Railway's $PORT (also owns migrations)
#   worker        → php artisan queue:work (SMS + other queued jobs)
#   scheduler     → php artisan schedule:work (cron-style tasks)
# Any failure aborts the boot (Railway retries).
set -e

ROLE="${CONTAINER_ROLE:-web}"

# Config cache is safe for every role (env is already injected by Railway).
php artisan config:cache

if [ "$ROLE" = "worker" ]; then
  echo "Booting as QUEUE WORKER (queue:work)…"
  # --max-time recycles the process hourly so leaked memory is reclaimed. We
  # loop rather than exec so the container's PID 1 never exits (a clean exit
  # would NOT trip Railway's ON_FAILURE restart policy). Migrations are owned
  # by the web role, so web and worker never race on them.
  while true; do
    php artisan queue:work --tries=3 --sleep=3 --timeout=90 --max-time=3600 \
      || echo "queue:work exited ($?); restarting in 2s…"
    sleep 2
  done
fi

if [ "$ROLE" = "scheduler" ]; then
  echo "Booting as SCHEDULER (schedule:work)…"
  exec php artisan schedule:work
fi

# ── web (default) ─────────────────────────────────────────────────────────
export PORT="${PORT:-8080}"
envsubst '${PORT}' < /etc/nginx/nginx.conf.template > /etc/nginx/nginx.conf

php artisan route:cache

# The web role owns schema migrations, so web and worker never race on them.
php artisan migrate --force || echo "WARN: migrate failed this boot; will retry on restart"

# php-fpm in the background, nginx in the foreground (PID 1 → clean shutdowns).
php-fpm -D
exec nginx -g 'daemon off;'
