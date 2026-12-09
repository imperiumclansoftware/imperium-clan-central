# 0008 — Réglages des plugins et plugin de service TMDB

Date : 2026-11-30 · Statut : accepté

## Contexte

Le plugin de service TMDB a besoin d'un jeton d'API propre à chaque instance. Un plugin de service n'a pas
d'interface (ADR 0005) et d'autres plugins de service suivront (paiement, stockage, messagerie…).

## Décision

- **Réglages génériques** déclarés dans le manifeste (`settings`, cœur 0.1.1) : types texte, secret, URL https,
  entier borné, booléen, choix. Le cœur génère le formulaire (Administration › Plugins › Réglages), valide côté
  serveur, stocke en base (`plugin_setting`) ; les **secrets** sont chiffrés (XChaCha20-Poly1305, ICC_DATA_KEY,
  contexte lié au plugin et au réglage), jamais renvoyés au navigateur (seulement « renseigné »), supprimés à la
  désinstallation. Les plugins les lisent via `PluginSettingsReader`. Journal d'audit : codes modifiés, pas les valeurs.
- **imperium.tmdb** (type service) : service PHP `Tmdb` injectable, API REST `/api/ext/imperium.tmdb` (membres
  connectés, 120 appels/min chacun) et `TmdbClient` dans `icc-sdk`. Réponses = JSON de TMDB dans la langue de
  l'utilisateur, en cache (fiches : réglable, listes : 30 min, référentiels : 24 h ; clé incluant une empreinte du
  jeton), appels sortants limités à 40/s. Images servies par un **proxy** de l'instance (CSP `img-src 'self'`, IP des
  membres non transmises), JPEG/PNG seulement (pas de SVG), tailles en liste blanche, vérification de signature.
- Mention d'attribution TMDB fournie par `GET /status`, à afficher par les plugins qui présentent les données.

## Conséquences

- Les plugins de service restent sans interface propre ; tout plugin peut désormais avoir des réglages.
- Un plugin qui utilise TMDB dépend d'un autre plugin sans mécanisme de dépendances déclarées : il doit tolérer
  son absence. Un champ `requires` dans le manifeste pourra être ajouté plus tard.
- Les données TMDB sont des données externes non fiables : rendues uniquement par interpolation Angular.
