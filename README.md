# Imperium Clan Central

Application Symfony 8 + Angular 22 extensible par **plugins**, publiés sur un market et installés par un
administrateur depuis l'interface, sans redéploiement. Construite sur `secure-skeleton` (guidelines
sécurité de l'équipe) et habillée par [IC Angular UiKit](https://angular.uikit.imperiumclan.fr/)
(thème `imperium-dark`).

| Partie | Stack |
| --- | --- |
| `backend/` | Symfony 8.1, PHP 8.4, Doctrine, PostgreSQL 16, Messenger (worker des plugins) |
| `frontend/` | Angular 22, Native Federation (hôte), ic-angular-uikit |
| `examples/plugins/` | plugin d'exemple `imperium.hello` (fonctionnalité, partie Symfony) |
| `frontend/projects/plugin-hello` | partie Angular du plugin d'exemple |
| `plugins/imperium-logs` + `frontend/projects/plugin-logs` | plugin d'administration **Journaux** (`imperium.logs`) |
| `plugins/imperium-i18n` + `frontend/projects/plugin-i18n` | plugin d'administration **Traductions** (`imperium.i18n`) : langues, formats, outil de traduction, partage via le market |
| `plugins/imperium-tmdb` | plugin de **service** TMDB (`imperium.tmdb`) : films, séries, personnes, images, pour les autres plugins |
| `frontend/projects/icc-sdk` | SDK partagé avec les plugins (traduction, dates, monnaies) |
| `tools/i18n/` | extraction des chaînes traduisibles (`extract-all.sh`, ADR 0007) |
| `tools/dev-market/` | market de développement (empaquetage, signature, API) |

## Administration

| Rubrique | Droit | Contenu |
| --- | --- | --- |
| Configuration du site | `core.settings.manage` | nom du site, thème par défaut, thèmes proposés aux utilisateurs |
| Utilisateurs | `core.users.manage` | comptes, rôles, activation, mot de passe |
| Rôles et droits | `core.roles.manage` | rôles composés de droits (cœur + plugins installés) |
| Menus | `core.menus.manage` | entrées et position : haut (principal), gauche (secondaire), droite (alternatif), pied de page |
| Envoi d'e-mails | `core.smtp.manage` | serveur SMTP (mot de passe chiffré XChaCha20-Poly1305, clé `ICC_DATA_KEY`), e-mail de test |
| Plugins | `core.plugins.manage` | market, installation, mise à jour, activation |

Le rôle système **Administrateur** a tous les droits, y compris ceux des plugins installés plus tard. Règles
anti-élévation de privilèges, dernier administrateur protégé : [ADR 0004](docs/adr/0004-droits-menus-configuration.md).
Chaque utilisateur choisit son thème et son nom affiché dans **Mon compte**.

## Plugins en bref

Trois types : **fonctionnalité** (pages et menus du site), **service** (backend seul), **administration**
(pages dans l'Administration, chacune protégée par un droit) — [ADR 0005](docs/adr/0005-types-de-plugins.md).

1. Le market publie chaque version d'un plugin : archive zip, SHA-256, **signature Ed25519**.
2. Dans **Plugins › Market**, un administrateur clique sur Installer : l'API crée une opération (202) et
   le worker la traite : téléchargement, vérifications, extraction, préchauffage du cache et migrations
   avec un registre candidat, puis bascule atomique du registre.
3. Le plugin est en ligne : routes `/api/ext/{id}`, page Angular `/p/{id}` chargée à la demande.

Documentation : [ADR 0003](docs/adr/0003-plugins.md) ·
[format du paquet](docs/plugins/manifest.md) ·
[contrat d'API du market](docs/plugins/marketplace-api.md) ·
[développer un plugin](docs/plugins/developing.md).

## Démarrer en développement

```bash
docker compose up -d                       # PostgreSQL 16
cd backend
composer install
echo 'APP_SECRET='$(php -r 'echo bin2hex(random_bytes(16));') > .env.local
echo 'ICC_DATA_KEY='$(php -r 'echo base64_encode(random_bytes(32));') >> .env.local
php bin/console doctrine:migrations:migrate -n
php bin/console app:setup                    # droits du cœur, rôles système, menus par défaut (idempotent)
php bin/console app:user:create vous@example.fr --admin
symfony server:start --no-tls --port=8000 -d
../tools/dev-worker.sh                       # worker des plugins (relancé automatiquement)

cd ../frontend
npm ci
npx ng serve frontend                       # http://localhost:4200, /api relayé vers :8000
```

Pour installer le plugin d'exemple, suivez [développer un plugin](docs/plugins/developing.md)
(market de développement local).

## Production (Docker)

Une image FrankenPHP (`iemperor/imperium-clan-central`) sert l'interface et l'API ; la même image fait tourner
les workers. Les plugins s'installent depuis un market (image `iemperor/imperium-clan-market`, dépôt séparé, livré
avec Journaux et Traduction).

**Instance + market sur le même serveur** (recommandé) : [`deploy/`](deploy/README.md) — `compose.yaml`, `.env.example`
(deux adresses publiques, aucun secret) et la configuration du reverse proxy. **Instance seule** :

```bash
cp docker/.env.example docker/.env          # adresse publique (le market est demandé à l'installation)
docker compose -f docker/compose.yaml --env-file docker/.env up -d    # --build pour construire l'image localement
docker compose -f docker/compose.yaml logs app | grep INSTALLATION   # code d'installation
```

Premier lancement, sans aucun secret à fournir :

- le conteneur PostgreSQL génère son mot de passe dans un volume partagé (lu en lecture seule par l'application, qui
  en déduit `DATABASE_URL` et `LOCK_DSN`) et le réapplique au compte à chaque démarrage ;
- `APP_SECRET` et `ICC_DATA_KEY` sont générés dans `/data/.env.prod.local` (lu par Symfony via le lien
  `/app/.env.prod.local`, workers et `docker exec` compris ; une variable d'environnement non vide reste prioritaire) ;
- tant qu'aucun compte n'existe, `app:setup:code` affiche un code d'installation dans les journaux ; l'interface
  (`/setup`) le demande pour créer le premier administrateur (`/api/setup`, public, limité à 10 essais / 15 min par IP,
  fermé dès le premier compte). Présentation Docker Hub : `DOCKERHUB.md`.
- le formulaire d'installation demande aussi le market : adresse testée depuis le serveur (`/api/setup/marketplace-test`,
  code d'installation exigé), clé de signature affichée puis approuvée (`MarketplaceSettings`, en plus de
  `ICC_PLUGIN_TRUSTED_KEYS`) ; modifiable dans Administration → Plugins. `ICC_MARKETPLACE_URL`, si définie, l'impose.

Le volume `/data` (plugins installés et caches compilés) est partagé par `app` et `worker`.
`ICC_SAFE_MODE=1` démarre sans plugin en cas de problème.

## Vérifications

- Backend : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`, `php bin/phpunit`
- Frontend : `npx ng lint`, `npx ng test --watch=false`, `npx ng build frontend`, `npx ng build plugin-hello`
