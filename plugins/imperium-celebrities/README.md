# Célébrités (`imperium.celebrities`) — 2.1

Plugin de fonctionnalité : fiches locales de personnalités, avec galerie d'images et filmographie.

- **Fiches** : créées depuis TMDB, depuis Wikidata (personnalités absentes de TMDB) ou à la main. Données fusionnées :
  TMDB (nom, biographie, dates, lieu de naissance, genre, autres noms, réseaux sociaux, filmographie, photo),
  Wikidata / Wikipédia (nom de naissance, nationalités, métiers, taille, site officiel, réseaux sociaux, résumé de
  l'article), API Ninjas (fortune estimée ; à défaut taille, métiers, nationalité). Les champs modifiés à la main
  sont verrouillés : les actualisations ne les écrasent plus (« Revenir aux données des sources » les libère).
- **Réseaux sociaux** : Instagram, X, Facebook, TikTok, YouTube, Threads, Bluesky, LinkedIn… repris de TMDB et de
  Wikidata, modifiables.
- **Galerie** : images copiées dans le stockage du plugin (jamais liées à distance), avec source, auteur et licence :
  photos TMDB, Wikimedia Commons, album ou personne Immich, médias téléchargés par le membre (filtrés par les comptes
  de la fiche), ou envoi de fichiers (JPEG, PNG, WebP, 25 Mo au plus). Copie en tâche de fond ; choix du portrait.
- **Fiche en onglets** (2.1) : Biographie, Galerie, Films, Séries TV. Les œuvres sont des cartes qui ouvrent la fiche
  du plugin Médias ; sans fiche, la carte la crée (droit `imperium.media.edit`) ou renvoie vers TMDB.
- **Découvrir** (personnalités populaires et recherche TMDB) et **Suivies** (par membre) sont conservés.

## Dépendances

- Requise : `imperium.tmdb ^1.2` (installée automatiquement).
- Facultatives (cœur ≥ 0.1.8, ADR 0012) — chaque fonction apparaît quand le plugin est actif :
  `imperium.wikipedia ^1.0`, `imperium.ninjas ^1.1`, `imperium.immich ^1.0`, `imperium.downloader ^1.5`,
  `imperium.media ^1.0`.

## Droits

Lecture : tout membre connecté. `imperium.celebrities.edit` (rôle « Éditeur Célébrités ») : créer, modifier,
actualiser, supprimer les fiches et gérer les galeries. Importer depuis Immich demande aussi
`imperium.immich.browse` ; depuis les téléchargements, `imperium.downloader.download` (seuls les médias du membre).

## Publication

```bash
cd frontend && npx ng build plugin-celebrities && cd ..
php ../imperium-clan-market/tools/pack-plugin.php plugins/imperium-celebrities frontend/dist/plugin-celebrities/browser
```
