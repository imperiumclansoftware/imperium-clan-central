# Installer Imperium Clan Central et Imperium Clan Market sur le même serveur

`compose.yaml` lance les deux applications, chacune avec sa base PostgreSQL 16 :

| Service | Rôle |
|---|---|
| `icc` | Imperium Clan Central (serveur web), HTTP sur `127.0.0.1:${ICC_PORT}` (8080) |
| `icc-worker`, `icc-jobs` | installation des plugins, tâches de fond des plugins |
| `icc-database` | PostgreSQL d'Imperium Clan Central |
| `market` | Imperium Clan Market, HTTP sur `127.0.0.1:${MARKET_PORT}` (8040) |
| `market-database` | PostgreSQL du market |

**Aucun secret à fournir.** Au premier lancement :

- chaque base génère son mot de passe dans un petit volume partagé, lu (en lecture seule) par son application ;
  à chaque démarrage le mot de passe est réappliqué au compte PostgreSQL, si bien qu'il ne peut jamais diverger
  d'une base déjà initialisée ;
- chaque application génère ses clés (`APP_SECRET`, `ICC_DATA_KEY`, clé de signature du market) dans son volume ;
- le market publie sa clé publique pour l'instance : les plugins qu'il distribue (Journaux, Traduction) sont
  installables sans configuration ;
- chaque application affiche dans ses journaux un **code d'installation** qui permet de créer son premier
  administrateur depuis le navigateur.

## Prérequis

- Docker Engine 24+ avec Docker Compose v2.
- Un reverse proxy HTTPS déjà en place sur le serveur (Nginx, Caddy, Traefik, Apache…), et deux noms de domaine
  pointant vers le serveur, par exemple `icc.example.org` et `market.example.org`.
  Les deux applications refusent le HTTP simple en production : elles redirigent vers HTTPS.

## Installation

```sh
mkdir imperium && cd imperium
# compose.yaml et .env.example de ce dossier (deploy/ du dépôt imperium-clan-central)
cp .env.example .env
$EDITOR .env          # ICC_URL et MARKET_URL : vos adresses publiques HTTPS
docker compose up -d
docker compose ps     # attendre que icc et market soient « healthy » (1 à 2 minutes au premier lancement)
```

Configurez ensuite le reverse proxy (ci-dessous), puis créez les premiers administrateurs.

## Premiers administrateurs

```sh
docker compose logs market | grep INSTALLATION
docker compose logs icc    | grep INSTALLATION
```

Ouvrez `https://market.example.org` puis `https://icc.example.org` : tant qu'aucun compte n'existe, chaque
application affiche le formulaire d'installation (code, adresse e-mail, nom, mot de passe d'au moins 12 caractères).
Le formulaire disparaît dès le premier compte créé. Le code change à chaque redémarrage tant que l'installation
n'est pas terminée ; après 10 essais erronés en 15 minutes, l'adresse IP doit patienter.

## Reverse proxy

Le proxy doit transmettre `Host` et `X-Forwarded-For` / `X-Forwarded-Proto` (https). Les applications font confiance
à ces en-têtes quand ils viennent d'une adresse privée (`TRUSTED_PROXIES=private_ranges`, réseaux Docker compris).
Prévoyez des envois de 64 Mo vers le market (publication de plugins).

### Nginx

```nginx
server {
    listen 443 ssl;
    http2 on;
    server_name icc.example.org;
    # ssl_certificate … ; ssl_certificate_key … ;
    client_max_body_size 64m;
    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
        proxy_read_timeout 120s;
    }
}

server {
    listen 443 ssl;
    http2 on;
    server_name market.example.org;
    # ssl_certificate … ; ssl_certificate_key … ;
    client_max_body_size 64m;
    location / {
        proxy_pass http://127.0.0.1:8040;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto https;
    }
}
```

Avec Nginx, l'adresse vue par les applications est `127.0.0.1` relayée par Docker (adresse privée du réseau
Docker) : la valeur par défaut de `TRUSTED_PROXIES` convient.

### Caddy

```caddyfile
icc.example.org {
    reverse_proxy 127.0.0.1:8080
}
market.example.org {
    request_body {
        max_size 64MB
    }
    reverse_proxy 127.0.0.1:8040
}
```

### Traefik (proxy dans Docker)

Traefik joignant les conteneurs directement, ajoutez dans un fichier `compose.override.yaml` le réseau de Traefik
et ses labels :

```yaml
services:
  icc:
    networks: [default, traefik]
    labels:
      traefik.enable: "true"
      traefik.http.routers.icc.rule: Host(`icc.example.org`)
      traefik.http.routers.icc.tls.certresolver: letsencrypt
      traefik.http.services.icc.loadbalancer.server.port: "80"
  market:
    networks: [default, traefik]
    labels:
      traefik.enable: "true"
      traefik.http.routers.market.rule: Host(`market.example.org`)
      traefik.http.routers.market.tls.certresolver: letsencrypt
      traefik.http.services.market.loadbalancer.server.port: "80"
networks:
  traefik:
    external: true
```

### L'instance doit joindre le market par son adresse publique

Imperium Clan Central télécharge les plugins depuis `MARKET_URL` (même origine que les liens du market). Si le
serveur ne peut pas se joindre lui-même par son adresse publique (« hairpin NAT » non pris en charge par la box ou
le pare-feu), décommentez `extra_hosts` dans `compose.yaml` : le nom du market est alors résolu vers le proxy de
cette machine (`host-gateway`), qui doit écouter sur toutes les interfaces.

## Exploitation

```sh
docker compose pull && docker compose up -d       # mise à jour
docker compose logs -f icc market                 # journaux
docker compose exec icc php bin/console list      # commandes d'administration
```

**Plugin de téléchargement** (`imperium.downloader`) : il a besoin de ffmpeg, yt-dlp et gallery-dl, présents
seulement dans l'image `media`. Mettez `ICC_VERSION=media` dans `.env` puis `docker compose pull && docker compose up -d`
(icc, icc-worker et icc-jobs prennent la même image). yt-dlp évolue souvent : refaites un `pull` régulièrement.

**Sauvegardes** : les volumes `imperium_icc_data` et `imperium_market_data` (clés générées, plugins, archives) et
les bases (`docker compose exec icc-database pg_dump -U icc icc`, `docker compose exec market-database pg_dump -U
market market`). Perdre `imperium_icc_data` rend illisibles les secrets chiffrés en base ; perdre
`imperium_market_data` change la clé de signature du market.

**Mot de passe PostgreSQL** : il est dans les volumes `*_db_secret`. Pour en imposer un, renseignez
`ICC_POSTGRES_PASSWORD` / `MARKET_POSTGRES_PASSWORD` avant le premier lancement (ou supprimez le volume `*_db_secret`
puis redémarrez : le nouveau mot de passe est appliqué à la base existante).

**Diagnostic PostgreSQL** :

| Symptôme | Cause et remède |
|---|---|
| `icc` ou `market` attend la base indéfiniment | `docker compose logs icc-database` : disque plein, volume corrompu, version de PostgreSQL différente de celle qui a créé le volume (16 attendu). |
| « PostgreSQL refuse le mot de passe » | `docker compose restart icc-database` (ou `market-database`) : le mot de passe partagé est réappliqué au démarrage. |
| Deux installations se mélangent | chaque projet Compose a ses volumes : `name: imperium` dans ce fichier ; n'utilisez pas le même dossier/nom pour deux installations. |
