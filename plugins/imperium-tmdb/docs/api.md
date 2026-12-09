# API REST

Routes montées sous `/api/ext/imperium.tmdb`, pour tout membre connecté (pas de droit particulier),
120 appels par minute et par membre. Réponses : JSON de TMDB ; erreurs `{ "error": "message traduit" }`.

| Route | Réponse |
| --- | --- |
| `GET /status` | `{ configured, attribution }` (n'interroge pas TMDB) |
| `GET /search/{movie\|tv\|person}?q=&page=&year=` | page de résultats |
| `GET /trending/{all\|movie\|tv\|person}/{day\|week}?page=` | tendances |
| `GET /movies/{popular\|now_playing\|upcoming\|top_rated}?page=` | films (région des réglages) |
| `GET /tv-shows/{popular\|airing_today\|on_the_air\|top_rated}?page=` | séries |
| `GET /people/popular?page=` | personnalités populaires (1.2.0) |
| `GET /movie/{id}` · `GET /tv/{id}` · `GET /person/{id}` | fiches détaillées |
| `GET /tv/{id}/season/{n}` · `GET /tv/{id}/season/{n}/episode/{e}` | saisons, épisodes |
| `GET /genres/{movie\|tv}` · `GET /configuration` | référentiels |
| `GET /images/{taille}/{fichier}.jpg` | image (w45 … w1280, h632, original ; JPEG ou PNG) |

Codes d'erreur : `503` service non configuré, `404` introuvable, `429` quota, `502` TMDB injoignable ou jeton refusé.
