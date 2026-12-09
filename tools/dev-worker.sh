#!/bin/sh
# Worker des plugins en développement, relancé automatiquement comme en Docker (restart: unless-stopped) :
# il s'arrête volontairement après chaque bascule du registre pour recharger les plugins, et redémarre aussi
# après un plantage (code modifié pendant qu'il tourne).
#   tools/dev-worker.sh        (Ctrl+C deux fois pour arrêter)
cd "$(dirname "$0")/../backend" || exit 1
trap 'exit 0' INT TERM
while true; do
	# Seul consommateur en développement : un message « livré » au démarrage vient d'un worker qui a planté
	# (conteneur recompilé après une modification du code) ; il est remis dans la file au lieu d'attendre 1 h.
	php bin/console dbal:run-sql "UPDATE messenger_messages SET delivered_at = NULL WHERE queue_name = 'plugins' AND delivered_at IS NOT NULL" >/dev/null 2>&1
	php bin/console messenger:consume plugins -vv --time-limit=3600
	echo "[dev-worker] worker arrêté (bascule des plugins), relance…"
	sleep 1
done
