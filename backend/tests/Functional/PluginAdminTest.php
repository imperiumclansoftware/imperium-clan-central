<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\InstalledPlugin;
use App\Entity\Role;
use App\Entity\User;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use App\Message\PluginOperationMessage;
use App\Plugin\Manifest\PluginManifest;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class PluginAdminTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }

    public function testAdministrationIsForbiddenToRegularUsers(): void
    {
        $this->client->loginUser($this->user('member@example.test'));

        $this->client->request('GET', '/api/admin/plugins');
        self::assertResponseStatusCodeSame(403);

        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'install', 'pluginId' => 'imperium.hello'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testAdministrationRequiresAuthentication(): void
    {
        $this->client->request('GET', '/api/admin/plugins');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/api/plugins');
        self::assertResponseStatusCodeSame(401);

        $this->client->request('GET', '/api/plugins/loaded');
        self::assertResponseStatusCodeSame(401);
    }

    public function testAdminRequestsAnInstallation(): void
    {
        $this->client->loginUser($this->user('admin@example.test', admin: true));

        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'install', 'pluginId' => 'imperium.hello', 'version' => '1.0.0'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(202);
        $operation = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($operation);
        self::assertSame('pending', $operation['status']);
        self::assertSame('admin@example.test', $operation['requestedBy']);
        self::assertIsString($operation['id']);

        $sent = $this->transport()->getSent();
        self::assertCount(1, $sent);
        $message = $sent[0]->getMessage();
        self::assertInstanceOf(PluginOperationMessage::class, $message);
        self::assertSame($operation['id'], $message->operationId);

        // Une seule opération en cours par plugin.
        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'install', 'pluginId' => 'imperium.hello'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);

        $this->client->request('GET', '/api/admin/plugin-operations/'.$operation['id']);
        self::assertResponseIsSuccessful();
    }

    public function testRequiredPluginCannotBeDisabledOrUninstalled(): void
    {
        $this->client->loginUser($this->user('admin@example.test', admin: true));
        $this->installed(['id' => 'imperium.tmdb', 'name' => 'TMDB', 'version' => '1.2.0', 'type' => 'service']);
        $this->installed(['id' => 'imperium.celebrities', 'name' => 'Célébrités', 'version' => '1.0.0', 'dependencies' => ['imperium.tmdb' => '^1.2']]);

        foreach (['disable', 'uninstall'] as $type) {
            $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => $type, 'pluginId' => 'imperium.tmdb'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
            self::assertResponseStatusCodeSame(409, $type);
            self::assertStringContainsString('Célébrités', $this->errorOf());
        }

        // Plugin dépendant désactivé : la dépendance peut être désactivée, pas désinstallée ; le dépendant ne peut plus être réactivé.
        $this->setEnabled('imperium.celebrities', false);
        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'uninstall', 'pluginId' => 'imperium.tmdb'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);
        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'disable', 'pluginId' => 'imperium.tmdb'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(202);
        $this->setEnabled('imperium.tmdb', false);
        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'enable', 'pluginId' => 'imperium.celebrities'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('désactivé', $this->errorOf());

        $this->client->request('GET', '/api/admin/plugins');
        $list = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($list);
        $plugins = array_column($list, null, 'id');
        self::assertIsArray($plugins['imperium.celebrities'] ?? null);
        self::assertIsArray($plugins['imperium.tmdb'] ?? null);
        self::assertSame([['id' => 'imperium.tmdb', 'name' => 'TMDB', 'constraint' => '^1.2', 'installedVersion' => '1.2.0', 'satisfied' => false, 'optional' => false, 'active' => true]], $plugins['imperium.celebrities']['dependencies']);
        self::assertSame([['id' => 'imperium.celebrities', 'name' => 'Célébrités', 'enabled' => false]], $plugins['imperium.tmdb']['dependents']);
    }

    public function testOptionalDependenciesNeverBlockButMustBeCompatibleWhenEnabled(): void
    {
        $this->client->loginUser($this->user('admin@example.test', admin: true));
        $this->installed(['id' => 'imperium.immich', 'name' => 'Immich', 'version' => '2.0.0', 'type' => 'service']);
        $this->installed(['id' => 'imperium.celebrities', 'name' => 'Célébrités', 'version' => '2.0.0', 'optionalDependencies' => ['imperium.immich' => '^1.0', 'imperium.media' => '^1.0']]);
        $this->setEnabled('imperium.celebrities', false);

        // Immich activé dans une version refusée : Célébrités ne peut pas être activé.
        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'enable', 'pluginId' => 'imperium.celebrities'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('Immich', $this->errorOf());

        // Immich désactivé (Médias absent) : rien ne bloque l'activation.
        $this->setEnabled('imperium.immich', false);
        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'enable', 'pluginId' => 'imperium.celebrities'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(202);
        $this->setEnabled('imperium.celebrities', true);

        // Un plugin facultatif ne retient pas : désinstallation permise ; sa réactivation est refusée (version incompatible).
        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'enable', 'pluginId' => 'imperium.immich'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('Célébrités', $this->errorOf());

        $this->client->request('GET', '/api/admin/plugins');
        $list = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertIsArray($list);
        $plugins = array_column($list, null, 'id');
        self::assertIsArray($plugins['imperium.celebrities'] ?? null);
        self::assertSame([
            ['id' => 'imperium.immich', 'name' => 'Immich', 'constraint' => '^1.0', 'installedVersion' => '2.0.0', 'satisfied' => true, 'optional' => true, 'active' => false],
            ['id' => 'imperium.media', 'name' => 'imperium.media', 'constraint' => '^1.0', 'installedVersion' => null, 'satisfied' => true, 'optional' => true, 'active' => false],
        ], $plugins['imperium.celebrities']['dependencies']);

        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'uninstall', 'pluginId' => 'imperium.immich'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(202);
    }

    /** Gestionnaire d'entités courant : celui du test est vidé entre deux requêtes. */
    private function setEnabled(string $pluginId, bool $enabled): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $em->getRepository(InstalledPlugin::class)->findOneBy(['pluginId' => $pluginId])?->setEnabled($enabled);
        $em->flush();
    }

    private function errorOf(): string
    {
        $body = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($body) && \is_string($body['error'] ?? null) ? $body['error'] : '';
    }

    /** @param array<string, mixed> $manifest champs de plugin.json (hors schema, vendor, core) */
    private function installed(array $manifest): InstalledPlugin
    {
        $name = \is_string($manifest['id'] ?? null) ? ucfirst(explode('.', $manifest['id'])[1]) : 'X';
        $plugin = new InstalledPlugin(PluginManifest::fromArray([
            'schema' => 1, 'vendor' => 'Imperium', 'core' => '^0.1',
            'backend' => ['namespace' => 'Plugin\\Test\\'.$name.'\\', 'bundle' => 'Plugin\\Test\\'.$name.'\\Bundle'],
            ...$manifest,
        ]));
        $this->em->persist($plugin);
        $this->em->flush();

        return $plugin;
    }

    public function testOperationPayloadIsValidated(): void
    {
        $this->client->loginUser($this->user('admin@example.test', admin: true));

        foreach ([
            ['type' => 'install', 'pluginId' => '../../etc'],
            ['type' => 'rm-rf', 'pluginId' => 'imperium.hello'],
            ['type' => 'install', 'pluginId' => 'imperium.hello', 'version' => '1.0.0; drop'],
        ] as $payload) {
            $this->client->jsonRequest('POST', '/api/admin/plugin-operations', $payload, ['HTTP_X_XSRF_TOKEN' => 'tok']);
            self::assertContains($this->client->getResponse()->getStatusCode(), [400, 422], json_encode($payload, \JSON_THROW_ON_ERROR));
        }

        $this->client->jsonRequest('POST', '/api/admin/plugin-operations', ['type' => 'enable', 'pluginId' => 'imperium.absent'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);
        self::assertCount(0, $this->transport()->getSent());
    }

    public function testAssetsOfUnknownPluginAreNotServed(): void
    {
        $this->client->loginUser($this->user('member@example.test'));

        $this->client->request('GET', '/api/plugin-assets/imperium.hello/1.0.0/remoteEntry.json');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/api/plugins');
        self::assertResponseIsSuccessful();
        self::assertSame('[]', $this->client->getResponse()->getContent());

        // Plugins chargés (dépendances facultatives côté interface) : aucun dans l'environnement de test.
        $this->client->request('GET', '/api/plugins/loaded');
        self::assertResponseIsSuccessful();
        self::assertSame('[]', $this->client->getResponse()->getContent());
    }

    private function user(string $email, bool $admin = false): User
    {
        $user = new User($email);
        if ($admin) {
            $role = new Role('admin', 'Administrateur', system: true, allPermissions: true);
            $this->em->persist($role);
            $user->addAccessRole($role);
        }
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function transport(): InMemoryTransport
    {
        $transport = self::getContainer()->get('messenger.transport.plugins');
        \assert($transport instanceof InMemoryTransport);

        return $transport;
    }
}
