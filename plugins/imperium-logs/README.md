# Journaux (`imperium.logs`)

Plugin d'administration d'Imperium Clan Central : enregistre les journaux de l'application en base
(gestionnaire Monolog) et les rend consultables dans **Administration › Journaux**.

- Les secrets sont masqués avant enregistrement par le processeur du cœur (mots de passe, jetons, cookies).
- Durée de conservation réglable (30 jours par défaut), purge automatique au plus une fois par heure.
- Droits : `imperium.logs.view`, `imperium.logs.purge`, `imperium.logs.configure`.
