# Traductions (`imperium.i18n`)

Plugin d'administration d'Imperium Clan Central : traduction de l'interface et des messages de l'API.

- **Traductions** : chaînes rangées par domaine (cœur, puis un domaine par plugin activé), avancement par
  langue, filtre par plugin (ou tous), filtre *Manquantes / Traduites / Toutes*, recherche, saisie avec contrôle des paramètres `{nom}`.
- **Langues et formats** : langues proposées (liste libre, le français est la langue source), langue par
  défaut, monnaie (ISO 4217), aperçu des dates et montants dans chaque langue.
- **Traductions sur le market** : envoi des traductions saisies sur l'instance à la modération du market,
  import des paquets validés (une traduction saisie à la main n'est jamais remplacée).

Droits : `imperium.i18n.translate`, `imperium.i18n.configure`, `imperium.i18n.publish`.
Rôles fournis : *Traducteur*, *Responsable des traductions*.

Partage : l'administrateur du serveur renseigne `ICC_MARKETPLACE_TOKEN` (jeton créé sur le market par
`bin/console market:instance:create <nom>`), dans le coffre de secrets en production.
