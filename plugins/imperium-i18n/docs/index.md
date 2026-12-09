# Traductions

Le plugin remplace le fournisseur de traductions minimal du cœur (français seul) par un fournisseur complet
(`Plugin\Imperium\I18n\Catalog\CatalogProvider`, tag `icc.translation_provider`).

## Fonctionnement

- **Clé** : le texte source français. **Domaine** : `core` ou l'identifiant du plugin.
- **Catalogue d'une langue** : traductions saisies sur l'instance (table `plugin_imperium_i18n_translation`),
  puis traductions livrées dans les paquets (`i18n/<langue>.json`). Seules les chaînes présentes dans
  `i18n/sources.json` du domaine sont retenues.
- **Cache** : clé dépendant de la révision des réglages (incrémentée à chaque modification) et de la liste des
  plugins activés : une traduction enregistrée s'applique au chargement suivant de la page.
- **Langue d'une requête** : préférence du compte, puis `Accept-Language`, puis langue par défaut.

## Pour les développeurs de plugins

- Angular : `provideI18nDomain('{id}')` sur la route parente, pipes `t`, `iccDate`, `iccCurrency`, `iccNumber`
  du SDK `icc-sdk` ; dans le code `inject(I18n).scope('{id}')`.
- Symfony : trait `App\Controller\ApiErrors` avec `translationDomain()` renvoyant `{id}`.
- Relever les chaînes : `node tools/i18n/extract.mjs --domain {id} --manifest plugin.json --out i18n …`
  puis livrer `i18n/sources.json` et `i18n/en.json` dans le paquet.

Guide pas à pas : page « Ajouter des traductions à un plugin ». Routes : page « API ».
