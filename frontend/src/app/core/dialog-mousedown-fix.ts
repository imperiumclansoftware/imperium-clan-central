/**
 * Correctif ic-angular-uikit 0.3.x (corrigé dans 0.5.0) : le gabarit de `ui-dialog` contient
 * `(mousedown)="pressedOnBackdrop = $event.target === dialog"`. Cette expression vaut `false` pour tout clic À
 * L'INTÉRIEUR du dialogue, et Angular appelle alors `preventDefault()` : aucun champ ne prend le focus à la souris,
 * aucune liste déroulante ne s'ouvre, aucun texte ne se sélectionne (dialogues du cœur ET des plugins).
 *
 * Ici, seul l'appel fait par l'écouteur posé sur le `<dialog class="ui-dialog">` lui-même est ignoré ; les
 * `preventDefault()` des composants internes (barres d'outils, etc.) restent effectifs.
 * À retirer quand l'hôte et les plugins passeront à ic-angular-uikit ≥ 0.5.0.
 */
export function installDialogMousedownFix(target: Window = window): void {
  target.addEventListener(
    'mousedown',
    (event) => {
      const origin = event.target;
      if (!(origin instanceof Element) || origin.closest('dialog.ui-dialog') === null) {
        return;
      }
      const preventDefault = event.preventDefault.bind(event);
      Object.defineProperty(event, 'preventDefault', {
        configurable: true,
        value: (): void => {
          const current = event.currentTarget;
          if (current instanceof HTMLDialogElement && current.classList.contains('ui-dialog')) {
            return;
          }
          preventDefault();
        },
      });
    },
    { capture: true },
  );
}
