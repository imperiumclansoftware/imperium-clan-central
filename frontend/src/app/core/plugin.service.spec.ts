import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { baseRoutes, withExtraRoutes } from '../app.routes';
import { ActivePlugin, PluginService, pluginLink } from './plugin.service';

const HELLO: ActivePlugin = {
  id: 'imperium.hello',
  name: 'Salutations',
  version: '1.0.0',
  remoteEntry: '/api/plugin-assets/imperium.hello/1.0.0/remoteEntry.json',
  exposedModule: './routes',
  type: 'feature',
  menu: [{ label: 'Salutations', path: '', icon: null, permission: null }],
  widgetsModule: null,
  widgets: [],
};

const LOGS: ActivePlugin = {
  id: 'imperium.logs',
  name: 'Journaux',
  version: '1.0.0',
  remoteEntry: '/api/plugin-assets/imperium.logs/1.0.0/remoteEntry.json',
  exposedModule: './routes',
  type: 'admin',
  menu: [{ label: 'Journaux', path: '', icon: 'scroll-text', permission: 'imperium.logs.logs.view' }],
  widgetsModule: null,
  widgets: [],
};

const TMDB: ActivePlugin = {
  id: 'imperium.tmdb',
  name: 'TMDB',
  version: '1.1.0',
  remoteEntry: '/api/plugin-assets/imperium.tmdb/1.1.0/remoteEntry.json',
  exposedModule: null,
  type: 'service',
  menu: [],
  widgetsModule: './widgets',
  widgets: [{ code: 'trending', title: 'Tendances TMDB', defaultSize: { w: 6, h: 4 } }],
};

describe('pluginLink', () => {
  it('ne produit jamais de segment vide (sinon la route joker renvoie à l\'accueil)', () => {
    expect(pluginLink('imperium.hello')).toEqual(['/p', 'imperium.hello']);
    expect(pluginLink('imperium.hello', '')).toEqual(['/p', 'imperium.hello']);
    expect(pluginLink('imperium.hello', 'a/b')).toEqual(['/p', 'imperium.hello', 'a', 'b']);
  });
});

describe('withExtraRoutes', () => {
  it('insère les routes avant la route joker', () => {
    const routes = withExtraRoutes(baseRoutes, [{ path: 'p/x' }]);
    expect(routes.at(-1)?.path).toBe('**');
    expect(routes.at(-2)?.path).toBe('p/x');
  });
});

describe('PluginService', () => {
  beforeEach(() => {
    TestBed.configureTestingModule({ providers: [provideRouter(baseRoutes), provideHttpClient(), provideHttpClientTesting()] });
  });

  it('enregistre une route /p/{id} par plugin actif, puis les retire à la déconnexion', async () => {
    const service = TestBed.inject(PluginService);
    const router = TestBed.inject(Router);

    const loading = service.load();
    TestBed.inject(HttpTestingController).expectOne('/api/plugins').flush([HELLO]);
    await loading;

    expect(service.plugins()).toEqual([HELLO]);
    expect(router.config.some((r) => r.path === 'p/imperium.hello' && typeof r.loadChildren === 'function')).toBe(true);
    expect(router.config.at(-1)?.path).toBe('**');

    service.clear();
    expect(router.config.some((r) => r.path?.startsWith('p/'))).toBe(false);
  });

  it('monte un plugin d\'administration sous /admin et expose ses droits', async () => {
    const service = TestBed.inject(PluginService);
    const router = TestBed.inject(Router);

    const loading = service.load();
    TestBed.inject(HttpTestingController).expectOne('/api/plugins').flush([HELLO, LOGS]);
    await loading;

    expect(router.config.some((r) => r.path === 'p/imperium.logs')).toBe(false);
    const admin = router.config.find((r) => r.path === 'admin');
    expect(admin?.children?.some((r) => r.path === 'p/imperium.logs')).toBe(true);
    expect(service.adminPermissions()).toEqual(['imperium.logs.logs.view']);
  });

  it('ne crée pas de route pour un plugin de service (widgets seulement)', async () => {
    const service = TestBed.inject(PluginService);
    const router = TestBed.inject(Router);

    const loading = service.load();
    TestBed.inject(HttpTestingController).expectOne('/api/plugins').flush([HELLO, TMDB]);
    await loading;

    expect(router.config.some((r) => r.path === 'p/imperium.tmdb')).toBe(false);
    expect(service.plugins().find((p) => p.id === 'imperium.tmdb')?.widgets[0]?.code).toBe('trending');
  });

  it('démarre sans plugin si l\'API échoue', async () => {
    const service = TestBed.inject(PluginService);
    const loading = service.load();
    TestBed.inject(HttpTestingController).expectOne('/api/plugins').flush(null, { status: 500, statusText: 'KO' });
    await loading;
    expect(service.plugins()).toEqual([]);
  });
});
