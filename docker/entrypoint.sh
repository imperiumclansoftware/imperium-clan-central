#!/bin/sh
# Démarre Imperium Clan Central : vérifie la configuration, prépare la base et le cache,
# puis lance le serveur web (par défaut) ou la commande donnée (le worker des plugins).
set -e

missing=''
for name in APP_SECRET DATABASE_URL ICC_DATA_KEY ICC_MARKETPLACE_URL ICC_PLUGIN_TRUSTED_KEYS; do
	eval "value=\${$name:-}"
	[ -n "$value" ] || missing="$missing $name"
done
if [ -n "$missing" ]; then
	echo "Imperium Clan Central : variables d'environnement manquantes :$missing (voir docker/.env.example)." >&2
	exit 1
fi

mkdir -p "$ICC_PLUGINS_DIR" "$APP_CACHE_DIR" /data/caddy /data/caddy-config

echo 'Imperium Clan Central : attente de la base de données…'
tries=0
until error=$(php bin/console dbal:run-sql -q 'SELECT 1' 2>&1); do
	tries=$((tries + 1))
	if [ "$tries" -ge 60 ]; then
		reason=$(printf '%s\n' "$error" | grep -Eo 'FATAL: .*|could not translate host name .*|Connection refused' | head -n 1 | cut -c1-200)
		echo "Imperium Clan Central : base de données injoignable après 2 minutes : ${reason:-$error}" >&2
		exit 1
	fi
	sleep 2
done

# Le conteneur web prépare la base (cœur + plugins actifs) et le cache ; le worker les utilise.
if [ "$1" = 'frankenphp' ]; then
	php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
	php bin/console messenger:setup-transports --no-interaction
	php bin/console app:setup --no-interaction
	php bin/console cache:warmup
fi

exec "$@"
