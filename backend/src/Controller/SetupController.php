<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\Admin\MarketplaceTestInput;
use App\Dto\SetupInput;
use App\Plugin\Marketplace\MarketplaceClient;
use App\Plugin\Marketplace\MarketplaceConfig;
use App\Plugin\Marketplace\MarketplaceException;
use App\Setup\FirstAdmin;
use App\Setup\SetupException;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Installation : tant qu'aucun compte n'existe, l'interface propose de créer le premier administrateur.
 * Public (aucun compte pour s'authentifier) mais protégé par le code d'installation des journaux du conteneur,
 * une limite d'essais par adresse IP et un verrou ; désactivé dès que le premier compte existe.
 */
final class SetupController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly FirstAdmin $firstAdmin,
        #[Autowire(service: 'limiter.setup')] private readonly RateLimiterFactoryInterface $limiter,
        private readonly Security $security,
        #[Autowire(service: 'monolog.logger.security')] private readonly LoggerInterface $audit,
        private readonly MarketplaceClient $marketplace,
        private readonly MarketplaceConfig $marketplaceConfig,
    ) {
    }

    #[Route('/api/setup', name: 'api_setup_state', methods: ['GET'])]
    public function state(): JsonResponse
    {
        if (!$this->firstAdmin->isPending()) {
            return $this->json(['pending' => false]);
        }

        // Market imposé par le serveur (ICC_MARKETPLACE_URL) : l'installation n'en demande que les clés.
        return $this->json(['pending' => true, 'marketplace' => ['url' => $this->marketplaceConfig->url(), 'locked' => $this->marketplaceConfig->isLocked()]]);
    }

    /**
     * Test de connexion au market pendant l'installation : exige le code d'installation (sinon n'importe qui
     * pourrait faire appeler une adresse par le serveur) et partage la limite d'essais du formulaire.
     */
    #[Route('/api/setup/marketplace-test', name: 'api_setup_marketplace_test', methods: ['POST'])]
    public function testMarketplace(Request $request, #[MapRequestPayload] MarketplaceTestInput $input): JsonResponse
    {
        if (!$this->limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            return $this->error('Trop d’essais : réessayez dans quelques minutes.', Response::HTTP_TOO_MANY_REQUESTS);
        }
        $code = $request->getPayload()->get('code');
        try {
            $this->firstAdmin->checkCode(\is_string($code) ? $code : '');
        } catch (SetupException $e) {
            return $this->error($e, Response::HTTP_CONFLICT);
        }
        try {
            $probe = $this->marketplace->probe($this->marketplaceConfig->isLocked() ? (string) $this->marketplaceConfig->url() : $input->url);
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_BAD_GATEWAY);
        }

        return $this->json(['keys' => (object) $probe['keys']] + $probe);
    }

    #[Route('/api/setup', name: 'api_setup', methods: ['POST'])]
    public function create(Request $request, #[MapRequestPayload] SetupInput $input): JsonResponse
    {
        if (!$this->limiter->create((string) $request->getClientIp())->consume()->isAccepted()) {
            return $this->error('Trop d’essais : réessayez dans quelques minutes.', Response::HTTP_TOO_MANY_REQUESTS);
        }
        try {
            $user = $this->firstAdmin->create($input->code, $input->email, $input->displayName, $input->password, $input->marketplaceUrl, $input->marketplaceKeys);
        } catch (SetupException $e) {
            return $this->error($e, Response::HTTP_CONFLICT);
        } catch (MarketplaceException $e) {
            return $this->error($e, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->audit->info('Premier administrateur créé depuis l’installation.', ['user' => (string) $user->getId()]);
        $this->security->login($user, 'json_login', 'main');

        return $this->json(['pending' => false], Response::HTTP_CREATED);
    }
}
