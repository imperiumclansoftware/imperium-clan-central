<?php

declare(strict_types=1);

namespace App\Controller;

use App\Access\PermissionResolver;
use App\Dto\PreferencesInput;
use App\Entity\MenuItem;
use App\Entity\MenuItemKind;
use App\Entity\MenuPosition;
use App\Entity\User;
use App\I18n\TranslationProviders;
use App\Menu\CorePages;
use App\Plugin\Manifest\PluginType;
use App\Repository\InstalledPluginRepository;
use App\Repository\MenuItemRepository;
use App\Settings\SettingsStore;
use App\Settings\Themes;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Informations publiques du site, menus de l'utilisateur et préférences du compte. */
final class SiteController extends AbstractController
{
    use ApiErrors;

    public function __construct(
        private readonly SettingsStore $settings,
        private readonly MenuItemRepository $menus,
        private readonly InstalledPluginRepository $plugins,
        private readonly PermissionResolver $permissions,
        private readonly EntityManagerInterface $em,
        private readonly TranslationProviders $locales,
    ) {
    }

    /** Public : nécessaire avant connexion (nom du site, thème de la page de connexion). */
    #[Route('/api/site', name: 'api_site', methods: ['GET'])]
    public function site(): JsonResponse
    {
        $site = $this->settings->site();

        return $this->json([
            'siteName' => $site->getSiteName(),
            'defaultTheme' => $site->getDefaultTheme(),
            'themes' => array_map(fn (string $t): array => ['name' => $t, 'label' => $this->trans(Themes::ALL[$t])], $site->getAvailableThemes()),
        ]);
    }

    /** Menus visibles par l'utilisateur, par position. Filtrés côté serveur (droits, plugins actifs). */
    #[Route('/api/menus', name: 'api_menus', methods: ['GET'])]
    public function menus(#[CurrentUser] User $user): JsonResponse
    {
        $activePlugins = [];
        // Les pages des plugins d'administration ouvrent aussi l'accès à l'entrée « Administration ».
        $adminPluginPermissions = [];
        foreach ($this->plugins->findEnabled() as $plugin) {
            $activePlugins[$plugin->getPluginId()] = true;
            if (PluginType::Admin === $plugin->getType()) {
                foreach ($plugin->getFrontend()['menu'] ?? [] as $page) {
                    if (null !== ($page['permission'] ?? null)) {
                        $adminPluginPermissions[] = $page['permission'];
                    }
                }
            }
        }

        $result = array_fill_keys(array_map(static fn (MenuPosition $p): string => $p->value, MenuPosition::cases()), []);
        foreach ($this->menus->findAllOrdered() as $item) {
            if ($item->isEnabled() && $this->visible($item, $user, $activePlugins, $adminPluginPermissions)) {
                $result[$item->getPosition()->value][] = [
                    'label' => $this->trans($item->getLabel(), [], self::domain($item->getSource())),
                    'icon' => $item->getIcon(),
                    'external' => MenuItemKind::Url === $item->getKind(),
                    'link' => match ($item->getKind()) {
                        MenuItemKind::Page => $item->getTarget(),
                        MenuItemKind::Plugin => '/p/'.$item->getTarget(),
                        MenuItemKind::Url => $item->getTarget(),
                    },
                ];
            }
        }

        return $this->json($result);
    }

    #[Route('/api/me/preferences', name: 'api_me_preferences', methods: ['PUT'])]
    public function preferences(#[CurrentUser] User $user, #[MapRequestPayload] PreferencesInput $input): JsonResponse
    {
        if (null !== $input->theme && !$this->settings->site()->isThemeAvailable($input->theme)) {
            return $this->error('Ce thème n’est pas proposé sur ce site.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (null !== $input->locale && '' !== $input->locale && !$this->locales->isAvailable($input->locale)) {
            return $this->error('Cette langue n’est pas proposée sur ce site.', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user->setTheme($input->theme);
        if (null !== $input->displayName) {
            $user->setDisplayName(trim($input->displayName));
        }
        if (null !== $input->locale) {
            $user->setLocale('' === $input->locale ? null : $input->locale);
        }
        $this->em->flush();

        return $this->json(['theme' => $user->getTheme(), 'displayName' => $user->getDisplayName(), 'locale' => $user->getLocale()]);
    }

    /**
     * @param array<string, true> $activePlugins
     * @param list<string>        $adminPluginPermissions
     */
    private function visible(MenuItem $item, User $user, array $activePlugins, array $adminPluginPermissions): bool
    {
        if (null !== $item->getPermission() && !$this->permissions->isGranted($user, $item->getPermission())) {
            return false;
        }

        return match ($item->getKind()) {
            MenuItemKind::Page => isset(CorePages::ALL[$item->getTarget()]) && $this->anyOf($user, [
                ...CorePages::ALL[$item->getTarget()]['anyOf'],
                ...('/admin' === $item->getTarget() ? $adminPluginPermissions : []),
            ]),
            MenuItemKind::Plugin => isset($activePlugins[explode('/', $item->getTarget())[0]]),
            MenuItemKind::Url => true,
        };
    }

    /** @param list<string> $codes */
    private function anyOf(User $user, array $codes): bool
    {
        if ([] === $codes) {
            return true;
        }
        foreach ($codes as $code) {
            if ($this->permissions->isGranted($user, $code)) {
                return true;
            }
        }

        return false;
    }

    /** Domaine de traduction d'un texte selon son origine (« core », « custom » ou identifiant de plugin). */
    private static function domain(string $source): string
    {
        return \in_array($source, ['core', 'custom'], true) ? 'core' : $source;
    }
}
