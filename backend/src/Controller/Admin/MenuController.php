<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Access\CorePermissions;
use App\Controller\ApiErrors;
use App\Dto\Admin\MenuItemInput;
use App\Dto\Admin\MenuOrderInput;
use App\Entity\MenuItem;
use App\Entity\MenuItemKind;
use App\Entity\MenuPosition;
use App\I18n\Translator;
use App\Menu\CorePages;
use App\Repository\InstalledPluginRepository;
use App\Repository\MenuItemRepository;
use App\Repository\PermissionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Configuration des menus : haut (principal), gauche (secondaire), droite (alternatif), pied de page. */
#[Route('/api/admin/menus')]
#[IsGranted(CorePermissions::MENUS)]
final class MenuController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly MenuItemRepository $menus,
        private readonly InstalledPluginRepository $plugins,
        private readonly PermissionRepository $permissions,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'admin_menu_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $pluginPages = [];
        foreach ($this->plugins->findAllOrdered() as $plugin) {
            $pages = $plugin->getFrontend()['menu'] ?? [];
            foreach ($pages as $page) {
                $pluginPages[] = [
                    'target' => $plugin->getPluginId().('' !== $page['path'] ? '/'.$page['path'] : ''),
                    'label' => $this->trans($plugin->getName(), [], $plugin->getPluginId()).' › '.$this->trans($page['label'], [], $plugin->getPluginId()),
                ];
            }
        }

        return $this->json([
            'items' => array_map($this->output(...), $this->menus->findAllOrdered()),
            'options' => [
                'pages' => array_map(fn (string $path, array $page): array => ['target' => $path, 'label' => $this->trans($page['label'])], array_keys(CorePages::ALL), CorePages::ALL),
                'pluginPages' => $pluginPages,
                'icons' => CorePages::ICONS,
                'permissions' => array_map(fn ($p): array => ['code' => $p->getCode(), 'label' => $this->trans($p->getLabel(), [], $p->getSource())], $this->permissions->findAllOrdered()),
            ],
        ]);
    }

    #[Route('', name: 'admin_menu_create', methods: ['POST'])]
    public function create(#[MapRequestPayload] MenuItemInput $input): JsonResponse
    {
        \assert(null !== $input->position && null !== $input->kind);
        $error = $this->validateTarget($input);
        if (null !== $error) {
            return $this->error($error, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $item = new MenuItem($input->position, trim($input->label), $input->kind, $input->target, $input->icon, $input->permission ?: null);
        $item->place($input->position, $this->menus->nextOrder($input->position));
        $item->update($input->position, trim($input->label), $input->kind, $input->target, $input->icon, $input->permission ?: null, $input->enabled);
        $this->em->persist($item);
        $this->em->flush();

        return $this->json($this->output($item), Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'admin_menu_update', requirements: ['id' => Requirement::UUID_V7], methods: ['PUT'])]
    public function update(MenuItem $item, #[MapRequestPayload] MenuItemInput $input): JsonResponse
    {
        \assert(null !== $input->position && null !== $input->kind);
        $error = $this->validateTarget($input);
        if (null !== $error) {
            return $this->error($error, Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($item->getPosition() !== $input->position) {
            $item->place($input->position, $this->menus->nextOrder($input->position));
        }
        $item->update($input->position, trim($input->label), $input->kind, $input->target, $input->icon, $input->permission ?: null, $input->enabled);
        $this->em->flush();

        return $this->json($this->output($item));
    }

    #[Route('/{id}', name: 'admin_menu_delete', requirements: ['id' => Requirement::UUID_V7], methods: ['DELETE'])]
    public function delete(MenuItem $item): Response
    {
        $this->em->remove($item);
        $this->em->flush();

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** Réordonne et déplace : chaque liste donne l'ordre complet d'une position. */
    #[Route('/order', name: 'admin_menu_order', methods: ['PUT'])]
    public function order(#[MapRequestPayload] MenuOrderInput $input): JsonResponse
    {
        $items = [];
        foreach ($this->menus->findAll() as $item) {
            $items[(string) $item->getId()] = $item;
        }
        $lists = ['header' => $input->header, 'left' => $input->left, 'right' => $input->right, 'footer' => $input->footer];
        $seen = array_merge(...array_values($lists));
        if (\count($seen) !== \count(array_unique($seen)) || [] !== array_diff($seen, array_keys($items)) || \count($seen) !== \count($items)) {
            return $this->error('Ordre incomplet ou incohérent : rechargez la page.', Response::HTTP_CONFLICT);
        }
        foreach ($lists as $position => $ids) {
            foreach ($ids as $index => $id) {
                $items[$id]->place(MenuPosition::from($position), $index + 1);
            }
        }
        $this->em->flush();

        return $this->list();
    }

    private function validateTarget(MenuItemInput $input): ?string
    {
        if (null !== $input->permission && '' !== $input->permission && [] === $this->permissions->findByCodes([$input->permission])) {
            return Translator::mark('Droit inconnu.');
        }

        return match ($input->kind) {
            MenuItemKind::Page => isset(CorePages::ALL[$input->target]) ? null : Translator::mark('Page inconnue.'),
            MenuItemKind::Plugin => 1 === preg_match('#^([a-z][a-z0-9-]*\.[a-z][a-z0-9-]*)(?:/[a-z0-9-]+)*$#', $input->target, $m)
                && null !== $this->plugins->findOneByPluginId($m[1]) ? null : Translator::mark('Page de plugin inconnue.'),
            // Lien externe : https uniquement (pas de javascript:, data:, ni http en clair).
            MenuItemKind::Url => false !== filter_var($input->target, \FILTER_VALIDATE_URL) && str_starts_with($input->target, 'https://')
                ? null : Translator::mark('Adresse invalide : lien https:// attendu.'),
            default => Translator::mark('Type d’entrée inconnu.'),
        };
    }

    /** @return array<string, mixed> */
    private function output(MenuItem $item): array
    {
        return [
            'id' => (string) $item->getId(),
            'position' => $item->getPosition()->value,
            'label' => $item->getLabel(),
            'kind' => $item->getKind()->value,
            'target' => $item->getTarget(),
            'icon' => $item->getIcon(),
            'permission' => $item->getPermission(),
            'enabled' => $item->isEnabled(),
            'source' => $item->getSource(),
            'order' => $item->getSortOrder(),
        ];
    }
}
