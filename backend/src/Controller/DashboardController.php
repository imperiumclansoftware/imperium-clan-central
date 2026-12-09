<?php

declare(strict_types=1);

namespace App\Controller;

use App\Access\CorePermissions;
use App\Dashboard\LayoutValidator;
use App\Entity\DashboardLayout;
use App\Entity\User;
use App\Plugin\InvalidPluginException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tableau de bord de l'accueil : disposition de chaque membre et disposition par défaut du site
 * (proposée aux nouveaux comptes et après « Revenir à la disposition par défaut »).
 */
final class DashboardController extends AbstractController
{
    use ApiErrors;

    private const int MAX_BODY_BYTES = 128 * 1024;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/api/me/dashboard', name: 'api_me_dashboard', methods: ['GET'])]
    public function show(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json(['layout' => $this->find($user)?->getLayout(), 'default' => $this->find(null)?->getLayout()]);
    }

    #[Route('/api/me/dashboard', name: 'api_me_dashboard_save', methods: ['PUT'])]
    public function save(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->store($request, $user);
    }

    #[Route('/api/me/dashboard', name: 'api_me_dashboard_reset', methods: ['DELETE'])]
    public function reset(#[CurrentUser] User $user): JsonResponse
    {
        $layout = $this->find($user);
        if (null !== $layout) {
            $this->em->remove($layout);
            $this->em->flush();
        }

        return $this->json(['layout' => null, 'default' => $this->find(null)?->getLayout()]);
    }

    /** Disposition par défaut du site (droit « Configurer le site »). */
    #[Route('/api/admin/dashboard', name: 'admin_dashboard_save', methods: ['PUT'])]
    #[IsGranted(CorePermissions::SETTINGS)]
    public function saveDefault(Request $request): JsonResponse
    {
        return $this->store($request, null);
    }

    #[Route('/api/admin/dashboard', name: 'admin_dashboard_reset', methods: ['DELETE'])]
    #[IsGranted(CorePermissions::SETTINGS)]
    public function resetDefault(): JsonResponse
    {
        $layout = $this->find(null);
        if (null !== $layout) {
            $this->em->remove($layout);
            $this->em->flush();
        }

        return $this->json(['default' => null]);
    }

    private function store(Request $request, ?User $owner): JsonResponse
    {
        if (\strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return $this->error('Disposition trop volumineuse.', Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
        try {
            $layout = LayoutValidator::validate($request->toArray()['layout'] ?? null);
        } catch (InvalidPluginException $e) {
            return $this->error($e, Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (\Throwable) {
            return $this->error('Disposition invalide.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $existing = $this->find($owner);
        null !== $existing ? $existing->change($layout) : $this->em->persist(new DashboardLayout($owner, $layout));
        $this->em->flush();

        return $this->json(['layout' => $layout]);
    }

    private function find(?User $owner): ?DashboardLayout
    {
        return $this->em->getRepository(DashboardLayout::class)->findOneBy(['owner' => $owner]);
    }
}
