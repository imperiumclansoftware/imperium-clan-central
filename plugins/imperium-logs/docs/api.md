# Référence de l'API

Toutes les routes sont sous `/api/ext/imperium.logs`, réservées aux utilisateurs connectés, avec le cookie de
session et l'en-tête `X-XSRF-TOKEN` pour les requêtes qui modifient.

## Lister les entrées

`GET /entries` — droit `imperium.logs.view`

Paramètres (tous facultatifs) :

- `level` : niveau minimal (`debug`, `info`, `notice`, `warning`, `error`, `critical`, `alert`, `emergency`) ;
- `channel` : canal exact (`security`, `request`, `app`…) ;
- `q` : texte cherché dans le message, l'utilisateur ou le chemin de la requête ;
- `from`, `to` : dates ISO 8601 (`2026-11-30T08:00:00+00:00`) ;
- `page`, `size` : pagination, 100 entrées par page au plus.

Réponse : `{ "items": [ { "id", "createdAt", "level", "channel", "message", "requestMethod", "requestPath", "user", "hasContext" } ], "total", "page" }`.

## Détail d'une entrée

`GET /entries/{id}` — droit `imperium.logs.view` — ajoute `context` (exception, trace, données du message).

## Synthèse

`GET /summary` — droit `imperium.logs.view` — nombre d'entrées par niveau sur 24 heures, canaux présents,
total et date de la plus ancienne entrée.

## Purger

`DELETE /entries` — droit `imperium.logs.purge` — corps `{ "before": "2026-11-01T00:00:00+00:00" }`, ou
`{ "before": null }` pour tout supprimer. Réponse : `{ "deleted": 42 }`. Chaque purge est tracée.

## Réglages

`GET /settings`, `PUT /settings` — droit `imperium.logs.configure`

```json
{ "minLevel": "info", "retentionDays": 30, "excludedChannels": ["deprecation"], "quietChannels": ["request", "messenger"] }
```

Les canaux de `quietChannels` ne sont enregistrés qu'à partir de `warning`. Les réglages s'appliquent dans la minute.
