# Médias (`imperium.media`) — 1.1

Plugin de fonctionnalité : fiches locales de **films** et de **séries TV**.

- Import depuis TMDB : titre et titre original, accroche, synopsis, dates, durée, saisons / épisodes, statut,
  genres, pays, sociétés, note, identifiant IMDb ; affiche et image de fond copiées dans le stockage du plugin.
- Fiche en onglets (1.1) : **Médias** (affiches, images de fond et logos de TMDB copiés localement en tâche de fond,
  visionneuse, liste des vidéos YouTube / Vimeo), **Distribution** complète (rôles, épisodes) et **Équipe technique**
  complète, regroupée par département.
- Fiches modifiables : les champs changés sont verrouillés contre les actualisations ; « Revenir aux données de
  TMDB » les libère. Saisie manuelle pour une œuvre absente de TMDB.
- Recherche dans les titres, onglets Films / Séries.
- Liens avec **Célébrités** (dépendance facultative de ce plugin) : la distribution renvoie aux fiches de célébrités,
  et les cartes Films / Séries TV des célébrités ouvrent les fiches Médias (et les créent au besoin).

## Dépendance

`imperium.tmdb ^1.3` (installée automatiquement ; clé TMDB nécessaire pour importer).

## Droits

`imperium.media.view` (rôle « Lecteur Médias ») : consulter ; `imperium.media.edit` (rôle « Éditeur Médias ») :
créer, modifier, actualiser, supprimer.

## Publication

```bash
cd frontend && npx ng build plugin-media && cd ..
php ../imperium-clan-market/tools/pack-plugin.php plugins/imperium-media frontend/dist/plugin-media/browser
```
