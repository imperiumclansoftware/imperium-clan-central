# Ajouter des traductions à un plugin

Ce guide explique comment rendre un plugin traduisible et livrer ses traductions dans son paquet, pour
qu'elles soient disponibles dès l'installation. Les administrateurs pourront ensuite les compléter ou les
corriger dans **Administration › Traductions**, en filtrant sur le plugin.

## Principes

- Le **texte source est en français** et sert de clé : écrivez le texte, pas un identifiant.
- Chaque plugin a son **domaine** de traduction : son identifiant (ex. `imperium.hello`).
- **Phrases entières** avec des **paramètres nommés** `{nom}` : jamais de concaténation, l'ordre des mots
  change d'une langue à l'autre. Une traduction doit reprendre exactement les mêmes paramètres.
- Une chaîne non traduite s'affiche en français : rien ne casse si une traduction manque.

## 1. Rendre l'interface Angular traduisible

Déclarez le domaine sur la route parente du plugin (`src/app/routes.ts`) :

```ts
import { provideI18nDomain } from 'icc-sdk';

export const routes: Routes = [
  {
    path: '',
    providers: [provideI18nDomain('imperium.hello')],
    children: [{ path: '', loadComponent: () => import('./greetings').then((m) => m.Greetings) }],
  },
];
```

Dans les gabarits, importez les pipes du SDK (`TranslatePipe`, `IccDatePipe`, `IccCurrencyPipe`, `IccNumberPipe`) :

```html
<h1>{{ 'Salutations' | t }}</h1>
<p>{{ 'Bonjour {name}, vous avez {count} message(s).' | t: { name: user.name, count: total } }}</p>
<ui-text-field [label]="'Votre message' | t" />
<small>{{ greeting.createdAt | iccDate: 'short' }} · {{ price | iccCurrency }}</small>
```

Dans le code TypeScript :

```ts
private readonly t = inject(I18n).scope('imperium.hello');
// …
this.notice.set(this.t('{count} message(s) supprimé(s).', { count }));
```

Libellés définis dans des constantes : marquez-les avec `i18nKey()`, puis traduisez-les à l'affichage :

```ts
const STATUS = { open: i18nKey('Ouvert'), closed: i18nKey('Fermé') };
// gabarit : {{ statusLabel(s) | t }}
```

## 2. Rendre les messages de l'API traduisibles

Dans les contrôleurs Symfony, utilisez le trait `App\Controller\ApiErrors` et déclarez le domaine du plugin :

```php
final class GreetingController extends AbstractController
{
    use ApiErrors;

    protected function translationDomain(): string
    {
        return 'imperium.hello';
    }

    public function create(): JsonResponse
    {
        // …
        return $this->error('Le message dépasse {max} caractères.', 422, ['max' => 140]);
    }
}
```

Les exceptions affichées à l'utilisateur implémentent `App\I18n\TranslatableException`
(trait `TranslatableExceptionTrait`). Les journaux restent en français.

Le nom, la description, les droits, les rôles et les entrées de menu de `plugin.json` sont traduits
automatiquement dans le domaine du plugin : il suffit de les traduire comme les autres chaînes.

## 3. Relever les chaînes

Depuis le dépôt d'Imperium Clan Central :

```bash
node tools/i18n/extract.mjs --domain imperium.hello \
     --manifest examples/plugins/imperium-hello/plugin.json \
     --out examples/plugins/imperium-hello/i18n \
     examples/plugins/imperium-hello/backend/src frontend/projects/plugin-hello/src
```

L'outil écrit `i18n/sources.json` (liste des chaînes traduisibles), retire des fichiers de langue les
traductions devenues obsolètes et affiche le nombre de chaînes manquantes par langue. Relancez-le après
chaque modification de texte (la CI vérifie que `sources.json` est à jour).

## 4. Livrer les traductions

Créez un fichier par langue dans le dossier `i18n/` du plugin, nommé par son code (`en.json`, `de.json`,
`pt-BR.json`…) :

```json
{
    "schema": 1,
    "domain": "imperium.hello",
    "locale": "en",
    "translations": {
        "Salutations": "Greetings",
        "Bonjour {name}, vous avez {count} message(s).": "Hello {name}, you have {count} message(s)."
    }
}
```

Règles :

- seules les chaînes présentes dans `sources.json` sont prises en compte ;
- 2000 caractères au plus par chaîne ; paramètres `{nom}` identiques à la source ;
- le français n'a pas de fichier : c'est la langue source.

## 5. Empaqueter et publier

`tools/pack-plugin.php` inclut automatiquement `i18n/sources.json` et `i18n/<langue>.json` dans le paquet
(aucun autre fichier n'est accepté dans `i18n/`). Augmentez `version` dans `plugin.json`, puis publiez comme
d'habitude. À l'installation ou à la mise à jour, les traductions sont disponibles immédiatement pour les
langues proposées par l'instance.

## Et ensuite ?

- Une langue livrée n'apparaît aux utilisateurs que si l'instance la propose
  (**Administration › Langues et formats**).
- Les administrateurs complètent les chaînes manquantes dans **Administration › Traductions** (filtre
  **Plugin** + **Manquantes**). Leurs saisies priment sur celles du paquet.
- Ils peuvent partager leurs traductions via le market (**Traductions sur le market**) : après modération,
  elles sont proposées à toutes les instances. Pensez à reprendre les traductions acceptées dans les
  fichiers `i18n/<langue>.json` de la version suivante de votre plugin.
