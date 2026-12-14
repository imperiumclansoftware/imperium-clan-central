# Contrat d'API du market (v1)

Ce document est le contrat entre Imperium Clan Central (client) et le market (application séparée).
Implémentation de référence : le dépôt `imperium-clan-market` (`/home/coder/projects/imperium-clan-market`).
Le market de développement `tools/dev-market/` en est une implémentation minimale, sans base de données.

- Base : adresse du market (ex. `https://market.example.org`), choisie et testée dans l’interface de l’instance (`GET /api/v1/keys` + `GET /api/v1/plugins`) ou imposée par `ICC_MARKETPLACE_URL` ; en HTTPS en production.
- Authentification : facultative. Si `ICC_MARKETPLACE_TOKEN` est renseigné, chaque requête porte
  `Authorization: Bearer <jeton>`.
- Réponses JSON en `application/json`, UTF-8, ≤ 1 Mo. Pas de redirection (le client ne les suit pas).
- Tout champ inattendu est ignoré ; tout champ requis manquant ou invalide fait rejeter la réponse.

## Identifiants et versions

- `id` : `editeur.nom`, minuscules, chiffres et tirets (`^[a-z][a-z0-9]*(-[a-z0-9]+)*\.[a-z][a-z0-9]*(-[a-z0-9]+)*$`), 64 caractères au plus.
- `version` : version sémantique `MAJEUR.MINEUR.CORRECTIF[-pré-version]`.
- `core` : contrainte Composer sur la version du cœur (ex. `^0.1`).
- `dependencies` : plugins requis, objet `{"editeur.nom": "contrainte Composer"}` (10 au plus), toujours un objet
  (`{}` sans dépendance). Facultatif pour les instances : absent = aucune dépendance.
- `optionalDependencies` (manifeste du paquet, cœur ≥ 0.1.8) : même format, validé à la publication (10 au plus,
  sans recouvrement avec `dependencies`) mais non exposé par l'API ; l'instance le lit dans le manifeste signé
  (ADR 0012). Les plugins facultatifs n'ont pas à être publiés sur le même market.

## `GET /api/v1/plugins?q=&page=&limit=`

Catalogue paginé (`limit` ≤ 50).

```json
{
  "items": [
    { "id": "imperium.hello", "name": "Salutations", "vendor": "Imperium Clan Software",
      "summary": "≤ 300 caractères", "latestVersion": "1.0.1", "type": "feature", "dependencies": {} }
  ],
  "page": 1,
  "total": 1
}
```

`type` (facultatif, `feature` par défaut) : `feature`, `service` ou `admin`, repris du manifeste de la dernière version.
`dependencies` : plugins requis par la dernière version.

## `GET /api/v1/plugins/{id}`

Fiche d'un plugin et ses versions disponibles (100 au plus, la plus récente d'abord). Un plugin retiré par
un administrateur du market reste consultable (`disabled: true`, motif) mais n'a plus de version disponible ;
une version retirée n'est plus listée.

```json
{
  "id": "imperium.hello", "name": "Salutations", "vendor": "Imperium Clan Software",
  "summary": "…", "latestVersion": "1.0.1", "description": "≤ 2000 caractères",
  "sourceUrl": "https://… (dépôt des sources indiqué par l'éditeur, ou null)",
  "disabled": false, "disabledReason": "",
  "releases": [
    { "version": "1.0.1", "core": "^0.1", "publishedAt": "2026-11-25T12:00:00+00:00", "changelog": "…",
      "dependencies": { "imperium.tmdb": "^1.2" } }
  ]
}
```

## `GET /api/v1/plugins/{id}/releases/{version}`

Détail d'une version, avec ses informations d'intégrité.

```json
{
  "id": "imperium.hello",
  "version": "1.0.1",
  "core": "^0.1",
  "publishedAt": "2026-11-25T12:00:00+00:00",
  "changelog": "",
  "dependencies": {},
  "size": 436630,
  "sha256": "64 caractères hexadécimaux minuscules",
  "keyId": "market-2026",
  "signature": "signature Ed25519 détachée, base64",
  "downloadUrl": "/api/v1/plugins/imperium.hello/releases/1.0.1/download"
}
```

- `size` : taille exacte de l'archive, ≤ 50 Mo.
- `downloadUrl` : chemin relatif, ou URL absolue sur **la même origine** que le market (sinon refusée).
- `signature` : `sodium_crypto_sign_detached(statement, clé privée)` où
  `statement = "ICC-PLUGIN-V1\n" + id + "\n" + version + "\n" + sha256`.
- `keyId` : nom de la clé ; l'instance doit avoir la clé publique correspondante dans
  `ICC_PLUGIN_TRUSTED_KEYS` (`{"market-2026": "<clé publique base64>"}`). Pour une rotation, publier avec
  la nouvelle clé après que les instances l'ont ajoutée.

## `GET {downloadUrl}`

L'archive zip (`application/zip`), exactement `size` octets. Format : `docs/plugins/manifest.md`.
Version ou plugin retiré : `410 Gone` (`{ "error": "…", "reason": "motif" }`), de même pour le détail de version.

## `GET /api/v1/status?ids=imperium.logs,imperium.hello`

Public. État des plugins installés sur une instance (50 identifiants au plus ; inconnus ignorés). L'instance
**signale** les retraits dans Administration › Plugins, sans rien désactiver d'elle-même.

```json
{ "items": [ { "id": "imperium.logs", "disabled": false, "reason": "", "disabledReleases": { "1.1.0": "motif" }, "latestVersion": "1.2.0" } ] }
```

## Traductions

Partage des traductions entre instances (plugin `imperium.i18n`, ADR 0007). Le texte source français est la
clé ; un **domaine** est `core` ou l'identifiant d'un plugin ; une langue suit `^[a-z]{2,3}(-[A-Z]{2})?$`
(jamais `fr`, langue source). Une traduction doit reprendre exactement les paramètres `{nom}` de sa source.

### `GET /api/v1/translations?locale=&domain=`

Public. Paquets validés par la modération (filtres facultatifs).

```json
{ "items": [ { "domain": "imperium.logs", "locale": "en", "version": 3, "count": 64, "updatedAt": "2026-11-30T09:00:00+00:00" } ] }
```

### `GET /api/v1/translations/{domain}/{locale}`

Public. Contenu d'un paquet ; `404` s'il n'existe pas, `410` s'il a été retiré (absent alors de la liste).

```json
{ "domain": "imperium.logs", "locale": "en", "version": 3, "updatedAt": "…", "entries": { "Journaux": "Logs" } }
```

L'instance revalide chaque entrée (chaînes ≤ 2000 caractères, source connue du domaine, mêmes paramètres)
et n'écrase jamais une traduction saisie à la main.

### `POST /api/v1/translations/contributions`

Authentifié par **jeton d'instance** : `Authorization: Bearer iccm_…` (`ICC_MARKETPLACE_TOKEN`, créé par
`bin/console market:instance:create <nom>` sur le market, révocable). Hors session : pas de jeton CSRF.

```json
{ "domain": "core", "locale": "de", "entries": { "Annuler": "Abbrechen" } }
```

- `202` : `{ "id": "uuid v7", "status": "pending", "accepted": 1, "rejected": 0 }` — les entrées invalides
  sont écartées et comptées dans `rejected`.
- `401` jeton absent, inconnu ou révoqué ; `413` corps > 2 Mo ; `422` domaine, langue ou entrées invalides,
  plugin inconnu du market ; `429` plus de 20 contributions en attente pour l'instance.
- Rien n'est diffusé avant modération (`bin/console market:translations:review`) : une contribution
  acceptée est fusionnée dans le paquet `(domaine, langue)`, dont `version` augmente.

### `GET /api/v1/translations/contributions/{id}`

Même jeton ; seulement pour l'instance qui a envoyé la contribution (sinon `404`).

```json
{ "id": "…", "status": "pending | accepted | rejected", "reason": "motif d'un refus" }
```

## Publication par les éditeurs (hors contrat des instances)

Les comptes éditeurs sont créés par les administrateurs du market. Publication par l'interface (session) ou par
`/api/v1/publisher/…` avec une clé personnelle (`Authorization: Bearer icmk_…`) : `POST plugins` et
`POST translations` (multipart, champ `file` : zip, tar ou tar.gz ; `.json` pour une traduction ; `sourceUrl`,
`changelog`), `GET submissions[/{id}]`. Les lockfiles joints (`composer.lock`, `package-lock.json`) sont analysés
sur OSV.dev puis retirés : gravité ≤ moyenne → publication automatique, sinon revue. Détails : documentation du
market (section « Publier depuis votre compte ou par l'API »).

## Obligations du market

- Vérifier à la publication que l'archive respecte le format (mêmes règles que `SafeZipExtractor` et
  `PluginManifest`) et que `plugin.json` correspond à `id` / `version`.
- Ne jamais republier un couple `id` + `version` avec un contenu différent.
- Refuser une version dont un plugin requis (`dependencies`) n'a aucune version disponible qui satisfait la contrainte.
- Valider `optionalDependencies` comme `dependencies`, sans exiger que ces plugins soient publiés.
- Garder la clé privée de signature hors du serveur web (HSM, coffre ou machine de publication dédiée).
- Revoir le code publié : un plugin installé s'exécute avec les droits de l'application (ADR 0003).
- Modérer chaque contribution de traductions avant diffusion ; ne stocker que l'empreinte HMAC des jetons d'instance.
