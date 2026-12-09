# ADR 0005 — Types de plugins et plugin d'administration des journaux

- Statut : accepté
- Date : 2026-11-27

## Contexte
Les plugins n'ont pas tous la même place dans l'application : fonctionnalités pour les membres, services
techniques sans interface, outils d'administration. Premier plugin d'administration : la consultation des journaux,
qui ne sortent aujourd'hui que sur `stderr` (conteneur) et ne sont donc pas consultables depuis l'interface.

## Décisions

### Champ `type` de plugin.json
| Type | Interface | Menus |
| --- | --- | --- |
| `feature` (défaut) | pages `/p/{id}` | entrées ajoutées aux menus du site (colonne de gauche, déplaçables) |
| `service` | aucune (pas de partie `frontend`) | — |
| `admin` | pages `/admin/p/{id}`, dans la mise en page de l'Administration | sous-navigation et accueil de l'Administration ; **chaque page exige un droit** |

- Un plugin `admin` n'ajoute rien aux menus du site ; ses droits ouvrent l'accès à l'entrée « Administration »
  (serveur : `GET /api/menus` ; interface : `adminAreaGuard`), limité à ses pages.
- Le type est mémorisé par plugin installé et exposé par le market (`type` dans le catalogue, facultatif :
  `feature` par défaut pour les anciens markets).
- Les migrations du cœur ignorent les tables `plugin_{éditeur}_{nom}_…` (`doctrine.dbal.schema_filter`) : elles
  appartiennent aux migrations des plugins.

### Plugin `imperium.logs` (dans `plugins/imperium-logs`, frontend `frontend/projects/plugin-logs`)
- Un gestionnaire Monolog (`type: service`, branché par `prependExtension` du bundle tant que le plugin est actif)
  écrit en base, en DBAL, hors unité de travail de l'ORM. Connexion injectée paresseusement (closure) pour éviter
  le cycle Doctrine → logger → gestionnaire → Doctrine. Pas de réentrance ; une erreur d'écriture est ignorée.
- Les processeurs du cœur s'appliquent avant : secrets masqués. Le chemin de la requête est enregistré sans
  chaîne de requête (jetons possibles), avec l'utilisateur connecté.
- Réglages : niveau minimal (info), canaux bavards enregistrés seulement à partir de `warning` (request, messenger,
  http_client, cache, php), canaux exclus (deprecation), durée de conservation (30 jours) avec purge automatique
  au plus une fois par heure (RGPD : les journaux contiennent IP et identifiants).
- Droits : `imperium.logs.view`, `imperium.logs.purge`, `imperium.logs.configure`. Purges et changements de
  réglages tracés dans le canal `security`.

## Conséquences
- Le volume de la table suit l'activité : la conservation par défaut est courte ; un niveau `debug` en production
  est déconseillé.
- Une transaction annulée n'annule pas les journaux déjà écrits (connexion partagée, écriture immédiate) : c'est
  voulu, une erreur doit rester visible.
