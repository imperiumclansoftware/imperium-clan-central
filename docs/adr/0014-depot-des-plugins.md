# 0014 — Dépôt séparé pour les plugins hors cœur

Date : 2026-12-14 · Statut : accepté

## Contexte

Le dépôt du cœur contenait, en plus de l'hôte, d'icc-sdk et des plugins d'administration (Journaux, Traductions),
neuf plugins publiés indépendamment sur le market : TMDB, Célébrités, Médias, Fichiers, Téléchargements, API Ninjas,
Wikipédia, Immich et l'exemple Hello. Leurs versions, leurs tests et leurs builds alourdissaient le cœur, et chaque
publication passait par une commande manuelle (`pack-plugin.php` puis `market:publish`).

## Décision

- **Dépôt `imperium-clan-plugins`** : ces neuf plugins (backend, remotes Angular, tests, traductions, docs). Journaux et
  Traductions restent dans le cœur : ils sont livrés avec le market Docker et suivent les versions du cœur.
- **Version du cœur figée** dans `core.json` (dépôt + commit). `tools/core.sh` prépare ce cœur (clone superficiel en CI,
  `ICC_CORE_DIR` en développement), copie `icc-sdk` dans le workspace Angular des plugins (sources partagées avec l'hôte,
  jamais modifiées là-bas) et fournit l'autoload PHP aux tests et à PHPStan. Une évolution d'icc-sdk ou des contrats
  `App\Plugin\Sdk` se fait dans le cœur, puis `core.json` est monté vers ce commit.
- **Releases** : un tag `<id>@<version>` (version identique à celle de `plugin.json`) déclenche la CI GitHub Actions
  ou GitLab CI, qui vérifie tout, construit `<id>-<version>.zip` et l'attache à une release (GitLab : registre de
  paquets générique + lien de release).
- **Import dans le market** : un éditeur connecte le dépôt dans « Mon compte › Dépôts GitHub / GitLab » et importe les
  paquets des releases ; ils suivent la chaîne habituelle (analyse des dépendances, modération, signature) — ADR 0005
  du market. Les instances continuent d'installer depuis le market, sans changement.

## Conséquences

- Le cœur ne contient plus que l'hôte, icc-sdk, Journaux et Traductions ; sa CI ne construit plus les autres remotes.
- Un changement d'icc-sdk qui casse un plugin n'est vu par le dépôt des plugins qu'à la montée de `core.json` : le
  contrat d'icc-sdk et des classes `App\Plugin\Sdk` doit rester rétrocompatible au sein d'une version mineure du cœur.
- Les ADR 0008 à 0013 citent encore les anciens chemins (`plugins/imperium-…`) : ils désignent désormais le dépôt des
  plugins.
