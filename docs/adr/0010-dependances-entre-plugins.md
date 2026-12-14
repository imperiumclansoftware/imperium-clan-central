# 0010 — Dépendances entre plugins

Date : 2026-12-01 · Statut : accepté

## Contexte

Un plugin de fonctionnalité doit pouvoir s'appuyer sur un plugin de service : le plugin « Célébrités » utilise le
service PHP `Tmdb` et l'API REST du plugin TMDB. Sans déclaration, rien n'empêchait d'installer l'un sans l'autre,
de désactiver TMDB sous les pieds de Célébrités (conteneur Symfony cassé : service introuvable) ou de le remplacer
par une version incompatible.

## Décision

- **Manifeste** (cœur 0.1.3) : `dependencies`, objet `{"editeur.nom": "contrainte"}` (contraintes Composer, ex.
  `^1.2`), 10 plugins au plus, pas de dépendance à soi-même. Dépendances obligatoires uniquement (dépendances facultatives : ADR 0012, cœur 0.1.8).
- **Installation** : les plugins requis absents sont **installés automatiquement** depuis le market — pour chacun, la
  version publiée la plus récente qui satisfait la contrainte et le cœur, récursivement (cycles refusés) — dans la
  **même bascule du registre** que le plugin demandé (un seul préchauffage du cache, tout ou rien). Les manifestes
  téléchargés font foi : leurs dépendances sont revérifiées après la vérification de signature.
- Un plugin requis **déjà installé** n'est ni mis à jour ni activé automatiquement : l'opération échoue avec un message
  explicite (« mettez TMDB à jour », « activez-le d'abord »). L'administrateur garde la main sur ce qui change.
- **Mise à jour** : refusée si un plugin activé qui en dépend n'accepte pas la nouvelle version ; les nouvelles
  dépendances absentes sont installées comme ci-dessus.
- **Activation** : chaque dépendance doit être installée, activée et compatible. **Désactivation** : refusée tant
  qu'un plugin activé en dépend. **Désinstallation** : refusée tant qu'un plugin installé en dépend.
- Ces règles sont vérifiées par `PluginDependencies` dans le worker (qui fait foi) et dès la demande (409) par
  l'API d'administration pour activer / désactiver / désinstaller.
- **Registre** : chaque entrée porte ses dépendances ; au démarrage, le Kernel ne charge un plugin que si chacune de
  ses dépendances est chargée dans une version compatible, et charge les dépendances d'abord (ordre des bundles).
  Ainsi un registre incohérent (plugin requis devenu incompatible après une mise à jour du cœur) désactive les seuls
  plugins concernés au lieu de casser l'application. La clé est omise sans dépendance : empreinte inchangée.
- **Market** : `dependencies` exposé sur le catalogue (dernière version) et sur chaque version ; une version n'est
  publiée que si chaque plugin requis a une version disponible sur le market qui satisfait la contrainte.
- **Code** : un plugin utilise les classes de ses dépendances directement (autoload et services du plugin requis,
  chargé avant lui) ; côté Angular, les clients partagés passent par `icc-sdk` (ex. `TmdbClient`).

## Conséquences

- L'interface d'administration affiche « Requiert TMDB ^1.2 » (rouge si non satisfait) et « Requis par … ».
- Retirer du market la seule version compatible d'une dépendance rend le plugin dépendant ininstallable : le retrait
  reste une décision de l'administrateur du market.
- Une dépendance installée automatiquement reste installée si le plugin qui l'a demandée est désinstallé.
