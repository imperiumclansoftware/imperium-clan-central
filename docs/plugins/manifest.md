# Format d'un paquet de plugin

Un plugin est une archive zip. L'extraction (`SafeZipExtractor`) et le manifeste (`PluginManifest`) sont
validés strictement : tout écart fait refuser le paquet.

## Arborescence

```text
plugin.json                 manifeste (obligatoire)
README.md, LICENSE          facultatifs
backend/
  src/{Bundle}.php          classe du bundle, extends App\Plugin\Sdk\AbstractPlugin
  src/Controller/           routes montées sous /api/ext/{id}
  src/Entity/               entités Doctrine (mapping par attributs)
  src/…                     autres services (autowire + autoconfigure)
  migrations/               migrations Doctrine, namespace {namespace}Migrations
frontend/                   build Native Federation du remote (remoteEntry.json, *.js, *.css…)
docs/*.md                   documentation technique (Markdown), espace « Documentation technique » des administrateurs
i18n/sources.json           chaînes traduisibles du domaine {id} (produit par tools/i18n/extract.mjs)
i18n/<langue>.json          traductions livrées par l'éditeur (en.json, pt-BR.json…), lues comme données
```

Règles d'extraction : chemins relatifs sans `..`, `\`, segment vide ni fichier caché ; aucun lien
symbolique ; PHP et YAML seulement sous `backend/src` et `backend/migrations` ; sous `frontend/`, seulement
`js mjs json css svg png webp jpg woff2 txt` (pas de HTML) ; sous `i18n/`, seulement `sources.json` et
`<langue>.json` ; 2000 entrées, 10 Mo par fichier, 100 Mo au
total au plus.

## `plugin.json`

```json
{
  "schema": 1,
  "id": "imperium.hello",
  "name": "Salutations",
  "version": "1.0.1",
  "description": "…",
  "vendor": "Imperium Clan Software",
  "core": "^0.1",
  "backend": {
    "namespace": "Plugin\\Imperium\\Hello\\",
    "bundle": "Plugin\\Imperium\\Hello\\HelloPlugin"
  },
  "permissions": [
    { "code": "greetings.view", "label": "Voir les salutations", "description": "…" },
    { "code": "greetings.create", "label": "Saluer le clan" }
  ],
  "frontend": {
    "remoteEntry": "remoteEntry.json",
    "exposedModule": "./routes",
    "menu": [{ "label": "Salutations", "path": "", "icon": "message-circle", "permission": "greetings.view" }]
  }
}
```

| Champ | Règle |
| --- | --- |
| `schema` | `1` |
| `type` | `feature` (défaut) : pages `/p/{id}` et menus du site ; `service` : backend seul, pas de `frontend` ; `admin` : pages `/admin/p/{id}` dans l'Administration, chaque entrée de `frontend.menu` exige `permission` |
| `id` | `editeur.nom` (voir le contrat du market), 64 caractères au plus |
| `name`, `vendor` | 80 caractères au plus, sans caractère de contrôle |
| `version` | version sémantique |
| `description` | facultatif, 500 caractères au plus |
| `core` | contrainte Composer satisfaite par `App\Plugin\CoreVersion::VERSION` |
| `backend.namespace` | `Plugin\Editeur\Nom\`, unique sur l'instance |
| `backend.bundle` | classe directement dans `backend.namespace`, fichier `backend/src/{Classe}.php` |
| `frontend.remoteEntry` | chemin relatif d'un `.json` sous `frontend/` ; son champ `name` doit valoir `id` |
| `frontend.exposedModule` | module exposé qui exporte `routes: Routes` (ex. `./routes`) |
| `frontend.menu` | 10 entrées au plus : `label` (40 car.), `path` relatif à `/p/{id}`, `icon` (nom Font Awesome parmi ceux proposés pour les menus, facultatif ; un ancien nom Lucide est converti), `permission` (code relatif d'un droit déclaré, facultatif) |
| `roles` | 20 rôles au plus : `code` (`reader`), `name`, `description`, `permissions` (codes relatifs de droits déclarés). Code complet : `{id}.{code}` ; importés à l'installation, retirés à la désinstallation (ADR 0006) |
| `settings` | 30 réglages au plus (cœur ≥ 0.1.1) : `code` (`apiToken`), `label`, `description`, `type` (`text`, `secret`, `url`, `integer`, `boolean`, `choice`), `required`, `default` (interdit pour `secret`), `choices` (`[{value, label}]`, type `choice`), `min`/`max` (`integer`), `maxLength` (≤ 2000). Saisis dans Administration › Plugins › Réglages ; `secret` chiffré (ICC_DATA_KEY) et jamais renvoyé au navigateur ; supprimés à la désinstallation (ADR 0008) |
| `frontend.widgets` | 10 widgets de tableau de bord au plus (cœur ≥ 0.1.2) : `code` (`trending`), `title`, `description`, `icon` (nom Font Awesome du jeu de l'hôte), `permission` (droit relatif), `defaultSize` `{w, h}` (grille de 12 colonnes), `minW`/`minH`/`maxW`/`maxH`, `maxInstances`. Exige `frontend.widgetsModule` (module exposé qui exporte `widgets = { code: Composant }`). Type dans la disposition : `{id, points → _}--{code}` |
| `frontend.widgetsModule` | Module exposé des widgets (ex. `./widgets`). `frontend.exposedModule` devient facultatif quand le plugin n'a pas de pages ; un plugin de type `service` peut ainsi fournir des widgets |
| `dependencies` | Plugins requis (cœur ≥ 0.1.3) : objet `{"imperium.tmdb": "^1.2"}` (identifiant → contrainte Composer), 10 au plus. Installés automatiquement depuis le market s'ils manquent ; un plugin requis déjà installé doit être activé et compatible. Un plugin requis ne peut être ni désactivé ni désinstallé tant qu'un plugin en dépend (ADR 0010) |
| `optionalDependencies` | Plugins facultatifs (cœur ≥ 0.1.8) : même format que `dependencies`, 10 au plus, sans recouvrement. Jamais installés automatiquement ; utilisés s'ils sont activés, auquel cas leur version doit satisfaire la contrainte. Côté PHP : autowiring nullable et `App\Plugin\Sdk\ActivePlugins` ; côté Angular : `IccPlugins.has()` (ADR 0012) |
| `permissions` | 50 droits au plus : `code` (`greetings.create`, 64 car.), `label` (120 car.), `description` (300 car., facultatif). Code complet : `{id}.{code}` |

Les droits sont **importés à l'installation** (et resynchronisés à la mise à jour) : ils apparaissent dans
**Administration › Rôles et droits**. Ils sont **retirés à la désinstallation**, y compris des rôles qui les
accordaient. Les entrées de menu suivent la même règle ; un administrateur peut ensuite les déplacer.

Au moins une des parties `backend` ou `frontend` est requise. Tout autre champ est refusé.
