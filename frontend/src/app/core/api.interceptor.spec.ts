import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { apiInterceptor } from './api.interceptor';

describe('apiInterceptor', () => {
  let http: HttpClient;
  let backend: HttpTestingController;
  let router: Router;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideRouter([]), provideHttpClient(withInterceptors([apiInterceptor])), provideHttpClientTesting()],
    });
    http = TestBed.inject(HttpClient);
    backend = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
  });

  afterEach(() => backend.verify());

  it('envoie les credentials uniquement vers l’API', () => {
    http.get('/api/plugins').subscribe();
    http.get('https://cdn.example.com/data.json').subscribe();

    expect(backend.expectOne('/api/plugins').request.withCredentials).toBe(true);
    expect(backend.expectOne('https://cdn.example.com/data.json').request.withCredentials).toBe(false);
  });

  it('redirige vers /login sur 401', () => {
    const navigate = vi.spyOn(router, 'navigate').mockResolvedValue(true);
    http.get('/api/plugins').subscribe({ error: () => undefined });

    backend.expectOne('/api/plugins').flush(null, { status: 401, statusText: 'Unauthorized' });

    expect(navigate).toHaveBeenCalledWith(['/login']);
  });
});

describe('apiInterceptor sous un sous-chemin', () => {
  it('préfixe les appels API par le <base href>', async () => {
    const { DOCUMENT } = await import('@angular/core');
    const doc = { baseURI: 'https://dev.example.org/proxy/4300/' } as Document;
    TestBed.configureTestingModule({
      providers: [
        provideRouter([]),
        provideHttpClient(withInterceptors([apiInterceptor])),
        provideHttpClientTesting(),
        { provide: DOCUMENT, useValue: doc },
      ],
    });
    TestBed.inject(HttpClient).get('/api/plugins').subscribe();
    const backend = TestBed.inject(HttpTestingController);
    expect(backend.expectOne('/proxy/4300/api/plugins').request.withCredentials).toBe(true);
    backend.verify();
  });
});
