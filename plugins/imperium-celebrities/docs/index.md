# API du plugin Célébrités

Routes sous `/api/ext/imperium.celebrities`, réservées aux membres connectés, 120 appels par minute et par membre.
Données issues du plugin TMDB (requis, `^1.2`), réduites et revalidées par `Service\CelebrityCatalog`.

| Route | Réponse |
| --- | --- |
| `GET /people/popular?page=` | `{page, totalPages, results: [{id, name, profilePath, department, knownFor, followed}]}` |
| `GET /people/search?q=&page=` | idem (2 caractères au moins) |
| `GET /people/{id}` | fiche : carte + `biography`, `birthday`, `deathday`, `placeOfBirth`, `alsoKnownAs`, `imdbId`, `photos`, `credits` (120 au plus : `{id, mediaType, title, roles, date, posterPath, vote, votes}`), `creditCount`, `followed` |
| `GET /follows` | célébrités suivies par le membre connecté |
| `PUT /follows/{id}` | suivre (vérifié sur TMDB ; 201, ou 200 si déjà suivie) |
| `DELETE /follows/{id}` | ne plus suivre (204) |

Erreurs TMDB (message traduit du plugin TMDB) : 503 non configuré, 404 introuvable, 429 quota, 502 indisponible.

Données : table `plugin_imperium_celebrities_follow` (membre, identifiant TMDB, nom, photo, métier), supprimées avec
le compte du membre ; conservées à la désinstallation du plugin (ADR 0003).
