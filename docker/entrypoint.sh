#!/bin/sh
# Démarre Imperium Clan Central : complète la configuration (secrets générés au premier lancement), prépare la
# base et le cache, crée le premier administrateur, puis lance le serveur web (par défaut) ou la commande donnée
# (les workers des plugins).
set -e

# Secrets générés au premier lancement, sur le volume persistant ; Symfony les lit via /app/.env.prod.local
# (lien vers ce fichier), y compris pour « docker exec … php bin/console ». Une variable d'environnement non vide
# reste prioritaire. À sauvegarder avec la base : ICC_DATA_KEY déchiffre les secrets stockés en base.
SECRETS_FILE=/data/.env.prod.local
ADMIN_FILE=/data/premier-administrateur.txt

mkdir -p "$ICC_PLUGINS_DIR" "$APP_CACHE_DIR" /data/caddy /data/caddy-config

missing=''
generated=''
# ensure_secret NOM 'code PHP qui affiche une valeur' : variable fournie > fichier > génération (serveur web seulement)
ensure_secret() {
	eval "value=\${$1:-}"
	[ -n "$value" ] && return 0
	unset "$1" # vide : laisser Symfony lire le fichier
	if [ -f "$SECRETS_FILE" ] && grep -q "^$1=" "$SECRETS_FILE"; then
		return 0
	fi
	if [ "$GENERATE_SECRETS" != 1 ]; then
		missing="$missing $1"
		return 0
	fi
	value=$(php -r "$2")
	(umask 077 && printf "%s='%s'\n" "$1" "$value" >> "$SECRETS_FILE")
	generated="$generated $1"
}

GENERATE_SECRETS=0
[ "$1" = 'frankenphp' ] && GENERATE_SECRETS=1
ensure_secret APP_SECRET 'echo bin2hex(random_bytes(32));'
ensure_secret ICC_DATA_KEY 'echo base64_encode(random_bytes(32));'
[ -n "$generated" ] && echo "Imperium Clan Central : secrets générés dans $SECRETS_FILE :$generated (sauvegardez le volume /data)."

for name in DATABASE_URL ICC_MARKETPLACE_URL; do
	eval "value=\${$name:-}"
	[ -n "$value" ] || missing="$missing $name"
done
if [ -n "$missing" ]; then
	echo "Imperium Clan Central : configuration manquante :$missing (voir docker/.env.example)." >&2
	exit 1
fi
if [ -z "${ICC_PLUGIN_TRUSTED_KEYS:-}" ] || [ "$ICC_PLUGIN_TRUSTED_KEYS" = '{}' ]; then
	echo "Imperium Clan Central : ICC_PLUGIN_TRUSTED_KEYS vide, aucun plugin ne pourra être installé (clé du market : php bin/console market:public-key)." >&2
fi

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

# Le conteneur web prépare la base (cœur + plugins actifs) et le cache ; les workers les utilisent.
if [ "$1" = 'frankenphp' ]; then
	php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
	php bin/console messenger:setup-transports --no-interaction
	php bin/console app:setup --no-interaction
	php bin/console app:admin:bootstrap --no-interaction "${ICC_ADMIN_EMAIL:-admin@example.com}" "$ADMIN_FILE"
	[ -f "$ADMIN_FILE" ] && echo "Imperium Clan Central : identifiants du premier administrateur : docker compose exec app cat $ADMIN_FILE (puis supprimez le fichier)."
	php bin/console cache:warmup
fi

exec "$@"
