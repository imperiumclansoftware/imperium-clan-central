# Célébrités (`imperium.celebrities`)

Plugin de fonctionnalité : personnalités du cinéma et de la télévision.

- **Populaires** : les personnalités les plus consultées sur TMDB en ce moment (chargement par pages).
- **Recherche** par nom.
- **Fiche** : photo, métier, naissance / décès et âge, autres noms, biographie (dans la langue du membre quand TMDB
  l'a), photos, filmographie (films et séries, rôles et postes fusionnés, filtre Films / Séries), liens TMDB et IMDb.
- **Suivies** : chaque membre suit les célébrités de son choix (500 au plus) ; la liste s'affiche sans appel à TMDB.

## Dépendance

`"dependencies": { "imperium.tmdb": "^1.2" }` : le plugin de service TMDB (≥ 1.2.0, personnalités populaires) est
installé automatiquement s'il manque. Son jeton d'accès doit être saisi dans Administration › Plugins › TMDB ›
Réglages ; sans lui, la page l'indique. Le backend injecte `Plugin\Imperium\Tmdb\Service\Tmdb` (cache, quotas et
langue gérés par TMDB) ; l'interface affiche les images par le proxy de l'instance (`TmdbClient.imageUrl`).

## Publication

```bash
cd frontend && npx ng build plugin-celebrities && cd ..
php ../imperium-clan-market/tools/pack-plugin.php plugins/imperium-celebrities frontend/dist/plugin-celebrities/browser
```
