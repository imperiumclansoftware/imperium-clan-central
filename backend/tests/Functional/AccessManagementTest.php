<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Access\CorePermissions;
use App\Access\PluginAccessSync;
use App\Access\Setup;
use App\Entity\Permission;
use App\Entity\Role;
use App\Entity\SmtpSettings;
use App\Entity\User;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use App\Plugin\Manifest\PluginManifest;
use App\Repository\PermissionRepository;
use App\Repository\RoleRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AccessManagementTest extends WebTestCase
{
    private const array CSRF = ['HTTP_X_XSRF_TOKEN' => 'tok'];

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        // Clé de chiffrement de test générée à la volée : aucune clé dans le dépôt.
        $_ENV['ICC_DATA_KEY'] = $_SERVER['ICC_DATA_KEY'] = base64_encode(random_bytes(32));
        $this->client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $schema = new SchemaTool($em);
        $schema->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
        $setup = self::getContainer()->get(Setup::class);
        \assert($setup instanceof Setup);
        $setup->run();
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }

    protected function tearDown(): void
    {
        unset($_ENV['ICC_DATA_KEY'], $_SERVER['ICC_DATA_KEY']);
        parent::tearDown();
    }

    public function testAdministrationRequiresTheMatchingPermission(): void
    {
        $member = $this->user('member@example.test');
        $this->client->loginUser($member);
        foreach (['/api/admin/users', '/api/admin/roles', '/api/admin/settings', '/api/admin/smtp', '/api/admin/menus', '/api/admin/plugins'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(403, $url);
        }

        $this->client->loginUser($this->user('manager@example.test', $this->roleWith('Gestionnaire', [CorePermissions::USERS])));
        $this->client->request('GET', '/api/admin/users');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/settings');
        self::assertResponseStatusCodeSame(403);
    }

    public function testManagerCannotEscalatePrivileges(): void
    {
        $admin = $this->user('admin@example.test', $this->role(Role::ADMIN));
        $manager = $this->user('manager@example.test', $this->roleWith('Gestionnaire', [CorePermissions::USERS]));
        $settingsRole = $this->roleWith('Configurateur', [CorePermissions::SETTINGS]);
        $this->client->loginUser($manager);

        // Ni le rôle Administrateur, ni un rôle portant un droit qu'il n'a pas.
        foreach ([$this->role(Role::ADMIN), $settingsRole] as $role) {
            $this->client->jsonRequest('PUT', '/api/admin/users/'.$manager->getId(), ['displayName' => 'x', 'enabled' => true, 'roleIds' => [(string) $role->getId()]], self::CSRF);
            self::assertResponseStatusCodeSame(403);
        }
        // Ni modifier, ni supprimer un administrateur.
        $this->client->jsonRequest('PUT', '/api/admin/users/'.$admin->getId(), ['displayName' => 'x', 'enabled' => false, 'roleIds' => []], self::CSRF);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('DELETE', '/api/admin/users/'.$admin->getId(), server: self::CSRF);
        self::assertResponseStatusCodeSame(403);
        // Ni composer un rôle avec un droit qu'il n'a pas.
        $this->client->loginUser($this->user('roles@example.test', $this->roleWith('Rôles', [CorePermissions::ROLES])));
        $this->client->jsonRequest('POST', '/api/admin/roles', ['name' => 'Pirate', 'permissions' => [CorePermissions::PLUGINS]], self::CSRF);
        self::assertResponseStatusCodeSame(403);
    }

    public function testLastAdministratorIsProtected(): void
    {
        $admin = $this->user('admin@example.test', $this->role(Role::ADMIN));
        $other = $this->user('other@example.test', $this->role(Role::ADMIN));
        $this->client->loginUser($admin);

        $this->client->request('DELETE', '/api/admin/users/'.$admin->getId(), server: self::CSRF);
        self::assertResponseStatusCodeSame(409); // pas soi-même

        $this->client->jsonRequest('PUT', '/api/admin/users/'.$other->getId(), ['displayName' => '', 'enabled' => false, 'roleIds' => [(string) $this->role(Role::ADMIN)->getId()]], self::CSRF);
        self::assertResponseIsSuccessful();
        // $admin est maintenant le dernier administrateur actif : l'autre ne peut plus le rétrograder.
        // L'API l'a désactivé : on le réactive directement en base pour la suite du scénario.
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $other = $em->find(User::class, $other->getId()) ?? throw new \LogicException('absent');
        $other->setEnabled(true);
        $em->flush();
        $this->client->loginUser($other);
        $this->client->jsonRequest('PUT', '/api/admin/users/'.$other->getId(), ['displayName' => '', 'enabled' => true, 'roleIds' => []], self::CSRF);
        self::assertResponseStatusCodeSame(409); // ses propres rôles
    }

    public function testDisabledAccountCannotLogIn(): void
    {
        $user = $this->user('off@example.test');
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        \assert($hasher instanceof UserPasswordHasherInterface);
        $user->setPassword($hasher->hashPassword($user, 'Correct-Horse-Battery-9'));
        $user->setEnabled(false);
        $this->em->flush();

        $this->client->jsonRequest('POST', '/api/login', ['email' => 'off@example.test', 'password' => 'Correct-Horse-Battery-9'], self::CSRF);
        self::assertResponseStatusCodeSame(401);
    }

    public function testPluginPermissionsAreImportedThenRemoved(): void
    {
        $sync = self::getContainer()->get(PluginAccessSync::class);
        \assert($sync instanceof PluginAccessSync);
        $manifest = PluginManifest::fromArray([
            'schema' => 1, 'id' => 'test.hello', 'name' => 'Salut', 'version' => '1.0.0', 'vendor' => 'Tests', 'core' => '^0.1',
            'permissions' => [['code' => 'greetings.create', 'label' => 'Saluer']],
            'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes', 'menu' => [['label' => 'Salut', 'path' => '', 'permission' => 'greetings.create']]],
        ]);
        $sync->sync($manifest);
        $role = $this->roleWith('Saluteur', ['test.hello.greetings.create']);
        self::assertCount(1, $role->getPermissions());

        $sync->remove('test.hello');
        $this->em->clear();
        $permissions = self::getContainer()->get(PermissionRepository::class);
        \assert($permissions instanceof PermissionRepository);
        self::assertSame([], $permissions->findBySource('test.hello'));
        $roles = self::getContainer()->get(RoleRepository::class);
        \assert($roles instanceof RoleRepository);
        self::assertSame([], $roles->findOneByCode($role->getCode())?->getPermissions());
    }

    public function testPluginRolesAreImportedThenRemoved(): void
    {
        $sync = self::getContainer()->get(PluginAccessSync::class);
        \assert($sync instanceof PluginAccessSync);
        $sync->sync(PluginManifest::fromArray([
            'schema' => 1, 'id' => 'test.hello', 'name' => 'Salut', 'version' => '1.0.0', 'vendor' => 'Tests', 'core' => '^0.1',
            'backend' => ['namespace' => 'Plugin\\Test\\Hello\\', 'bundle' => 'Plugin\\Test\\Hello\\HelloPlugin'],
            'permissions' => [['code' => 'view', 'label' => 'Voir'], ['code' => 'post', 'label' => 'Publier']],
            'roles' => [['code' => 'reader', 'name' => 'Lecteur', 'permissions' => ['view']]],
        ]));
        $reader = $this->role('test.hello.reader');
        self::assertSame('test.hello', $reader->getSource());
        self::assertSame(['test.hello.view'], array_map(static fn (Permission $p): string => $p->getCode(), $reader->getPermissions()));

        // Un rôle fourni par un plugin ne se modifie pas dans l'administration.
        $this->client->loginUser($this->user('admin@example.test', $this->role(Role::ADMIN)));
        $this->client->jsonRequest('PUT', '/api/admin/roles/'.$reader->getId(), ['name' => 'Pirate', 'permissions' => ['test.hello.post']], self::CSRF);
        self::assertResponseStatusCodeSame(409);

        $sync->remove('test.hello');
        $roles = self::getContainer()->get(RoleRepository::class);
        \assert($roles instanceof RoleRepository);
        self::assertNull($roles->findOneByCode('test.hello.reader'));
    }

    public function testSystemRolesAndDocumentationAccess(): void
    {
        $roles = self::getContainer()->get(RoleRepository::class);
        \assert($roles instanceof RoleRepository);
        self::assertSame('Utilisateur', $roles->findOneByCode(Role::MEMBER)?->getName());
        self::assertSame('Référent fonctionnel', $roles->findOneByCode(Role::REFERENT)?->getName());

        $this->client->loginUser($this->user('member@example.test', $this->role(Role::REFERENT)));
        $this->client->request('GET', '/api/admin/docs');
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->user('admin@example.test', $this->role(Role::ADMIN)));
        $this->client->request('GET', '/api/admin/docs');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/api/admin/docs/absent.plugin/pages/readme');
        self::assertResponseStatusCodeSame(404);
    }

    public function testMenusAreFilteredAndValidated(): void
    {
        $member = $this->user('member@example.test');
        $admin = $this->user('admin@example.test', $this->role(Role::ADMIN));
        $this->client->loginUser($admin);
        self::assertSame(['Accueil'], array_column(self::list($this->json('GET', '/api/menus')['header']), 'label'));
        // Un administrateur peut remettre « Administration » dans un menu du site : seuls ceux qui y ont accès la voient.
        $this->client->jsonRequest('POST', '/api/admin/menus', ['position' => 'header', 'label' => 'Administration', 'kind' => 'page', 'target' => '/admin', 'icon' => 'settings'], self::CSRF);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Accueil', 'Administration'], array_column(self::list($this->json('GET', '/api/menus')['header']), 'label'));
        $this->client->loginUser($member);
        self::assertSame(['Accueil'], array_column(self::list($this->json('GET', '/api/menus')['header']), 'label'));
        $this->client->loginUser($admin);
        foreach (['javascript:alert(1)', 'http://example.org', 'https://'] as $url) {
            $this->client->jsonRequest('POST', '/api/admin/menus', ['position' => 'footer', 'label' => 'x', 'kind' => 'url', 'target' => $url], self::CSRF);
            self::assertResponseStatusCodeSame(422, $url);
        }
        $this->client->jsonRequest('POST', '/api/admin/menus', ['position' => 'footer', 'label' => 'Discord', 'kind' => 'url', 'target' => 'https://discord.gg/example', 'icon' => 'link'], self::CSRF);
        self::assertResponseStatusCodeSame(201);
    }

    public function testSmtpPasswordIsEncryptedAndNeverReturned(): void
    {
        $this->client->loginUser($this->user('admin@example.test', $this->role(Role::ADMIN)));
        $this->client->jsonRequest('PUT', '/api/admin/smtp', [
            'enabled' => true, 'host' => 'smtp.example.org', 'port' => 587, 'encryption' => 'tls',
            'username' => 'icc', 'password' => 'S3cret-smtp-password', 'fromAddress' => 'noreply@example.org', 'fromName' => 'ICC',
        ], self::CSRF);
        self::assertResponseIsSuccessful();
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('S3cret', $body);
        self::assertStringContainsString('"hasPassword":true', $body);

        $this->em->clear();
        $smtp = $this->em->getRepository(SmtpSettings::class)->findOneBy([]);
        self::assertNotNull($smtp);
        self::assertStringStartsWith('v1:', (string) $smtp->getEncryptedPassword());
        self::assertStringNotContainsString('S3cret', (string) $smtp->getEncryptedPassword());

        // null = mot de passe conservé
        $this->client->jsonRequest('PUT', '/api/admin/smtp', ['enabled' => true, 'host' => 'smtp.example.org', 'port' => 587, 'encryption' => 'tls', 'username' => 'icc', 'fromAddress' => 'noreply@example.org', 'fromName' => 'ICC'], self::CSRF);
        self::assertStringContainsString('"hasPassword":true', (string) $this->client->getResponse()->getContent());
    }

    public function testThemesAreRestrictedToTheAllowedList(): void
    {
        $this->client->request('GET', '/api/site');
        self::assertResponseIsSuccessful();

        $this->client->loginUser($this->user('admin@example.test', $this->role(Role::ADMIN)));
        $this->client->jsonRequest('PUT', '/api/admin/settings', ['siteName' => 'Mon clan', 'defaultTheme' => 'pirate', 'availableThemes' => ['light']], self::CSRF);
        self::assertResponseStatusCodeSame(422);
        $this->client->jsonRequest('PUT', '/api/admin/settings', ['siteName' => 'Mon clan', 'defaultTheme' => 'dark', 'availableThemes' => ['light']], self::CSRF);
        self::assertResponseIsSuccessful();
        self::assertSame(['dark', 'light'], $this->json('GET', '/api/admin/settings')['availableThemes']);

        $this->client->jsonRequest('PUT', '/api/me/preferences', ['theme' => 'imperium-dark'], self::CSRF);
        self::assertResponseStatusCodeSame(422); // n'est plus proposé
        $this->client->jsonRequest('PUT', '/api/me/preferences', ['theme' => 'light'], self::CSRF);
        self::assertResponseIsSuccessful();
    }

    private function role(string $code): Role
    {
        $roles = self::getContainer()->get(RoleRepository::class);
        \assert($roles instanceof RoleRepository);

        return $roles->findOneByCode($code) ?? throw new \LogicException($code);
    }

    /** @param list<string> $codes */
    private function roleWith(string $name, array $codes): Role
    {
        $role = new Role('r-'.bin2hex(random_bytes(4)), $name);
        $role->update($name, '', $this->em->getRepository(Permission::class)->findBy(['code' => $codes]));
        $this->em->persist($role);
        $this->em->flush();

        return $role;
    }

    private function user(string $email, ?Role $role = null): User
    {
        $user = new User($email);
        $user->addAccessRole($role ?? $this->role(Role::MEMBER));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** @return array<string, mixed> */
    private function json(string $method, string $url): array
    {
        $this->client->request($method, $url);
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 16, \JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        $result = [];
        foreach ($data as $key => $value) {
            $result[(string) $key] = $value;
        }

        return $result;
    }

    /** @return list<array<mixed>> */
    private static function list(mixed $value): array
    {
        self::assertIsArray($value);

        return array_values(array_filter($value, \is_array(...)));
    }
}
