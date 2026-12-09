import type { NativeFederationResult } from '@angular-architects/native-federation';

let resolve!: (federation: NativeFederationResult) => void;

/** Résultat d'initFederation (main.ts), disponible une fois Native Federation prête. */
export const federationReady = new Promise<NativeFederationResult>((r) => (resolve = r));

export function resolveFederation(federation: NativeFederationResult): void {
  resolve(federation);
}
