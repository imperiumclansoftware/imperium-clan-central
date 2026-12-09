# API

Routes montées sous `/api/ext/imperium.i18n`. Réponses d'erreur : `{ "error": "message traduit" }`.

## Traduction (`imperium.i18n.translate`)

- `GET /overview?locale=en` : langues cibles, langue retenue, et pour chaque domaine `total`, `translated`,
  `missing`.
- `GET /strings?domain=core&locale=en&filter=missing|translated|all&q=&page=1&size=50` : chaînes avec
  `domain` (filtre facultatif : vide = cœur et tous les plugins), `translation`, `packaged` (traduction du paquet), `origin` (`manual`, `market`, `package` ou `null`),
  `placeholders`.
- `PUT /strings` `{ "domain", "locale", "source", "translation" }` : enregistre (vide = efface la traduction
  de l'instance). `422` si les paramètres `{nom}` diffèrent de la source.

## Langues et formats (`imperium.i18n.configure`)

- `GET /settings`, `PUT /settings` `{ "defaultLocale": "fr", "currency": "EUR", "locales": [{ "code": "en", "label": "English" }] }`.
  Le français est toujours proposé ; la langue par défaut doit être proposée ; monnaie ISO 4217 connue.

## Market (`imperium.i18n.publish`)

- `GET /market` : jeton configuré ou non, paquets validés disponibles pour les domaines de l'instance,
  envois de l'instance (états rafraîchis auprès du market).
- `POST /market/push` `{ "domain", "locale" }` : envoie à la modération les traductions saisies sur l'instance.
- `POST /market/pull` `{ "domain", "locale" }` : importe un paquet validé (n'écrase jamais une saisie manuelle).
