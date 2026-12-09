#!/bin/sh
# Worker des tâches de fond des plugins en développement (file plugin_jobs, ADR 0011), relancé automatiquement :
# il s'arrête après chaque bascule du registre des plugins et après un plantage.
#   tools/dev-jobs-worker.sh        (Ctrl+C deux fois pour arrêter)
cd "$(dirname "$0")/../backend" || exit 1
trap 'exit 0' INT TERM
while true; do
	# Seul consommateur en développement : un message « livré » au démarrage vient d'un worker qui a planté.
	php bin/console dbal:run-sql "UPDATE messenger_messages SET delivered_at = NULL WHERE queue_name = 'plugin_jobs' AND delivered_at IS NOT NULL" >/dev/null 2>&1
	php bin/console messenger:consume plugin_jobs -vv --time-limit=3600
	echo "[dev-jobs-worker] worker arrêté (bascule des plugins ou plantage), relance…"
	sleep 1
done
