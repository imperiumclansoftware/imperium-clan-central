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

Il vous faut l'adresse d'un market et sa clé publique (sur le market :
`php bin/console market:public-key` → `{"market":"<clé>"}`). Pour héberger aussi le market, voir
[Client et market sur le même hôte](#client-et-market-sur-le-même-hôte).

### 1. Fichier `.env`

```dotenv
APP_SECRET=          # openssl rand -hex 32
ICC_DATA_KEY=        # openssl rand -base64 32 — chiffre les secrets en base : à sauvegarder, ne jamais changer
POSTGRES_PASSWORD=   # openssl rand -hex 16
ICC_URL=https://clan.exemple.fr
ICC_MARKETPLACE_URL=https://market.exemple.fr
ICC_PLUGIN_TRUSTED_KEYS={"market":"<clé publique du market>"}
ICC_MARKETPLACE_TOKEN=   # facultatif : partage des traductions (market:instance:create sur le market)
```

### 2. `compose.yaml`

```yaml
x-icc-environment: &icc-environment
  APP_SECRET: ${APP_SECRET:?}
  ICC_DATA_KEY: ${ICC_DATA_KEY:?}
  DATABASE_URL: postgresql://icc:${POSTGRES_PASSWORD}@database:5432/icc?serverVersion=16&charset=utf8
  DEFAULT_URI: ${ICC_URL}
  TRUSTED_PROXIES: private_ranges
  ICC_MARKETPLACE_URL: ${ICC_MARKETPLACE_URL:?}
  ICC_MARKETPLACE_TOKEN: ${ICC_MARKETPLACE_TOKEN:-}
  ICC_PLUGIN_TRUSTED_KEYS: ${ICC_PLUGIN_TRUSTED_KEYS:?}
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
docker compose exec app php bin/console app:user:create vous@exemple.fr --admin   # premier administrateur
```

Connectez-vous, puis **Administration → Plugins → Market** pour installer Journaux et Traduction.

> **HTTPS obligatoire.** Le conteneur parle HTTP sur le port 80 et l'API redirige vers HTTPS en production : placez
> un reverse proxy TLS devant (Traefik, Caddy, Nginx…) et gardez `TRUSTED_PROXIES` pour qu'il soit reconnu.

## Client et market sur le même hôte

Un seul fichier pour les deux applications, chacune avec sa base. Le client joint le market par son **adresse
publique HTTPS** (celle du reverse proxy), comme le feraient d'autres instances.

```dotenv
# .env
APP_SECRET=
ICC_DATA_KEY=
POSTGRES_PASSWORD=
ICC_URL=https://clan.exemple.fr
MARKET_APP_SECRET=
MARKET_POSTGRES_PASSWORD=
MARKET_SIGNING_KEY=        # docker run --rm iemperor/imperium-clan-market php bin/console market:keygen
MARKET_URL=https://market.exemple.fr
ICC_PLUGIN_TRUSTED_KEYS=   # rempli après le premier démarrage du market (étape 2)
```

```yaml
x-icc-environment: &icc-environment
  APP_SECRET: ${APP_SECRET:?}
  ICC_DATA_KEY: ${ICC_DATA_KEY:?}
  DATABASE_URL: postgresql://icc:${POSTGRES_PASSWORD}@database:5432/icc?serverVersion=16&charset=utf8
  DEFAULT_URI: ${ICC_URL}
  TRUSTED_PROXIES: private_ranges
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
      APP_SECRET: ${MARKET_APP_SECRET:?}
      DATABASE_URL: postgresql://market:${MARKET_POSTGRES_PASSWORD}@market-database:5432/market?serverVersion=16&charset=utf8
      DEFAULT_URI: ${MARKET_URL}
      TRUSTED_PROXIES: private_ranges
      MARKET_SIGNING_KEY: ${MARKET_SIGNING_KEY:?}
      MARKET_SIGNING_KEY_ID: market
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
3. Comptes administrateurs :
   ```bash
   docker compose exec app php bin/console app:user:create vous@exemple.fr --admin
   docker compose exec market php bin/console app:user:create vous@exemple.fr --admin
   ```
4. Reverse proxy TLS : `clan.exemple.fr` → port 8080, `market.exemple.fr` → port 8040.

## Variables d'environnement

| Variable | Obligatoire | Rôle |
|---|---|---|
| `APP_SECRET` | oui | Secret Symfony (`openssl rand -hex 32`) |
| `ICC_DATA_KEY` | oui | Chiffrement des secrets en base, 32 octets base64. À sauvegarder ; la changer oblige à ressaisir les secrets |
| `DATABASE_URL` | oui | PostgreSQL 16 |
| `ICC_MARKETPLACE_URL` | oui | Adresse du market |
| `ICC_PLUGIN_TRUSTED_KEYS` | oui | Clés publiques approuvées : `{"keyId":"base64"}` (`{}` = aucune installation possible) |
| `ICC_MARKETPLACE_TOKEN` | non | Jeton d'instance du market (partage des traductions) |
| `LOCK_DSN` | conseillé | Verrou partagé des opérations sur les plugins (PostgreSQL advisory locks) |
| `DEFAULT_URI` | conseillé | Adresse publique de l'instance |
| `TRUSTED_PROXIES` | derrière un proxy | Ex. `private_ranges` |
| `ICC_SAFE_MODE` | non | `1` = démarrer sans aucun plugin (récupération) |

Le volume `/data` (plugins installés, caches compilés, fichiers des plugins) est partagé par `app`, `worker` et
`jobs` : sauvegardez-le avec la base.

## Tags

| Tag | Contenu |
|---|---|
| `0.1.4`, `latest` | Première version publiée (cœur 0.1.4) |
