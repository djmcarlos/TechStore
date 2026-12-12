#!/usr/bin/env bash
# Arranque de um serviço: migrações → processos de fundo (consumidor + relé do outbox, ou reconciliador) → API HTTP.
# Se qualquer processo terminar, o contentor sai e o Docker (restart: unless-stopped) volta a arrancá-lo.
set -u
cd /app
SERVICE="${SERVICE:?defina SERVICE (encomendas|armazem|faturacao)}"
case "$SERVICE" in
  encomendas) PORT=3001 ;;
  armazem)    PORT=3002 ;;
  faturacao)  PORT=3003 ;;
  *) echo "SERVICE inválido: $SERVICE" >&2; exit 2 ;;
esac

until php artisan migrate --path="database/migrations/$SERVICE" --force; do
  echo "à espera da base de dados $SERVICE…" >&2
  sleep 1
done

pids=()
if [ "$SERVICE" = "encomendas" ] && [ "${MODE:-hybrid}" = "sync" ]; then
  php artisan app:reconcile & pids+=($!)
else
  php artisan app:consume & pids+=($!)
  php artisan app:relay & pids+=($!)
fi

# API: servidor embutido do PHP com vários workers (PHP_CLI_SERVER_WORKERS) para pedidos simultâneos
PHP_CLI_SERVER_WORKERS="${WORKERS:-8}" php -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 \
  -S "0.0.0.0:$PORT" -t public public/router.php & pids+=($!)

trap 'kill "${pids[@]}" 2>/dev/null; exit 0' TERM INT
wait -n
echo "um processo terminou; a sair para o Docker reiniciar o serviço" >&2
kill "${pids[@]}" 2>/dev/null
exit 1
