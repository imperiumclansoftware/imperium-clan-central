#!/bin/sh
# Démarre Imperium Clan Central : complète la configuration (secrets générés au premier lancement, connexion à la
# base déduite du mot de passe que le conteneur PostgreSQL a généré), prépare la base et le cache, affiche le code
# d'installation tant qu'aucun compte n'existe, puis lance le serveur web (par défaut) ou la commande donnée (workers).
set -e

# Secrets et réglages calculés, sur le volume persistant ; Symfony les lit via /app/.env.prod.local (lien vers ce
# fichier), y compris pour « docker compose exec app php bin/console ». Une variable d'environnement non vide reste
# prioritaire. À sauvegarder avec la base : ICC_DATA_KEY déchiffre les secrets stockés en base.
SECRETS_FILE=/data/.env.prod.local

mkdir -p "$ICC_PLUGINS_DIR" "$APP_CACHE_DIR" /data/caddy /data/caddy-config

WEB=0
[ "$1" = 'frankenphp' ] && WEB=1
missing=''
generated=''

# set_value NOM VALEUR : remplace la ligne NOM du fichier (serveur web seulement, les workers démarrent après lui).
set_value() {
	[ "$WEB" = 1 ] || return 0
	(
		umask 077
		tmp="$SECRETS_FILE.$$"
		{ [ -f "$SECRETS_FILE" ] && grep -v "^$1=" "$SECRETS_FILE" || true; } > "$tmp"
		printf "%s='%s'\n" "$1" "$2" >> "$tmp"
		mv "$tmp" "$SECRETS_FILE"
	)
}

# ensure_secret NOM 'code PHP qui affiche une valeur' : variable fournie > fichier > génération (serveur web seulement)
ensure_secret() {
	eval "value=\${$1:-}"
	[ -n "$value" ] && return 0
	unset "$1" # vide : laisser Symfony lire le fichier
	if [ -f "$SECRETS_FILE" ] && grep -q "^$1=" "$SECRETS_FILE"; then
		return 0
	fi
	if [ "$WEB" != 1 ]; then
		missing="$missing $1"
		return 0
	fi
	set_value "$1" "$(php -r "$2")"
	generated="$generated $1"
}

ensure_secret APP_SECRET 'echo bin2hex(random_bytes(32));'
ensure_secret ICC_DATA_KEY 'echo base64_encode(random_bytes(32));'
[ -n "$generated" ] && echo "Imperium Clan Central : secrets générés dans $SECRETS_FILE :$generated (sauvegardez le volume /data)."

# Connexion à PostgreSQL : DATABASE_URL fournie, sinon déduite du fichier de mot de passe partagé par le conteneur
# de la base (généré par lui au premier lancement, relu à chaque démarrage : un changement est repris).
if [ -z "${DATABASE_URL:-}" ]; then
	unset DATABASE_URL
	password_file=${DATABASE_PASSWORD_FILE:-/run/icc-db/password}
	tries=0
	until [ -s "$password_file" ]; do
		tries=$((tries + 1))
		if [ "$tries" -ge 30 ]; then
			echo "Imperium Clan Central : ni DATABASE_URL ni mot de passe de la base ($password_file) : voir docker/compose.yaml." >&2
			exit 1
		fi
		sleep 2
	done
	# Mot de passe encodé pour l'URL ; « % » doublé car Symfony résout DATABASE_URL (%paramètre%).
	db=$(DB_PASSWORD_FILE="$password_file" php -r '
		$p = rawurlencode(trim((string) file_get_contents(getenv("DB_PASSWORD_FILE"))));
		$h = getenv("DATABASE_HOST") ?: "database"; $o = getenv("DATABASE_PORT") ?: "5432";
		$u = rawurlencode(getenv("DATABASE_USER") ?: "icc"); $n = rawurlencode(getenv("DATABASE_NAME") ?: "icc");
		echo "postgresql://$u:".str_replace("%", "%%", $p)."@$h:$o/$n?serverVersion=16&charset=utf8\n";
		echo "postgresql+advisory://$u:$p@$h:$o/$n\n";')
	DATABASE_URL=$(printf '%s\n' "$db" | sed -n 1p)
	export DATABASE_URL
	set_value DATABASE_URL "$DATABASE_URL"
	if [ -z "${LOCK_DSN:-}" ]; then
		LOCK_DSN=$(printf '%s\n' "$db" | sed -n 2p)
		export LOCK_DSN
		set_value LOCK_DSN "$LOCK_DSN"
	fi
fi

[ -n "${ICC_MARKETPLACE_URL:-}" ] || missing="$missing ICC_MARKETPLACE_URL"
if [ -n "$missing" ]; then
	echo "Imperium Clan Central : configuration manquante :$missing (voir docker/.env.example)." >&2
	exit 1
fi
if { [ -z "${ICC_PLUGIN_TRUSTED_KEYS:-}" ] || [ "$ICC_PLUGIN_TRUSTED_KEYS" = '{}' ]; } && [ ! -s "${ICC_PLUGIN_TRUSTED_KEYS_FILE:-/nonexistent}" ]; then
	echo "Imperium Clan Central : aucune clé de market approuvée (ICC_PLUGIN_TRUSTED_KEYS), aucun plugin ne pourra être installé (clé du market : php bin/console market:public-key)." >&2
fi

echo 'Imperium Clan Central : attente de la base de données…'
tries=0
until error=$(php bin/console dbal:run-sql -q 'SELECT 1' 2>&1); do
	tries=$((tries + 1))
	case "$error" in
	*'password authentication failed'*)
		# Le conteneur de la base réapplique son mot de passe à chaque démarrage : laisser le temps de le faire.
		if [ "$tries" -ge 15 ]; then
			echo "Imperium Clan Central : PostgreSQL refuse le mot de passe. Avec la base fournie (compose), redémarrez-la : docker compose restart database ; sinon vérifiez DATABASE_URL." >&2
			exit 1
		fi
		;;
	esac
	if [ "$tries" -ge 60 ]; then
		reason=$(printf '%s\n' "$error" | grep -Eo 'FATAL: .*|could not translate host name .*|Connection refused' | head -n 1 | cut -c1-200)
		echo "Imperium Clan Central : base de données injoignable après 2 minutes : ${reason:-$error}" >&2
		exit 1
	fi
	sleep 2
done

# Le conteneur web prépare la base (cœur + plugins actifs) et le cache ; les workers les utilisent.
if [ "$WEB" = 1 ]; then
	php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
	php bin/console messenger:setup-transports --no-interaction
	php bin/console app:setup --no-interaction
	php bin/console cache:warmup
	# Tant qu'aucun compte n'existe : code à saisir dans l'interface pour créer le premier administrateur.
	php bin/console app:setup:code --no-interaction
fi

exec "$@"
