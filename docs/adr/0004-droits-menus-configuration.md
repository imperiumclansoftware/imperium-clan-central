# ADR 0004 — Rôles et droits, menus, configuration et SMTP

- Statut : accepté
- Date : 2026-11-25

## Contexte
L'application cliente doit être administrable : nom du site et thèmes, comptes, rôles et droits (dont ceux
apportés par les plugins), position des menus, serveur d'envoi d'e-mails.

## Décisions

### Droits nommés + rôles
- Un **droit** est un code (`core.users.manage`, `imperium.hello.greetings.create`), vérifié par
  `App\Security\PermissionVoter` via `#[IsGranted('code')]`. Le Voter ne traite que les attributs au format d'un
  code (minuscules, au moins un point) : `ROLE_*` et les Voters de ressource restent inchangés.
- Un **rôle** regroupe des droits ; un utilisateur a un ou plusieurs rôles. Rôles système : **Administrateur**
  (tous les droits, y compris futurs ; non modifiable) et **Membre** (rôle par défaut des nouveaux comptes).
  Symfony ne voit que `ROLE_USER` et `ROLE_ADMIN` (porteurs d'un rôle « tous les droits »).
- **Anti-élévation** (`App\Access\AccessPolicy`) : seul un administrateur gère un administrateur ou attribue un rôle
  « tous les droits » ; un gestionnaire n'attribue que des rôles dont il détient tous les droits et ne compose un
  rôle qu'avec ses propres droits ; personne ne modifie ses propres rôles ni ne désactive ou supprime son compte ;
  il reste toujours au moins un administrateur actif.
- Les droits des plugins sont importés à l'installation et à la mise à jour, et retirés (y compris des rôles) à la
  désinstallation (`App\Access\PluginAccessSync`). La désactivation les conserve.
- Les changements de comptes, de rôles et de droits sont tracés dans le canal `security` (sans secret).
- Un compte désactivé ne peut plus se connecter (`UserChecker`, message générique).

### Menus
- Quatre positions : `header` (principal, barre du haut), `left` (secondaire), `right` (alternatif), `footer`.
- Une entrée pointe vers une **page du cœur** (liste blanche `App\Menu\CorePages`, avec les droits requis), une
  **page de plugin** (`/p/{id}/…`) ou un **lien https**. Pas de `javascript:`, `data:` ni `http:` en clair.
- `GET /api/menus` filtre côté serveur : entrée active, droit éventuel, accès à la page, plugin actif.
- Les entrées des plugins suivent le cycle de vie du plugin ; leur position choisie par un administrateur est
  conservée lors des mises à jour.

### Configuration et SMTP
- `SiteSettings` (nom, thème par défaut, thèmes proposés) est public en lecture (`GET /api/site`), nécessaire avant
  connexion. Les thèmes sont une liste blanche (`App\Settings\Themes`, ceux de ic-angular-uikit). Le thème choisi
  par un utilisateur est stocké sur son compte ; s'il n'est plus proposé, le thème par défaut s'applique.
- Le mot de passe SMTP est chiffré en **XChaCha20-Poly1305** (`App\Security\DataCipher`) avec la clé
  `ICC_DATA_KEY` (coffre / variable d'environnement), le contexte `smtp.password` en données associées. Il n'est
  jamais renvoyé (seulement `hasPassword`), et `STARTTLS` est exigé quand il est choisi (pas de repli en clair).
- Initialisation idempotente `bin/console app:setup` (lancée par l'entrypoint Docker) : droits du cœur, rôles
  système, menus par défaut, réglages, droits et menus des plugins déjà installés.

## Conséquences
- Changer `ICC_DATA_KEY` rend le mot de passe SMTP illisible : il faut le ressaisir.
- Les plugins doivent vérifier leurs droits côté serveur ; l'interface ne fait que masquer.
- MFA obligatoire pour les administrateurs (guidelines) et réinitialisation de mot de passe par e-mail
  (`symfonycasts/reset-password-bundle`, désormais possible grâce au SMTP) restent à faire.
