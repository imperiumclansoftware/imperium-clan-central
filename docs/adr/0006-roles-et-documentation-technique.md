# ADR 0006 — Rôles de base, rôles des plugins et documentation technique

- Statut : accepté
- Date : 2026-11-30

## Rôles
- Trois rôles système : **Administrateur** (tous les droits, non modifiable), **Utilisateur** (code historique
  `member`, rôle des nouveaux comptes) et **Référent fonctionnel** (droits au choix des administrateurs).
- Un plugin peut proposer des rôles (`roles` dans `plugin.json` : code, nom, description, droits pris parmi ses
  `permissions`). Code complet `{id}.{code}`, origine = identifiant du plugin. Ils sont importés à l'installation,
  resynchronisés à chaque mise à jour, retirés à la désinstallation (et donc des comptes qui les avaient).
  Ils ne sont pas modifiables dans l'Administration : un autre ensemble de droits = un rôle créé par l'administrateur.
- Tous les rôles s'attribuent aux comptes dans **Administration › Utilisateurs** (règles anti-élévation de l'ADR 0004).

## Documentation technique
- Espace `/docs`, lien « Documentation technique » dans le menu utilisateur, droit `core.docs.view` (accordé aux
  administrateurs par défaut ; hors des droits d'Administration).
- Pour chaque plugin installé : fiche générée (`GET /api/admin/docs/{id}`) — type, version, API (préfixe, routes
  réellement chargées et droits `#[IsGranted]` lus sur les contrôleurs), pages Angular, droits, rôles — et pages de
  l'éditeur : `README.md` puis `docs/*.md` du paquet (Markdown seul, `index.md` en premier).
- Markdown → HTML côté serveur (`league/commonmark`, HTML brut supprimé, liens dangereux refusés), tableaux rendus en
  listes ; l'interface renettoie avec `ui-rich-text` (pas d'`innerHTML`, compatible Trusted Types).
