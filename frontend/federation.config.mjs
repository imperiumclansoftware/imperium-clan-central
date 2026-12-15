import {
  withNativeFederation,
  fromPackageJson,
  mappingsFromWorkspace,
} from '@angular-architects/native-federation/config';

export default withNativeFederation({
  name: 'icc-host',

  //shareScope: autoShareScope({level: 'minor'}),

  shared: fromPackageJson({
    singleton: true,
    strictVersion: true,
    requiredVersion: 'auto',
    build: 'package',
  }).patch(['@angular/*'], { includeSecondaries: { keepAll: true } }),

  // SDK d'Imperium Clan Central : une seule instance pour l'hôte et tous les plugins.
  sharedMappings: mappingsFromWorkspace({ singleton: true }).only(['icc-sdk']).get(),

  // Font Awesome n'est pas partagé : chaque bundle (hôte, plugin) n'embarque que les icônes qu'il importe.
  skip: ['rxjs/ajax', 'rxjs/fetch', 'rxjs/testing', 'rxjs/webSocket', /^@fortawesome\//],

  // Please read our docs about configuring native federation:
  // https://native-federation.com/docs/v4/angular-adapter/configuration/

  features: {
    denseChunking: true,
    denseExternals: true,
    strictImports: false,
  },
});
