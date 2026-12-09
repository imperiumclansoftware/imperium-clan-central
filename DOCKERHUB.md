# Imperium Clan Central

Plateforme modulaire du clan **Imperium** dans **une seule image** : interface Angular, API Symfony et serveur web
(FrankenPHP : Caddy + PHP 8.4). Interface en français, traduisible.

- **Plugins** installés, mis à jour, activés ou désinstallés depuis l'interface, à partir d'un **market**
  ([`iemperor/imperium-clan-market`](https://hub.docker.com/r/iemperor/imperium-clan-market)). Chaque paquet est
  vérifié (signature Ed25519 d'une clé approuvée, empreinte SHA-256) avant installation ; les dépendances entre
  plugins sont installées automatiquement.
- **Administration** : utilisateurs, rôles et droits (y compris ceux déclarés par les plugins), menus, réglages du
  site, thèmes, SMTP, réglages de chaque plugin (secrets chiffrés en base).
- **Accueil** en tableau de bord personnalisable, avec les widgets des plugins.
- **Documentation technique** générée pour le cœur et chaque plugin installé.

La même image fait tourner le serveur web et les deux workers (opérations sur les plugins, tâches de fond des plugins).

Code source : https://github.com/imperiumclansoftware/imperium-clan-central

## Démarrage rapide (Docker Compose)

Aucun secret à préparer : au **premier lancement**, l'image génère `APP_SECRET` et `ICC_DATA_KEY`, puis crée le
**premier administrateur**. Il vous faut seulement le mot de passe de la base, l'adresse d'un market et sa clé publique (sur le market :
`php bin/console market:public-key` → `{"market":"<clé>"}`). Pour héberger aussi le market, voir
[Client et market sur le même hôte](#client-et-market-sur-le-même-hôte).

### 1. Fichier `.env`

```dotenv
POSTGRES_PASSWORD=   # openssl rand -hex 16
ICC_URL=https://clan.exemple.fr
ICC_ADMIN_EMAIL=vous@exemple.fr
ICC_MARKETPLACE_URL=https://market.exemple.fr
ICC_PLUGIN_TRUSTED_KEYS={"market":"<clé publique du market>"}
ICC_MARKETPLACE_TOKEN=   # facultatif : partage des traductions (market:instance:create sur le market)
```

### 2. `compose.yaml`

```yaml
x-icc-environment: &icc-environment
  DATABASE_URL: postgresql://icc:${POSTGRES_PASSWORD}@database:5432/icc?serverVersion=16&charset=utf8
  DEFAULT_URI: ${ICC_URL}
  TRUSTED_PROXIES: private_ranges
  ICC_ADMIN_EMAIL: ${ICC_ADMIN_EMAIL:-admin@example.com}
  ICC_MARKETPLACE_URL: ${ICC_MARKETPLACE_URL:?}
  ICC_MARKETPLACE_TOKEN: ${ICC_MARKETPLACE_TOKEN:-}
  ICC_PLUGIN_TRUSTED_KEYS: ${ICC_PLUGIN_TRUSTED_KEYS:-{}}   # vide = aucune installation de plugin possible
  # Verrou des opérations sur les plugins, partagé par les conteneurs
  LOCK_DSN: postgresql+advisory://icc:${POSTGRES_PASSWORD}@database:5432/icc

services:
  app:
    image: iemperor/imperium-clan-central:latest
    restart: unless-stopped
    ports: ["8080:80"]
    environment: *icc-environment
    volumes:
      - icc_data:/data
    depends_on:
      database:
        condition: service_healthy

  # Opérations sur les plugins. S'arrête après chaque bascule du registre : « restart » le relance.
  worker:
    image: iemperor/imperium-clan-central:latest
    restart: unless-stopped
    command: ["php", "bin/console", "messenger:consume", "plugins", "--time-limit=3600", "--memory-limit=256M"]
    environment: *icc-environment
    healthcheck:
      disable: true
    volumes:
      - icc_data:/data
    depends_on:
      app:
        condition: service_healthy

  # Tâches de fond des plugins
  jobs:
    image: iemperor/imperium-clan-central:latest
    restart: unless-stopped
    command: ["php", "bin/console", "messenger:consume", "plugin_jobs", "--time-limit=3600", "--memory-limit=256M"]
    environment: *icc-environment
    healthcheck:
      disable: true
    volumes:
      - icc_data:/data
    depends_on:
      app:
        condition: service_healthy

  database:
    image: postgres:16-alpine
    restart: unless-stopped
    environment:
      POSTGRES_DB: icc
      POSTGRES_USER: icc
      POSTGRES_PASSWORD: ${POSTGRES_PASSWORD:?}
    healthcheck:
      test: ["CMD", "pg_isready", "-d", "icc", "-U", "icc"]
      interval: 5s
      timeout: 5s
      retries: 10
    volumes:
      - database_data:/var/lib/postgresql/data

volumes:
  icc_data:
  database_data:
```

```bash
docker compose up -d
docker compose exec app cat /data/premier-administrateur.txt    # adresse et mot de passe du premier administrateur
```

Le mot de passe, aléatoire, n'est **jamais affiché dans les logs**. Connectez-vous, changez-le
(**Administration → Utilisateurs**), supprimez le fichier (`docker compose exec app rm /data/premier-administrateur.txt`),
puis **Administration → Plugins → Market** pour installer Journaux et Traduction.

> **HTTPS obligatoire.** Le conteneur parle HTTP sur le port 80 et l'API redirige vers HTTPS en production : placez
> un reverse proxy TLS devant (Traefik, Caddy, Nginx…) et gardez `TRUSTED_PROXIES` pour qu'il soit reconnu.

## Client et market sur le même hôte

Un seul fichier pour les deux applications, chacune avec sa base. Le client joint le market par son **adresse
publique HTTPS** (celle du reverse proxy), comme le feraient d'autres instances.

```dotenv
# .env — les autres secrets sont générés au premier lancement
POSTGRES_PASSWORD=
MARKET_POSTGRES_PASSWORD=
ICC_URL=https://clan.exemple.fr
MARKET_URL=https://market.exemple.fr
ADMIN_EMAIL=vous@exemple.fr
ICC_PLUGIN_TRUSTED_KEYS=   # rempli après le premier démarrage du market (étape 2)
```

```yaml
x-icc-environment: &icc-environment
  DATABASE_URL: postgresql://icc:${POSTGRES_PASSWORD}@database:5432/icc?serverVersion=16&charset=utf8
  DEFAULT_URI: ${ICC_URL}
  TRUSTED_PROXIES: private_ranges
  ICC_ADMIN_EMAIL: ${ADMIN_EMAIL:-admin@example.com}
  ICC_MARKETPLACE_URL: ${MARKET_URL}
  ICC_PLUGIN_TRUSTED_KEYS: ${ICC_PLUGIN_TRUSTED_KEYS:-{}}
  LOCK_DSN: postgresql+advisory://icc:${POSTGRES_PASSWORD}@database:5432/icc

services:
  app:
    image: iemperor/imperium-clan-central:latest
    restart: unless-stopped
    ports: ["8080:80"]
    environment: *icc-environment
    volumes: [icc_data:/data]
    depends_on: { database: { condition: service_healthy } }

  worker:
    image: iemperor/imperium-clan-central:latest
    restart: unless-stopped
    command: ["php", "bin/console", "messenger:consume", "plugins", "--time-limit=3600", "--memory-limit=256M"]
    environment: *icc-environment
    healthcheck: { disable: true }
    volumes: [icc_data:/data]
    depends_on: { app: { condition: service_healthy } }

  jobs:
    image: iemperor/imperium-clan-central:latest
    restart: unless-stopped
    command: ["php", "bin/console", "messenger:consume", "plugin_jobs", "--time-limit=3600", "--memory-limit=256M"]
    environment: *icc-environment
    healthcheck: { disable: true }
    volumes: [icc_data:/data]
    depends_on: { app: { condition: service_healthy } }

  database:
    image: postgres:16-alpine
    restart: unless-stopped
    environment: { POSTGRES_DB: icc, POSTGRES_USER: icc, POSTGRES_PASSWORD: "${POSTGRES_PASSWORD:?}" }
    healthcheck: { test: ["CMD", "pg_isready", "-d", "icc", "-U", "icc"], interval: 5s, timeout: 5s, retries: 10 }
    volumes: [database_data:/var/lib/postgresql/data]

  market:
    image: iemperor/imperium-clan-market:latest
    restart: unless-stopped
    ports: ["8040:80"]
    environment:
      DATABASE_URL: postgresql://market:${MARKET_POSTGRES_PASSWORD}@market-database:5432/market?serverVersion=16&charset=utf8
      DEFAULT_URI: ${MARKET_URL}
      TRUSTED_PROXIES: private_ranges
      MARKET_ADMIN_EMAIL: ${ADMIN_EMAIL:-admin@example.com}
    volumes: [market_data:/data]
    depends_on: { market-database: { condition: service_healthy } }

  market-database:
    image: postgres:16-alpine
    restart: unless-stopped
    environment: { POSTGRES_DB: market, POSTGRES_USER: market, POSTGRES_PASSWORD: "${MARKET_POSTGRES_PASSWORD:?}" }
    healthcheck: { test: ["CMD", "pg_isready", "-d", "market", "-U", "market"], interval: 5s, timeout: 5s, retries: 10 }
    volumes: [market_database_data:/var/lib/postgresql/data]

volumes:
  icc_data:
  database_data:
  market_data:
  market_database_data:
```

1. `docker compose up -d` — le market publie Journaux et Traduction au premier démarrage.
2. `docker compose exec market php bin/console market:public-key` → copiez la sortie dans `ICC_PLUGIN_TRUSTED_KEYS`,
   puis `docker compose up -d` pour l'appliquer au client.
3. Identifiants des premiers administrateurs (un par application) :
   ```bash
   docker compose exec app cat /data/premier-administrateur.txt
   docker compose exec market cat /data/premier-administrateur.txt
   ```
4. Reverse proxy TLS : `clan.exemple.fr` → port 8080, `market.exemple.fr` → port 8040.

## Variables d'environnement

| Variable | Obligatoire | Rôle |
|---|---|---|
| `DATABASE_URL` | oui | PostgreSQL 16 |
| `ICC_MARKETPLACE_URL` | oui | Adresse du market |
| `ICC_PLUGIN_TRUSTED_KEYS` | conseillé | Clés publiques approuvées : `{"keyId":"base64"}` (`{}` = aucune installation possible) |
| `ICC_MARKETPLACE_TOKEN` | non | Jeton d'instance du market (partage des traductions) |
| `LOCK_DSN` | conseillé | Verrou partagé des opérations sur les plugins (PostgreSQL advisory locks) |
| `DEFAULT_URI` | conseillé | Adresse publique de l'instance |
| `TRUSTED_PROXIES` | derrière un proxy | Ex. `private_ranges` |
| `ICC_ADMIN_EMAIL` | non | Adresse du premier administrateur (défaut `admin@example.com`) |
| `APP_SECRET` | non | Secret Symfony (généré sinon) |
| `ICC_DATA_KEY` | non | Chiffrement des secrets en base, 32 octets base64 (générée sinon) |
| `ICC_SAFE_MODE` | non | `1` = démarrer sans aucun plugin (récupération) |

## Secrets générés

`APP_SECRET` et `ICC_DATA_KEY` sont générés au premier lancement dans `/data/.env.prod.local` (lisible par le seul
utilisateur du conteneur) et réutilisés à chaque démarrage, par les workers et par `docker compose exec … php
bin/console`. Pour fournir vos propres valeurs, ajoutez-les à `environment` : une variable non vide est prioritaire.
Si vous les fournissiez déjà (version 0.1.4), **gardez-les** : une nouvelle `ICC_DATA_KEY` rendrait illisibles les
secrets déjà stockés en base (mot de passe SMTP, réglages secrets des plugins).

Le volume `/data` (secrets générés, plugins installés, caches compilés, fichiers des plugins) est partagé par `app`, `worker` et
`jobs` : sauvegardez-le avec la base.

## Tags

| Tag | Contenu |
|---|---|
| `0.1.5`, `latest` | Secrets et premier administrateur créés au premier lancement |
| `0.1.4` | Première version publiée |
