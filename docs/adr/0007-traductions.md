# 0007 — Traductions, formats et partage via le market

Date : 2026-11-30 · Statut : accepté

## Contexte

L'interface et les messages de l'API étaient en français seulement. Il faut traduire l'ensemble des chaînes
(cœur et plugins), formater dates et monnaies selon la langue, offrir aux administrateurs un outil de
traduction (avec filtre des chaînes manquantes) rangé par plugin, et partager les traductions entre instances.

## Décision

- **Clé = texte source français.** Pas d'identifiants abstraits : le code reste lisible, une chaîne non
  traduite s'affiche telle quelle. Paramètres nommés `{nom}` ; phrases entières, jamais de concaténation.
- **Domaines** : `core` pour le cœur, l'identifiant du plugin sinon (y compris les libellés de son manifeste).
- **SDK partagé** `icc-sdk` (singleton Native Federation) : service `I18n` (`t`, `scope`, `date`,
  `currencyAmount`, `number` via `Intl`), pipes `t`, `iccDate`, `iccCurrency`, `iccNumber`, jeton
  `I18N_DOMAIN` fourni par les routes d'un plugin. Changement de langue = rechargement de la page.
- **Backend** : `App\I18n\Translator` (langue de la requête : préférence du compte, puis `Accept-Language`,
  puis langue par défaut), trait `ApiErrors` (`translationDomain()`), `TranslatableException` pour les
  exceptions affichées. Les journaux restent en français.
- **Fournisseur interchangeable** : le cœur ne fournit que `NullTranslationProvider` (français, euro). Le
  plugin d'administration `imperium.i18n` fournit `CatalogProvider` (tag `icc.translation_provider`) :
  langues proposées (liste libre), langue par défaut, monnaie ; catalogue = traductions de l'instance (base)
  > traductions livrées dans les paquets (`i18n/<langue>.json`), en cache sous une clé qui change avec la
  révision des réglages et la liste des plugins activés.
- **Extraction** : `tools/i18n/extract.mjs` relève les chaînes (motifs `| t`, `t()`, `i18nKey()`,
  `->error()`, `->trans()`, `Translator::mark()`, exceptions traduisibles, tableaux `@i18n`, manifeste) vers
  `i18n/sources.json`, élague les traductions obsolètes et compte les manquantes. Le paquet d'un plugin peut
  contenir `i18n/sources.json` et `i18n/<langue>.json` (données JSON uniquement).
- **Partage via le market, modéré** : une instance munie d'un jeton (`ICC_MARKETPLACE_TOKEN`, empreinte
  HMAC côté market) envoie ses traductions saisies à la main ; rien n'est diffusé avant acceptation
  (`market:translations:review`). Les paquets acceptés sont publics ; leur import ne remplace jamais une
  traduction saisie localement. Toute traduction doit reprendre les paramètres de sa source (vérifié à la
  saisie, à l'envoi, à la réception et à l'import).

## Conséquences

- Modifier un texte source crée une nouvelle clé : la traduction précédente devient obsolète (élaguée par
  l'extraction) et la chaîne réapparaît dans « Manquantes ».
- Les textes saisis par les utilisateurs (noms de rôles personnalisés, entrées de menu, contenus) ne sont pas
  traduits ; seuls les rôles système et les libellés fournis par le code le sont.
- Sans le plugin `imperium.i18n`, l'application reste en français et l'euro est la monnaie.
- Les traductions venant du market sont des données non fiables : rendues uniquement par interpolation
  Angular (jamais `innerHTML`), bornées en taille et validées.
