# ADR 0015 — Icônes Font Awesome

- Statut : accepté (2026-12-15, cœur 0.2.0)

## Contexte

L'hôte, les plugins et le market dessinaient leurs icônes avec Lucide (jeu `lucide:` de l'hôte, partagé avec les
plugins). Il a été demandé de passer à Font Awesome partout et d'utiliser `ui-button-group`, qui n'existe qu'à partir
d'`ic-angular-uikit` 0.6 (publiée pour l'occasion).

## Décision

- `ic-angular-uikit` 0.6 (singleton partagé) et Font Awesome Free **en SVG** (`@fortawesome/free-solid-svg-icons`),
  importé icône par icône avec `fontAwesomeSvg()`. Pas de police : rien à charger hors du bundle, CSP inchangée.
- Jeu `fa:` par défaut de l'hôte (`core/icons.ts`). Les plugins déclarent leurs icônes supplémentaires dans leur
  propre jeu. `@fortawesome/*` n'est pas partagé par Native Federation (`skip`) pour garder le tree-shaking.
- Compatibilité : l'hôte garde un jeu `lucide:` dont chaque ancien nom dessine l'icône Font Awesome équivalente
  (`LUCIDE_TO_FA`). Les noms courts des menus et widgets (`plugin.json`, table `menu_item`) passent aux noms
  Font Awesome : migration `Version20261215090000`, et `CorePages::icon()` / `appIcon()` convertissent un ancien nom.
- Le singleton `ic-angular-uikit` passe de 0.3 à 0.6 : un plugin construit pour 0.3 (`strictVersion`) ne peut pas le
  partager. D'où le cœur **0.2.0** : les plugins qui exigent `^0.1.x` sont désactivés jusqu'à leur mise à jour
  (nouvelles versions exigeant `^0.2.0`).

## Conséquences

- Tous les plugins officiels et le market sont reconstruits avec `ic-angular-uikit` 0.6 et Font Awesome.
- Une icône de menu doit figurer dans `CorePages::ICONS` et dans `APP_ICONS` (l'une sans l'autre : pièce de puzzle).
