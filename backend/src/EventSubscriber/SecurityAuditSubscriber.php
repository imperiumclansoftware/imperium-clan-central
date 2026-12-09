<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/** Trace les connexions réussies et échouées (identifiant, IP), sans mot de passe ni jeton. */
final readonly class SecurityAuditSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        #[Autowire(service: 'monolog.logger.security')] private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'onSuccess', LoginFailureEvent::class => 'onFailure'];
    }

    public function onSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if ($user instanceof User) {
            $user->markLoggedIn();
            $this->em->flush();
            $this->logger->info('Connexion réussie.', ['user' => (string) $user->getId(), 'ip' => $event->getRequest()->getClientIp()]);
        }
    }

    public function onFailure(LoginFailureEvent $event): void
    {
        $this->logger->notice('Connexion refusée.', ['ip' => $event->getRequest()->getClientIp()]);
    }
}
