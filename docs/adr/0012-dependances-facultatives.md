# 0012 — Dépendances facultatives entre plugins

Date : 2026-12-14 · Statut : accepté

## Contexte

Célébrités 2.0 réunit des données et des images de plusieurs plugins : TMDB (indispensable), mais aussi Wikipédia,
API Ninjas, Immich, Téléchargements et Médias. Les rendre obligatoires (ADR 0010) forcerait chaque instance à
installer et configurer cinq plugins dont elle n'a pas forcément l'usage (un serveur Immich, une clé API Ninjas…),
alors que chacun n'ajoute qu'une source ou un lien.

## Décision

- **Manifeste** (cœur 0.1.8) : `optionalDependencies`, même format que `dependencies` (10 au plus, contraintes
  Composer), sans recouvrement avec `dependencies`. Le plugin fonctionne sans eux et utilise ceux qui sont activés.
- **Jamais installés automatiquement.** L'administration des plugins les affiche (« Fonctionne avec … ») avec leur
  état ; l'administrateur les installe s'il le souhaite.
- **Compatibilité** : un plugin facultatif absent ou désactivé est ignoré ; **activé**, il doit satisfaire la
  contrainte. Installer / activer / mettre à jour un plugin est refusé si cela rend un plugin facultatif activé
  incompatible, et inversement (`PluginDependencies::assertSatisfied`, `assertOptionalDependentsAccept`).
  Désactiver ou désinstaller un plugin facultatif reste toujours possible.
- **Registre** : les dépendances facultatives présentes sont chargées **avant** le plugin (ordre des bundles) ; une
  version incompatible évince le plugin qui la déclare, comme une dépendance requise.
- **Côté PHP** : autowiring nullable (`?Immich $immich = null`), et `App\Plugin\Sdk\ActivePlugins` (paramètre
  `app.plugins.active`) pour savoir ce qui est chargé. Un plugin ne doit **jamais** étendre, implémenter ni typer une
  propriété promue non nullable avec une classe d'un plugin facultatif ; un `catch` ou un `instanceof` d'une classe
  absente est sans danger. Les droits des autres plugins se vérifient avec `isGranted('imperium.immich.browse')`.
- **Côté Angular** : `IccPlugins.has(id)` (icc-sdk, alimenté par `GET /api/plugins/loaded`) ou les routes `status`
  du plugin ; jamais d'import de code d'un autre remote : seulement ses API HTTP.
- **Market** : `optionalDependencies` est validé à la publication mais pas exposé dans l'API v1 (l'instance n'en a
  besoin qu'à l'installation, depuis le manifeste signé du paquet). Les plugins facultatifs n'ont pas à être publiés
  sur le même market.

## Plugins ajoutés avec cette décision

- **Wikipedia** (`imperium.wikipedia`, service) : Wikipédia, Wikidata, Wikimedia Commons ; sans clé, cache, débit
  sortant limité, contact facultatif dans le User-Agent (politique de Wikimedia), hôtes Wikimedia seuls acceptés.
- **Immich** (`imperium.immich`, service) : albums, personnes et photos d'un serveur Immich ; clé d'API en réglage
  secret, jamais envoyée au navigateur ; vignettes relayées par l'instance (CSP `img-src 'self'`) ; droit `browse`.
- **Médias** (`imperium.media`, fonctionnalité, requiert TMDB) : fiches locales de films et séries importées de TMDB,
  modifiables avec verrouillage des champs édités (même principe que les fiches de célébrités).
- Les images retenues par Célébrités sont **copiées** localement avec source, auteur et licence (tâche de fond
  `plugin_jobs`, ADR 0011), pour ne dépendre ni de la disponibilité de la source ni d'une CSP élargie.

## Conséquences

- Une instance n'installe que ce qu'elle utilise ; chaque fonction apparaît quand son plugin est activé.
- Le cache Symfony est reconstruit à chaque bascule du registre : activer un plugin facultatif branche ses services
  dans les plugins qui le déclarent sans autre action.
- Plus de chemins à tester : chaque plugin doit fonctionner avec et sans chacune de ses dépendances facultatives.
