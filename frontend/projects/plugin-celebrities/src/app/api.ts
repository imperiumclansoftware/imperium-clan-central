import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { i18nKey } from 'icc-sdk';
import { Observable } from 'rxjs';

export const DOMAIN = 'imperium.celebrities';
const API = '/api/ext/imperium.celebrities';

export interface Celebrity {
  readonly id: number;
  readonly name: string;
  readonly profilePath: string | null;
  /** Métier principal selon TMDB (Acting, Directing…). */
  readonly department: string;
  readonly knownFor: readonly string[];
  readonly followed: boolean;
}

export interface CelebrityPage {
  readonly page: number;
  readonly totalPages: number;
  readonly results: readonly Celebrity[];
}

export interface Credit {
  readonly id: number;
  readonly mediaType: 'movie' | 'tv';
  readonly title: string;
  readonly roles: readonly string[];
  readonly date: string | null;
  readonly posterPath: string | null;
  readonly vote: number | null;
  readonly votes: number;
}

export interface CelebrityDetail extends Celebrity {
  readonly biography: string;
  readonly birthday: string | null;
  readonly deathday: string | null;
  readonly placeOfBirth: string;
  readonly alsoKnownAs: readonly string[];
  readonly imdbId: string | null;
  readonly photos: readonly string[];
  readonly credits: readonly Credit[];
  readonly creditCount: number;
}

/** Métiers renvoyés par TMDB (anglais) → libellés sources du plugin. */
export const DEPARTMENTS: Readonly<Record<string, string>> = {
  Acting: i18nKey('Interprétation'),
  Directing: i18nKey('Réalisation'),
  Writing: i18nKey('Scénario'),
  Production: i18nKey('Production'),
  Sound: i18nKey('Musique et son'),
  Camera: i18nKey('Image'),
  Editing: i18nKey('Montage'),
  Art: i18nKey('Décors'),
  'Costume & Make-Up': i18nKey('Costumes et maquillage'),
  'Visual Effects': i18nKey('Effets visuels'),
  Lighting: i18nKey('Éclairage'),
  Crew: i18nKey('Équipe technique'),
  Creator: i18nKey('Création'),
};

/** API du plugin (HttpClient de l'hôte : session, XSRF et redirection 401 inclus). */
@Injectable({ providedIn: 'root' })
export class CelebritiesApi {
  private readonly http = inject(HttpClient);

  popular(page = 1): Observable<CelebrityPage> {
    return this.http.get<CelebrityPage>(`${API}/people/popular`, { params: { page } });
  }

  search(query: string, page = 1): Observable<CelebrityPage> {
    return this.http.get<CelebrityPage>(`${API}/people/search`, { params: { q: query, page } });
  }

  person(id: number): Observable<CelebrityDetail> {
    return this.http.get<CelebrityDetail>(`${API}/people/${id}`);
  }

  follows(): Observable<Celebrity[]> {
    return this.http.get<Celebrity[]>(`${API}/follows`);
  }

  follow(id: number): Observable<unknown> {
    return this.http.put(`${API}/follows/${id}`, null);
  }

  unfollow(id: number): Observable<unknown> {
    return this.http.delete(`${API}/follows/${id}`);
  }
}
