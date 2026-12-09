import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';

/**
 * Client du plugin de service TMDB (imperium.tmdb) pour l'interface des plugins.
 * Appelle l'API REST de l'instance (/api/ext/imperium.tmdb) : le jeton TMDB reste sur le serveur.
 * Si le plugin n'est pas installé ou activé, les appels échouent (404) : vérifier `status()` d'abord.
 *
 * Mention obligatoire (conditions de TMDB) : afficher `status().attribution` et le logo TMDB là où les données
 * sont présentées.
 */
const API = '/api/ext/imperium.tmdb';

export type TmdbMedia = 'movie' | 'tv' | 'person';
export type TmdbImageSize = 'w45' | 'w92' | 'w154' | 'w185' | 'w300' | 'w342' | 'w500' | 'w780' | 'w1280' | 'h632' | 'original';

export interface TmdbStatus {
  readonly configured: boolean;
  readonly attribution: string;
}

export interface TmdbPage<T> {
  readonly page: number;
  readonly results: readonly T[];
  readonly total_pages: number;
  readonly total_results: number;
}

/** Résultat de liste (films, séries, personnes) : champs principaux, les autres restent accessibles. */
export interface TmdbResult {
  readonly id: number;
  readonly media_type?: TmdbMedia;
  readonly title?: string;
  readonly name?: string;
  readonly original_title?: string;
  readonly overview?: string;
  readonly poster_path?: string | null;
  readonly backdrop_path?: string | null;
  readonly profile_path?: string | null;
  readonly release_date?: string;
  readonly first_air_date?: string;
  readonly vote_average?: number;
  readonly genre_ids?: readonly number[];
  readonly [key: string]: unknown;
}

export interface TmdbGenre {
  readonly id: number;
  readonly name: string;
}

/** Fiche détaillée (film, série ou personne) : JSON de TMDB, avec credits, videos, recommendations… */
export interface TmdbDetail extends TmdbResult {
  readonly genres?: readonly TmdbGenre[];
  readonly runtime?: number;
  readonly tagline?: string;
}

@Injectable({ providedIn: 'root' })
export class TmdbClient {
  private readonly http = inject(HttpClient);

  status(): Observable<TmdbStatus> {
    return this.http.get<TmdbStatus>(`${API}/status`);
  }

  search(media: TmdbMedia, query: string, page = 1, year?: number): Observable<TmdbPage<TmdbResult>> {
    let params = new HttpParams().set('q', query).set('page', page);
    if (year) params = params.set('year', year);
    return this.http.get<TmdbPage<TmdbResult>>(`${API}/search/${media}`, { params });
  }

  trending(media: TmdbMedia | 'all' = 'all', window: 'day' | 'week' = 'week', page = 1): Observable<TmdbPage<TmdbResult>> {
    return this.http.get<TmdbPage<TmdbResult>>(`${API}/trending/${media}/${window}`, { params: { page } });
  }

  /** Personnalités populaires du moment (TMDB ≥ 1.2.0), avec leurs titres connus (`known_for`). */
  popularPeople(page = 1): Observable<TmdbPage<TmdbResult>> {
    return this.http.get<TmdbPage<TmdbResult>>(`${API}/people/popular`, { params: { page } });
  }

  movies(list: 'popular' | 'now_playing' | 'upcoming' | 'top_rated' = 'popular', page = 1): Observable<TmdbPage<TmdbResult>> {
    return this.http.get<TmdbPage<TmdbResult>>(`${API}/movies/${list}`, { params: { page } });
  }

  tvShows(list: 'popular' | 'airing_today' | 'on_the_air' | 'top_rated' = 'popular', page = 1): Observable<TmdbPage<TmdbResult>> {
    return this.http.get<TmdbPage<TmdbResult>>(`${API}/tv-shows/${list}`, { params: { page } });
  }

  movie(id: number): Observable<TmdbDetail> {
    return this.http.get<TmdbDetail>(`${API}/movie/${id}`);
  }

  tv(id: number): Observable<TmdbDetail> {
    return this.http.get<TmdbDetail>(`${API}/tv/${id}`);
  }

  season(tvId: number, season: number): Observable<TmdbDetail> {
    return this.http.get<TmdbDetail>(`${API}/tv/${tvId}/season/${season}`);
  }

  episode(tvId: number, season: number, episode: number): Observable<TmdbDetail> {
    return this.http.get<TmdbDetail>(`${API}/tv/${tvId}/season/${season}/episode/${episode}`);
  }

  person(id: number): Observable<TmdbDetail> {
    return this.http.get<TmdbDetail>(`${API}/person/${id}`);
  }

  genres(media: 'movie' | 'tv'): Observable<{ readonly genres: readonly TmdbGenre[] }> {
    return this.http.get<{ genres: TmdbGenre[] }>(`${API}/genres/${media}`);
  }

  /**
   * URL d'une image (poster_path, backdrop_path, profile_path) servie par l'instance, à placer dans [src].
   * Relative à <base href> : fonctionne aussi quand l'application est servie sous un sous-chemin.
   */
  imageUrl(path: string | null | undefined, size: TmdbImageSize = 'w342'): string | null {
    if (!path || !/^\/[A-Za-z0-9]{6,64}\.(jpg|png)$/.test(path)) {
      return null;
    }
    return new URL(`api/ext/imperium.tmdb/images/${size}${path}`, document.baseURI).pathname;
  }
}
