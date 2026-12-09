import { installDialogMousedownFix } from './dialog-mousedown-fix';

describe('installDialogMousedownFix', () => {
  let dialog: HTMLDialogElement;
  let input: HTMLInputElement;
  let toolbar: HTMLButtonElement;

  beforeAll(() => installDialogMousedownFix());

  beforeEach(() => {
    dialog = document.createElement('dialog');
    dialog.className = 'ui-dialog';
    input = document.createElement('input');
    toolbar = document.createElement('button');
    dialog.append(input, toolbar);
    document.body.append(dialog);
    // Comportement fautif d'ui-dialog 0.3 : l'écouteur du dialogue annule tout mousedown intérieur.
    dialog.addEventListener('mousedown', (e) => e.preventDefault());
  });

  afterEach(() => dialog.remove());

  it('ne laisse pas le dialogue annuler un clic dans un champ', () => {
    const event = new MouseEvent('mousedown', { bubbles: true, cancelable: true });
    input.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(false);
  });

  it('garde les preventDefault des composants internes', () => {
    toolbar.addEventListener('mousedown', (e) => e.preventDefault());
    const event = new MouseEvent('mousedown', { bubbles: true, cancelable: true });
    toolbar.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(true);
  });

  it('ne touche pas aux clics hors des dialogues', () => {
    const outside = document.createElement('div');
    outside.addEventListener('mousedown', (e) => e.preventDefault());
    document.body.append(outside);
    const event = new MouseEvent('mousedown', { bubbles: true, cancelable: true });
    outside.dispatchEvent(event);
    expect(event.defaultPrevented).toBe(true);
    outside.remove();
  });
});
