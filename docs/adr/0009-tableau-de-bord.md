# 0009 — Accueil en tableau de bord, widgets fournis par les plugins

Date : 2026-11-30 · Statut : accepté

## Contexte

L'accueil listait les plugins. Il doit devenir un tableau de bord configurable, alimenté par le cœur et les plugins,
à commencer par un widget du plugin de service TMDB.

## Décision

- Composant `ui-dashboard` de l'uikit (grille de 12 colonnes, catalogue par catégories, recto / verso / réglages).
- **Dispositions** (format `UiDashboardLayout`) en base (`dashboard_layout`) : une par membre, plus celle **par défaut
  du site** (propriétaire null) définie par un détenteur du droit « Configurer le site » depuis l'accueil. Ordre :
  disposition du membre, sinon défaut du site, sinon disposition d'origine (code). Enregistrement différé (800 ms).
- **Validation double** : le serveur normalise (identifiants, types `[A-Za-z0-9_-]`, tailles, réglages = objet JSON
  ≤ 4 Ko, 50 widgets) ; l'interface applique `sanitizeDashboardLayout()` à toute donnée reçue. Les types inconnus
  (plugin désactivé) sont conservés en base mais non affichés.
- **Widgets de plugins** : déclarés dans le manifeste (`frontend.widgets`, cœur 0.1.2), composants exportés par un
  module exposé distinct (`frontend.widgetsModule`), chargés par Native Federation à l'ouverture de l'accueil.
  Filtrés par droit ; un module introuvable est remplacé par un widget « indisponible ». Un plugin de service peut
  avoir une partie `frontend` limitée aux widgets (`exposedModule` facultatif sans pages).
- Widgets du cœur : « Bienvenue » et « Modules ». Widget TMDB : tendances (jour / semaine, films / séries), recherche
  au verso, images via le proxy de l'instance, mention d'attribution.

## Conséquences

- L'ouverture de l'accueil charge le code des widgets de tous les plugins qui en déclarent (pas seulement ceux
  affichés) : acceptable tant que les widgets restent légers.
- Si un membre enregistre sa disposition pendant qu'un plugin est désactivé, les widgets de ce plugin en disparaissent.
