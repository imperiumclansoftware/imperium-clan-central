import { initFederation } from '@angular-architects/native-federation';
import { installDialogMousedownFix } from './app/core/dialog-mousedown-fix';
import { resolveFederation } from './app/core/federation';

installDialogMousedownFix();

// Aucun remote déclaré au démarrage : les plugins actifs sont découverts après connexion
// (GET /api/plugins) puis chargés à la demande, un remote par plugin.
initFederation({}, { hostRemoteEntry: { url: './remoteEntry.json' } })
  .then((federation) => {
    resolveFederation(federation);
    return import('./bootstrap');
  })
  .catch((err: unknown) => console.error(err));
