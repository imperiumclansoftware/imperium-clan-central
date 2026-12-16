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

## Démarrage rapide : instance et market sur le même serveur

**Aucun secret à fournir.** Au premier lancement, chaque base PostgreSQL génère son mot de passe (partagé avec son
application par un volume, réappliqué à chaque démarrage), chaque application génère ses clés, le market publie sa
clé publique pour l'instance, et chaque application affiche un **code d'installation** dans ses journaux pour créer
son premier administrateur depuis le navigateur.

Fichiers prêts à l'emploi : [`deploy/compose.yaml`](https://github.com/imperiumclansoftware/imperium-clan-central/blob/main/deploy/compose.yaml),
[`deploy/.env.example`](https://github.com/imperiumclansoftware/imperium-clan-central/blob/main/deploy/.env.example) et
[le guide](https://github.com/imperiumclansoftware/imperium-clan-central/blob/main/deploy/README.md) (exemples Nginx, Caddy, Traefik).

```bash
mkdir imperium && cd imperium
curl -fsSLO https://raw.githubusercontent.com/imperiumclansoftware/imperium-clan-central/main/deploy/compose.yaml
curl -fsSL -o .env https://raw.githubusercontent.com/imperiumclansoftware/imperium-clan-central/main/deploy/.env.example
$EDITOR .env                 # ICC_URL et MARKET_URL : vos adresses publiques HTTPS
docker compose up -d
docker compose logs icc market | grep INSTALLATION   # codes d'installation
```

Votre reverse proxy HTTPS relaie `ICC_URL` vers `127.0.0.1:8080` et `MARKET_URL` vers `127.0.0.1:8040`. Ouvrez
ensuite chaque adresse : le formulaire d'installation demande le code, l'adresse e-mail, le nom et le mot de passe
(12 caractères au moins) du premier administrateur. Il disparaît dès le premier compte créé. Puis, dans l'instance :
**Administration → Plugins → Market** pour installer Journaux et Traduction.

> **HTTPS obligatoire.** Les conteneurs parlent HTTP et redirigent vers HTTPS en production : placez un reverse
> proxy TLS devant (`TRUSTED_PROXIES=private_ranges` par défaut, pour qu'il soit reconnu).

## Instance seule

Avec un market hébergé ailleurs : [`docker/compose.yaml`](https://github.com/imperiumclansoftware/imperium-clan-central/blob/main/docker/compose.yaml).
Seule l'adresse publique de l'instance est à renseigner :

```bash
echo 'ICC_URL=https://clan.exemple.fr' > .env
docker compose up -d
docker compose logs app | grep INSTALLATION
```

Le formulaire d'installation demande ensuite l'**adresse du market**, la **teste** depuis le serveur et affiche sa
clé de signature : comparez-la à celle des journaux du market, approuvez-la, et les plugins s'installent. Vous pouvez
aussi reporter ce choix (**Administration → Plugins → Configurer le market**). Pour imposer le market par la
configuration : `ICC_MARKETPLACE_URL` et `ICC_PLUGIN_TRUSTED_KEYS`.

## Variables d'environnement

| Variable | Obligatoire | Rôle |
|---|---|---|
| `ICC_MARKETPLACE_URL` | non | Adresse publique du market, imposée (sinon choisie et testée dans l'interface) |
| `DEFAULT_URI` | conseillé | Adresse publique de l'instance |
| `ICC_PLUGIN_TRUSTED_KEYS` | non | Clés publiques approuvées en plus de celles approuvées dans l'interface : `{"keyId":"base64"}` |
| `ICC_PLUGIN_TRUSTED_KEYS_FILE` | non | Fichier JSON de clés en plus (compose complet : publié par le market voisin) |
| `DATABASE_PASSWORD_FILE` | non | Mot de passe généré par le conteneur PostgreSQL (`/run/icc-db/password`) |
| `DATABASE_HOST`, `DATABASE_PORT`, `DATABASE_NAME`, `DATABASE_USER` | non | Défauts `database`, `5432`, `icc`, `icc` |
| `DATABASE_URL` | non | Connexion complète, prioritaire sur les précédentes (base externe) |
| `TRUSTED_PROXIES` | derrière un proxy | Ex. `private_ranges` |
| `ICC_MARKETPLACE_TOKEN` | non | Jeton d'instance du market (partage des traductions) |
| `APP_SECRET`, `ICC_DATA_KEY` | non | Générés sinon (`ICC_DATA_KEY` chiffre les secrets en base) |
| `ICC_SAFE_MODE` | non | `1` = démarrer sans aucun plugin (récupération) |

## Données et sauvegardes

`/data` (clés générées dans `/data/.env.prod.local`, plugins installés, caches, fichiers des plugins) est partagé
par le serveur web et les workers : sauvegardez-le avec la base. Une nouvelle `ICC_DATA_KEY` rendrait illisibles
les secrets déjà stockés en base (mot de passe SMTP, réglages secrets des plugins).

## Mise à jour depuis 0.1.5

- Le premier administrateur n'est plus créé avec un mot de passe dans `/data/premier-administrateur.txt` : une
  installation existante garde ses comptes (supprimez ce fichier s'il existe encore).
- `POSTGRES_PASSWORD` n'est plus demandé. Si vous le fournissiez, il sert une dernière fois à créer le fichier de
  mot de passe partagé ; vous pouvez ensuite le retirer.
- Les fichiers compose ont un nom de projet (`imperium-clan-central`, `imperium`) : pour garder les volumes d'une
  installation lancée depuis le dossier `docker/`, ajoutez `-p docker` aux commandes.

## Tags

Pour le plugin de téléchargement (`imperium.downloader`), prenez une image `media` : `ICC_VERSION=media` dans le `.env`.
yt-dlp évolue souvent : faites régulièrement `docker compose pull`.

| Tag | Contenu |
|---|---|
| `0.2.1-media`, `media` | Même version que `0.2.1`, avec ffmpeg, yt-dlp et gallery-dl pour le plugin de téléchargement (`imperium.downloader`) |
| `0.2.1`, `latest` | ic-angular-uikit 0.6.1 : plus de barre de défilement verticale sous les onglets, libellés des graphiques horizontaux non tronqués |
| `0.2.0-media` | Même version que `0.2.0`, avec ffmpeg, yt-dlp et gallery-dl pour le plugin de téléchargement (`imperium.downloader`) |
| `0.2.0` | Icônes Font Awesome (ic-angular-uikit 0.6.0, les plugins doivent demander le cœur `^0.2`), extension PHP GD (détection des doublons de la galerie Célébrités) |
| `0.1.9-media` | Même version que `0.1.9`, avec ffmpeg, yt-dlp et gallery-dl pour le plugin de téléchargement (`imperium.downloader`) |
| `0.1.9` | Contrat `FileProvider` (plugin Fichiers), dépendances facultatives entre plugins ; les plugins hors cœur sont livrés par le dépôt imperium-clan-plugins via le market |
| `0.1.7-media` | Même version que `0.1.7`, avec ffmpeg, yt-dlp et gallery-dl pour le plugin de téléchargement (`imperium.downloader`) |
| `0.1.7` | Market demandé et testé au premier lancement (plus de `ICC_MARKETPLACE_URL` obligatoire), clé approuvée dans l'interface |
| `0.1.6` | Installation sans secret : mot de passe PostgreSQL généré, premier administrateur créé depuis l'interface, compose complet instance + market |
| `0.1.5` | Secrets et premier administrateur créés au premier lancement |
| `0.1.4` | Première version publiée |
