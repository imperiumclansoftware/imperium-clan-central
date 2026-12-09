# Journaliser depuis votre plugin

Le plugin **Journaux** enregistre en base tout ce qui passe par Monolog (sauf les canaux `event` et `doctrine`).
Votre plugin n'a rien à installer : injectez le logger PSR-3 et vos messages apparaissent dans
**Administration › Journaux**, filtrables par canal.

## Écrire un message

```php
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Monolog\Attribute\WithMonologChannel;

#[WithMonologChannel('imperium_events')]   // canal dédié : filtrable dans la page Journaux
final class EventPublisher
{
    public function __construct(private readonly LoggerInterface $logger) {}

    public function publish(Event $event): void
    {
        $this->logger->info('Événement publié.', ['event' => (string) $event->getId()]);
    }
}
```

Sans `WithMonologChannel`, le message part dans le canal `app`.

## Choisir le niveau

- `info` : une action réussie qui mérite une trace (publication, import…).
- `notice` : un fait notable mais normal (connexion refusée, quota atteint).
- `warning` : une anomalie récupérée (service tiers lent, valeur ignorée).
- `error` : l'action a échoué ; un administrateur doit pouvoir comprendre pourquoi.
- `debug` : jamais en production (le niveau minimal par défaut est `info`).

## Ce qu'il ne faut pas journaliser

Les clés `password`, `token`, `secret`, `authorization`, `cookie`… du contexte sont masquées par le cœur avant
l'enregistrement. Ne mettez pas pour autant de données personnelles inutiles dans le message : les journaux
sont lisibles par les détenteurs du droit `imperium.logs.view` et conservés selon la durée réglée (30 jours par
défaut).

## Droits et rôles

| Droit | Rôle qui l'accorde |
| --- | --- |
| `imperium.logs.view` — consulter | Lecteur des journaux, Exploitant des journaux |
| `imperium.logs.purge` — purger | Exploitant des journaux |
| `imperium.logs.configure` — régler | Exploitant des journaux |
