# Développer un plugin

Trois types (`type` dans `plugin.json`, voir [ADR 0005](../adr/0005-types-de-plugins.md)) :
`feature` (pages `/p/{id}` et menus du site), `service` (backend seul) et `admin` (pages `/admin/p/{id}` dans
l'Administration, chacune protégée par un droit). Plugin d'administration de référence : `plugins/imperium-logs`
(+ `frontend/projects/plugin-logs`).

Les plugins officiels hors cœur (TMDB, Célébrités, Médias, Fichiers, Téléchargements, API Ninjas, Wikipédia, Immich et
l'exemple Hello) sont dans le dépôt **imperium-clan-plugins** ([ADR 0014](../adr/0014-depot-des-plugins.md)) : chemins notés
`imperium-clan-plugins/…` ci-dessous. Exemple complet : `imperium-clan-plugins/plugins/imperium-hello` (backend) et
`imperium-clan-plugins/frontend/projects/plugin-hello` (Angular). Ce dépôt fige la version du cœur utilisée (`core.json`),
fournit les vérifications (`tools/check.sh`), l'empaquetage (`tools/build.sh`) et la CI qui attache chaque version
publiée (tag `<id>@<version>`) à une release GitHub / GitLab, importée ensuite dans le market.

## Backend (Symfony)

- Classe de bundle : `final class HelloPlugin extends App\Plugin\Sdk\AbstractPlugin {}`. Toutes les classes
  de `backend/src` (sauf `Entity/`) deviennent des services autowirés et autoconfigurés.
- Contrôleurs dans `backend/src/Controller/` : leurs routes sont préfixées par `/api/ext/{id}` et nommées
  `plugin_{id}_…`. Elles exigent un utilisateur connecté (`access_control`) ; ajoutez un Voter par ressource
  et des DTO validés, comme dans le cœur (skill `symfony-angular-security`).
- Droits : déclarez-les dans `plugin.json` (`permissions`), puis vérifiez-les avec leur code complet :
  `#[IsGranted('imperium.hello.greetings.create')]`. Côté Angular, `GET /api/session` renvoie les droits de
  l'utilisateur (`user.permissions`) pour masquer ce qu'il ne peut pas faire — l'API reste la seule garantie.
- Entités dans `backend/src/Entity/`, UUID v7, tables préfixées `plugin_{id}_` (points et tirets → `_`).
- Migrations dans `backend/migrations/`, namespace `{namespace}Migrations`. Elles sont jouées à
  l'installation, à l'activation et à la mise à jour ; écrivez-les idempotentes quand c'est possible.
- Pas de dépendance Composer propre pour l'instant : seulement ce que fournit le cœur.
- Configurer un autre bundle du cœur (Monolog, Messenger…) : surchargez `prependExtension()` du bundle, comme
  `LogsPlugin` qui ajoute un gestionnaire Monolog tant que le plugin est actif.
- Tables `plugin_{éditeur}_{nom}_…` : le `doctrine:migrations:diff` du cœur les ignore ; écrivez les migrations du
  plugin à la main (idempotentes : `CREATE TABLE IF NOT EXISTS`…).

## Frontend (Angular, Native Federation)

- Un remote Native Federation dont le `name` est l'identifiant du plugin (`federation.config.mjs`).
- Il expose `./routes`, qui exporte `routes: Routes`, montées sous `/p/{id}`.
- Partagez les mêmes dépendances que l'hôte (`fromPackageJson`, `singleton`, `strictVersion`) : Angular,
  RxJS, `ic-angular-uikit` (0.6 depuis le cœur 0.2.0). Ne fournissez pas `provideHttpClient` dans les routes : le
  `HttpClient` de l'hôte porte déjà le cookie de session, le XSRF et la redirection 401.
- Icônes : Font Awesome Free en SVG (ADR 0015). Le jeu `fa:` de l'hôte (`frontend/src/app/core/icons.ts`) est
  utilisable tel quel ; pour une autre icône, importez-la de `@fortawesome/free-solid-svg-icons` et déclarez votre
  propre jeu (`provideUiIcons([fontAwesomeSvg([faWrench], 'monplugin')])`, puis `monplugin:wrench`). Ne nommez pas
  votre jeu `fa` : il masquerait celui de l'hôte. `@fortawesome/*` n'est pas partagé (`skip` dans
  `federation.config.mjs`) : chaque bundle n'embarque que ses icônes.
- Appelez votre API par `/api/ext/{id}/…`. Aucun `innerHTML` ni `bypassSecurityTrust*` : la CSP impose
  Trusted Types.

## Réglages et plugins de service

- Un plugin déclare ses réglages dans `plugin.json` (`settings`, voir manifest.md) ; l'administrateur les saisit dans
  Administration › Plugins › **Réglages** (badge « À configurer » tant qu'un réglage obligatoire manque).
- Lecture côté Symfony : injecter `App\Plugin\Settings\PluginSettingsReader` puis `$settings->get('{id}', 'apiToken')`
  (valeur, défaut du manifeste ou null ; les secrets sont déchiffrés à la lecture, ne jamais les journaliser).
- Un plugin de **service** (`type: service`) n'a pas d'interface : il expose un service PHP aux autres plugins et,
  si besoin, une API REST `/api/ext/{id}` et un client dans `icc-sdk`. Exemple : `imperium-clan-plugins/plugins/imperium-tmdb` (TMDB),
  documenté dans la Documentation technique de l'instance.

## Tâches de fond et fichiers (cœur ≥ 0.1.4)

Voir [ADR 0011](../adr/0011-taches-de-fond-et-donnees-des-plugins.md). Exemple complet : `imperium-clan-plugins/plugins/imperium-downloader`.

- Travail long : routez votre message vers la file `plugin_jobs` dans `prependExtension()`
  (`'messenger' => ['routing' => [MonMessage::class => 'plugin_jobs']]`) et écrivez un handler `#[AsMessageHandler]`.
  Il est exécuté par le worker des tâches (`messenger:consume plugin_jobs`, service Docker `jobs`), relancé à chaque
  bascule du registre. Pas de nouvelle tentative automatique : enregistrez l'échec vous-même.
- Fichiers : injectez `App\Plugin\Storage\PluginStorage` et écrivez sous `$storage->directory('{id}')` (persistant,
  hors de `public/`, effacé à la désinstallation). Servez-les par un contrôleur protégé par un Voter.

## Publier des fichiers dans le gestionnaire (cœur ≥ 0.1.9)

Voir [ADR 0013](../adr/0013-fichiers-des-plugins.md) et `imperium-clan-plugins/plugins/imperium-files/docs/api.md`. Implémentez
`App\Plugin\Sdk\Files\FileProvider` (balisé automatiquement) pour que vos fichiers apparaissent dans le plugin
Fichiers : identifiants locaux opaques, droits vérifiés dans chaque méthode, `FileException` pour les refus.
Rangez vos fichiers dans des dossiers lisibles (`FileNames::sanitize()` / `unique()`) et enregistrez les chemins
relatifs au dossier de l'objet, pour qu'un renommage ne touche qu'un dossier. Exemples :
`imperium-clan-plugins/plugins/imperium-celebrities/backend/src/Files/`, `imperium-clan-plugins/plugins/imperium-media/backend/src/Files/`.

## Dépendances entre plugins

Un plugin qui utilise un autre plugin le déclare dans `plugin.json` (cœur ≥ 0.1.3, ADR 0010) :

```json
"core": "^0.1.3",
"dependencies": { "imperium.tmdb": "^1.2" }
```

- À l'installation, les plugins requis absents sont installés depuis le market (version compatible la plus récente)
  en même temps que le vôtre ; un plugin requis déjà installé doit être activé et dans une version compatible.
- Le cœur ne charge votre plugin qu'après ses dépendances : injectez directement leurs services
  (`public function __construct(private Tmdb $tmdb) {}`), sans tolérer leur absence. Côté Angular, utilisez leur
  client de `icc-sdk` (`TmdbClient`) — vérifiez quand même `status()` : un service peut être installé mais pas configuré.
- Un plugin requis ne peut être ni désactivé ni désinstallé tant que le vôtre en dépend ; une mise à jour de ce plugin
  vers une version hors de votre contrainte est refusée. Choisissez une contrainte large (`^1.2` plutôt que `1.2.0`).
- Le market refuse une version dont une dépendance n'a aucune version publiée compatible : publiez d'abord la dépendance.
- Un plugin **sans** déclaration qui utilise un service optionnel doit, lui, tolérer son absence
  (argument de constructeur nullable `?Tmdb $tmdb = null`).

Exemple complet : `imperium-clan-plugins/plugins/imperium-celebrities` + `imperium-clan-plugins/frontend/projects/plugin-celebrities` (Célébrités, requiert TMDB ^1.2).

## Widgets du tableau de bord

L'accueil est un tableau de bord personnalisable (`ui-dashboard` de l'uikit) : chaque membre arrange ses widgets,
l'administrateur définit la disposition par défaut du site. Un plugin (y compris de service) peut fournir des widgets :

1. Déclarez-les dans `plugin.json` : `frontend.widgetsModule: "./widgets"` et `frontend.widgets` (voir manifest.md).
2. Exposez le module dans `federation.config.mjs` : `exposes: { './widgets': './projects/…/widgets.ts' }`, qui exporte
   `export const widgets = { trending: MonWidget };`.
3. Le composant déclare ses faces avec les gabarits de l'uikit (`uiWidgetFront` obligatoire, `uiWidgetBack`,
   `uiWidgetSettings`) et lit ses réglages avec `injectUiWidgetContext<MaConfig>()` (`config()`, `updateConfig()`,
   `size()`). Il ajoute `providers: [provideI18nDomain('{id}')]` : le widget s'affiche hors des routes du plugin.
4. Prévoyez des valeurs par défaut (`config().x ?? défaut`) : un widget ajouté depuis le catalogue n'a pas encore
   de réglages.

Exemple complet : `imperium-clan-plugins/frontend/projects/plugin-tmdb` (widget « Tendances TMDB »).

## Traductions

Le texte source est en **français** et sert de clé (phrases entières, paramètres nommés `{nom}` : jamais de
concaténation). Domaine de traduction du plugin = son identifiant. Voir [ADR 0007](../adr/0007-traductions.md).

- Angular (SDK partagé `icc-sdk`, singleton Native Federation) : `providers: [provideI18nDomain('{id}')]` sur la
  route parente ; dans les gabarits `{{ 'Texte {n}' | t: { n } }}`, `{{ date | iccDate: 'short' }}`,
  `{{ montant | iccCurrency }}`, `{{ n | iccNumber }}` ; dans le code `inject(I18n).scope('{id}')` puis
  `this.t('Texte')` ; libellés en constantes : `i18nKey('Texte')`, traduits à l'affichage.
- Symfony : messages destinés à l'utilisateur via le trait `App\Controller\ApiErrors` (`$this->error('Texte {x}.', 422, ['x' => …])`,
  `$this->trans(…)`) en redéfinissant `translationDomain()` pour renvoyer `{id}` ; exceptions : implémenter
  `App\I18n\TranslatableException` (trait `TranslatableExceptionTrait`). Les journaux restent en français.
- Les libellés du manifeste (nom, description, droits, rôles, menus) sont traduits dans le domaine du plugin.
- Relever les chaînes puis livrer les traductions dans le paquet :

```bash
# Dans imperium-clan-plugins (tous les plugins) ; ailleurs : node <cœur>/tools/i18n/extract.mjs --domain <id> --manifest …
tools/i18n/extract-all.sh
# → plugins/<plugin>/i18n/sources.json ; compléter i18n/en.json ({"translations": {"Salutations": "Greetings"}})
```

Guide détaillé (affiché dans la Documentation technique de l'instance) : `plugins/imperium-i18n/docs/ajouter-des-traductions.md`.
Avec le plugin `imperium.i18n`, les administrateurs complètent les traductions manquantes sur leur instance et
peuvent les partager via le market (modération, puis diffusion à toutes les instances).

## Boucle de développement locale

```bash
# 1. Construire le remote Angular du plugin (dans imperium-clan-plugins, cœur préparé par tools/core.sh)
(cd ../imperium-clan-plugins/frontend && npx ng build plugin-hello)

# 2. Empaqueter et signer avec la clé de développement (affiche la clé publique à approuver)
php tools/dev-market/pack.php ../imperium-clan-plugins/plugins/imperium-hello ../imperium-clan-plugins/frontend/dist/plugin-hello/browser

# 3. Servir le market de développement
php -S 127.0.0.1:8090 tools/dev-market/router.php

# 4. Dans backend/.env.local
#    ICC_MARKETPLACE_URL=http://127.0.0.1:8090
#    ICC_PLUGIN_TRUSTED_KEYS='{"dev-market":"<clé affichée à l'étape 2>"}'

# 5. Worker des plugins, relancé automatiquement (il s'arrête après chaque bascule pour recharger les plugins)
tools/dev-worker.sh
```

Installez ensuite le plugin depuis **Plugins › Market**. Pour publier une nouvelle version, augmentez
`version` dans `plugin.json`, refaites les étapes 1 et 2, puis **Mettre à jour**.

En cas de plugin défaillant qui empêche l'application de démarrer : `ICC_SAFE_MODE=1`, puis désactivez-le
ou désinstallez-le depuis l'interface.
