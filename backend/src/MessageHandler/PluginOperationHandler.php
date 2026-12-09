<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Entity\PluginOperationStatus;
use App\Message\PluginOperationMessage;
use App\Plugin\InvalidPluginException;
use App\Plugin\Lifecycle\PluginLifecycle;
use App\Plugin\Marketplace\MarketplaceException;
use App\Repository\PluginOperationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

#[AsMessageHandler]
final readonly class PluginOperationHandler
{
    public function __construct(
        private PluginOperationRepository $operations,
        private PluginLifecycle $lifecycle,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(PluginOperationMessage $message): void
    {
        $operation = Uuid::isValid($message->operationId) ? $this->operations->find(Uuid::fromString($message->operationId)) : null;
        // Idempotent : un message rejoué ne relance pas une opération déjà prise en charge.
        if (null === $operation || PluginOperationStatus::Pending !== $operation->getStatus()) {
            return;
        }

        $operation->start();
        $this->em->flush();

        try {
            $operation->succeed($this->lifecycle->run($operation));
        } catch (InvalidPluginException|MarketplaceException $e) {
            $operation->fail($e->sourceMessage(), $e->messageParameters());
        } catch (\Throwable $e) {
            $this->logger->error('Plugin : opération {id} en échec.', ['id' => (string) $operation->getId(), 'exception' => $e]);
            $operation->fail('Erreur interne : consultez les journaux du serveur.');
        }

        $this->em->flush();
    }
}
