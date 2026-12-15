# ADR 0003 — Plugins installables depuis un market

- Statut : accepté
- Date : 2026-11-25

## Contexte

Imperium Clan Central doit accueillir des fonctionnalités livrées à part (plugins), publiées sur un market
(application séparée, dans un autre dépôt) et installées par un administrateur depuis l'interface, sans
recompiler ni redéployer l'application. Un plugin apporte du code Symfony (routes, entités, migrations,
services) et du code Angular (pages, menu).

L'application est livrée en image Docker immuable : `composer require` en production est exclu.

## Décision

### Paquet et confiance

- Un plugin est une archive zip : `plugin.json` (manifeste strict, `docs/plugins/manifest.md`), `backend/`, `frontend/`.
- Le market publie, pour chaque version, l'empreinte SHA-256 de l'archive et une **signature Ed25519** de
  la déclaration `ICC-PLUGIN-V1\n{id}\n{version}\n{sha256}` (libsodium). L'instance n'accepte que les clés
  listées dans `ICC_PLUGIN_TRUSTED_KEYS`. La signature lie l'archive à son identifiant et à sa version :
  impossible de rejouer l'archive signée d'un autre plugin ou d'une autre version.
- L'archive n'est téléchargée que depuis l'origine du market (pas de SSRF via `downloadUrl`), avec une
  taille plafonnée et vérifiée.
- L'extraction est défensive (`SafeZipExtractor`) : pas de zip slip, de lien symbolique, de fichier caché ;
  arborescence imposée ; PHP seulement sous `backend/src` et `backend/migrations` ; tailles plafonnées.
- **Un plugin installé est du code de confiance** : son PHP s'exécute dans le processus Symfony et son
  JavaScript dans la page, avec les droits de l'application. La signature est la frontière de sécurité :
  la revue du code d'un plugin se fait au moment de la publication sur le market.

### Chargement côté Symfony

- `registry.json` (dans le volume des plugins) liste les plugins **activés**. Le `Kernel` le lit à chaque
  démarrage : autoload PSR-4 (`Plugin\Editeur\Nom\` → `backend/src`), bundle (`AbstractPlugin`), routes
  confinées sous `/api/ext/{id}` (donc soumises au refus par défaut d'`access_control`), mappings Doctrine
  et migrations.
- Le répertoire de cache est suffixé par l'empreinte (xxh128) des plugins actifs : chaque jeu de plugins a
  son propre conteneur compilé.
- Toute modification (installer, mettre à jour, activer, désactiver, désinstaller) est une **opération
  asynchrone** traitée par un worker Messenger unique (`plugins`), sous verrou :
  1. écriture d'un registre candidat `registry.next.json` ;
  2. `cache:warmup` puis `doctrine:migrations:migrate` dans des sous-processus qui lisent le candidat ;
  3. si tout réussit, `rename()` atomique du candidat en `registry.json`. Sinon, le registre actif est intact
     et l'opération est marquée en échec avec un message lisible.
- Après une bascule, le worker s'arrête : son superviseur le relance avec les handlers des plugins.
- `ICC_SAFE_MODE=1` démarre sans aucun plugin (récupération). Un registre illisible est ignoré.
- La désinstallation supprime le code mais **conserve les tables** du plugin (pas de migration `down`
  automatique, risque de perte de données). Une purge explicite pourra être ajoutée.

### Chargement côté Angular

- **Native Federation** (`@angular-architects/native-federation`, import maps + es-module-shims) : l'hôte
  partage Angular, RxJS, `ic-angular-uikit` (et `lucide` jusqu'au cœur 0.1.9, ADR 0015) en singletons ; chaque plugin est un remote dont le
  nom est son identifiant (vérifié à l'installation) et qui expose ses routes (`./routes`).
- Après connexion, l'hôte lit `GET /api/plugins` et ajoute une route `/p/{id}` par plugin ; le code n'est
  téléchargé qu'à la première visite. Les fichiers sont servis par l'API (`/api/plugin-assets/{id}/{version}/…`),
  même origine, réservés aux utilisateurs connectés, URL versionnées immuables.
- Contrainte : un plugin doit être compilé avec les **mêmes versions** des dépendances partagées que l'hôte
  (`strictVersion`). Le SDK des plugins fixera ces versions.

### CSP

La CSP stricte reste en place avec Trusted Types imposé. Native Federation impose deux ajouts :

- `script-src 'self' blob:` : es-module-shims réécrit les modules ES et les charge depuis des URL `blob:` ;
- `trusted-types … es-module-shims nfo` : politiques nommées de es-module-shims et du runtime Native
  Federation (ce dernier valide le JSON des import maps et les URL de modules).

Avec Trusted Types imposé, aucun puits DOM n'accepte d'URL de script brute ; une URL `blob:` ne peut être
créée que par du code déjà exécuté sur l'origine. Le risque ajouté est jugé faible.

## Alternatives écartées

- **Bundles Composer + `composer require` en production** : image mutable, dépendances non maîtrisées,
  pas d'atomicité.
- **Web Components (Angular Elements)** : isolation plus forte, mais bundles lourds (Angular embarqué par
  plugin) et intégration pauvre (routage, DI, thème).
- **Import maps natives** (sans `blob:`) : nécessite un nonce par requête et la fusion d'import maps
  ajoutées après le chargement des modules, encore inégalement prise en charge par les navigateurs.

## Conséquences

- Le volume des plugins (`/data/plugins`) et le cache (`/data/cache`) doivent être persistants et partagés
  entre le serveur web et le worker.
- Une mise à jour majeure d'Angular dans le cœur impose de republier les plugins (contrainte `core`).
- Les plugins ne peuvent pas (encore) apporter leurs propres dépendances Composer ou npm non partagées.
