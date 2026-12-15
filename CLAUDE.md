# Imperium Clan Central

Symfony 8.1 (PHP 8.4) + Angular 22 extensible par plugins installés depuis un market (dépôt séparé).
Avant toute modification, appliquer la skill `symfony-angular-security` (règles DOIT / DEVRAIT).

- Backend : `backend/` — vérifs : `composer audit`, `vendor/bin/phpstan analyse`, `vendor/bin/php-cs-fixer fix --dry-run`, `php bin/phpunit`
- Frontend : `frontend/` (projets `frontend` = hôte, `icc-sdk` = SDK partagé, `plugin-logs`, `plugin-i18n` = remotes) — vérifs : `npx ng lint`, `npx ng test --watch=false`, `npx ng build frontend`
- Plugins du cœur : `plugins/imperium-logs`, `plugins/imperium-i18n`. Les autres plugins officiels (TMDB, Célébrités, Médias, Fichiers,
  Téléchargements, Ninjas, Wikipédia, Immich, exemple Hello) sont dans /home/coder/projects/imperium-clan-plugins (ADR 0014 ;
  core.json y fige le commit du cœur : après une modif d'icc-sdk ou d'`App\Plugin\Sdk`, y monter `ref` et relancer tools/core.sh).
  Les chemins `plugins/imperium-…` / `frontend/projects/plugin-…` ci-dessous désignent ce dépôt. Types feature / service / admin : ADR 0005.
  Publication : `php ../imperium-clan-market/tools/pack-plugin.php <plugin> frontend/dist/<remote>/browser` puis `market:publish`.
- Système de plugins : `backend/src/Plugin/` (manifeste, registre, paquet, market, cycle de vie), `backend/src/Kernel.php`,
  `frontend/src/app/core/plugin.service.ts`. Décisions : `docs/adr/0003-plugins.md` ; contrats : `docs/plugins/`.
- Le contrat d'API du market (`docs/plugins/marketplace-api.md`) est partagé avec le dépôt du market : toute
  modification doit y être répercutée.
- UI : composants `ic-angular-uikit` (thème `imperium-dark`), icônes Font Awesome (SVG, jeu `fa:`) déclarées dans `frontend/src/app/core/icons.ts`, en phase avec `App\Menu\CorePages::ICONS` (ADR 0015).
- Traductions (ADR 0007) : texte source français = clé, domaines `core` / id du plugin. Front : pipes `t`, `iccDate`,
  `iccCurrency` de `icc-sdk` ; back : trait `ApiErrors`, `Translator`. Après toute modification de texte :
  `tools/i18n/extract-all.sh` puis compléter les `i18n/en.json` (CI : `--check`). Plugin `plugins/imperium-i18n`.
- Réglages des plugins (ADR 0008) : `settings` dans plugin.json, `backend/src/Plugin/Settings/` (PluginSettingsReader,
  secrets chiffrés), dialogue `features/admin/plugin-settings-dialog.ts`. Plugin de service TMDB : `plugins/imperium-tmdb`
  (+ `TmdbClient` dans icc-sdk ; tests dans le dépôt des plugins). Service API Ninjas : `plugins/imperium-ninjas`
  (+ widgets `frontend/projects/plugin-ninjas`), offre gratuite : aucune réponse en cache, attribution, quotas réglables.
  PHPStan du cœur ne fait que scanner `../plugins` : analyser un plugin avec une config dont `paths` vise son `backend/src`.
- Accueil = tableau de bord (ADR 0009) : `features/home` (widgets du cœur), `core/dashboard.service.ts`,
  `backend/src/Controller/DashboardController.php` + `Dashboard/LayoutValidator`. Widgets de plugins : `frontend.widgets`
  du manifeste ; exemple `frontend/projects/plugin-tmdb`. Constantes de droits : `core/permissions.ts` (sans import).
- Dépendances entre plugins (ADR 0010, cœur 0.1.3) : `dependencies` dans plugin.json, `Plugin/Lifecycle/PluginDependencies`
  (règles), résolution + installation auto dans `PluginLifecycle::plan()`, ordre/filtrage dans `PluginRegistry::active()`.
  Exemple : `plugins/imperium-celebrities` (+ `frontend/projects/plugin-celebrities`), requiert `imperium.tmdb ^1.2`.
- Tâches de fond + données des plugins (ADR 0011, cœur 0.1.4) : file `plugin_jobs` (worker `tools/dev-jobs-worker.sh`, service
  Docker `jobs`), `App\Plugin\Storage\PluginStorage` (ICC_PLUGIN_DATA_DIR). Exemple : `plugins/imperium-downloader`
  (+ `frontend/projects/plugin-downloader`), yt-dlp/gallery-dl/ffmpeg (image : `--build-arg ICC_MEDIA_TOOLS=1`).
- Dépendances facultatives (ADR 0012, cœur 0.1.8) : `optionalDependencies`, `Plugin/Sdk/ActivePlugins`, `IccPlugins.has()`
  (icc-sdk). Exemple : Célébrités 2.0 (fiches locales, galerie, filmographie) avec les services `plugins/imperium-wikipedia`,
  `plugins/imperium-immich`, `plugins/imperium-ninjas`, `imperium-downloader` (`Api/MediaLibrary`) et `plugins/imperium-media`
  (fiches films / séries, `Api/MediaCatalog`). Ne jamais étendre une classe d'un plugin facultatif.
- Fichiers (ADR 0013, cœur 0.1.9) : contrat `App\Plugin\Sdk\Files\FileProvider` (+ `FileNames`), plugin
  `plugins/imperium-files` (+ `frontend/projects/plugin-files`, `ui-file-manager`, espace partagé). Célébrités 2.2 / Médias 1.2 :
  un dossier lisible par fiche (chemins des images relatifs à ce dossier), rangement de l'ancien format en tâche de fond.
- Worker de dev : `tools/dev-worker.sh` (remet en file les messages orphelins) ; ne pas vider le cache sans le relancer.
- Livraison Docker : `Dockerfile`, `docker/` (instance seule), `deploy/` (compose complet instance + market, guide du
  reverse proxy). Aucun secret : mot de passe PostgreSQL généré par le conteneur de la base (volume partagé, réappliqué
  à chaque démarrage), premier administrateur via `/setup` + code `app:setup:code` des journaux (`App\Setup`) ; market choisi/testé à
  l'installation ou dans Administration → Plugins (`Plugin/Marketplace/MarketplaceConfig|Registration`, entité
  `MarketplaceSettings`), `ICC_MARKETPLACE_URL` facultative (l'impose).
- Décisions d'architecture : `docs/adr/`

## graphify

This project has a knowledge graph at graphify-out/ with god nodes, community structure, and cross-file relationships.

Rules:
- When graphify-out/graph.json exists, run `graphify query "<question>"` before your first grep, search or source-file read for a codebase question, and put this rule in every subagent prompt that explores code. Read raw files only for lines the graph or an earlier read already located. Use `graphify path "<A>" "<B>"` for relationships and `graphify explain "<concept>"` for focused concepts. When the answer is under a Markdown heading, `graphify section "<heading>"` prints that section's text, so the .md need not be opened. These return a scoped subgraph, usually much smaller than GRAPH_REPORT.md or raw grep output.
- If graphify-out/wiki/index.md exists, use it for broad navigation instead of raw source browsing.
- Read graphify-out/GRAPH_REPORT.md only for broad architecture review or when query/path/explain do not surface enough context.
- After modifying code, run `graphify update .` to keep the graph current (AST-only, no API cost).
- A committed graphify-out/graph.json is rewritten whole on every build, so a large diff to it in a pull request is expected. Do not flag it as churn or suggest skipping the graph rebuild or its hooks.
