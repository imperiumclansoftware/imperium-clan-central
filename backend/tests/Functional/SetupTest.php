<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Access\Setup;
use App\Entity\Role;
use App\Entity\User;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use App\Settings\SettingsStore;
use App\Setup\SetupCode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SetupTest extends WebTestCase
{
    private const string PASSWORD = 'Correct-Horse-Battery-9';

    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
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
        $this->code()->clear();
        parent::tearDown();
    }

    public function testTheFirstAdministratorIsCreatedOnceWithTheCodeFromTheLogs(): void
    {
        $this->client->request('GET', '/api/setup');
        self::assertSame(['pending' => true, 'marketplace' => ['url' => 'http://marketplace.test', 'locked' => true]], json_decode((string) $this->client->getResponse()->getContent(), true));

        $code = $this->printedCode();
        $this->post(['code' => 'AAAA-AAAA-AAAA-AAAA', 'email' => 'chef@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));

        // Saisie tolérante : minuscules, espaces au lieu des tirets.
        $this->post(['code' => strtolower(str_replace('-', ' ', $code)), 'email' => 'Chef@Example.com', 'displayName' => 'Chef', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'chef@example.com']);
        self::assertInstanceOf(User::class, $user);
        self::assertContains(Role::ADMIN, array_map(static fn (Role $r): string => $r->getCode(), $user->getAccessRoles()));

        // Connecté d'emblée ; l'installation est close et le code supprimé.
        $this->client->request('GET', '/api/me');
        self::assertResponseIsSuccessful();
        self::assertFalse($this->code()->verify($code));
        $this->client->request('GET', '/api/setup');
        self::assertSame('{"pending":false}', $this->client->getResponse()->getContent());
        $this->post(['code' => $code, 'email' => 'intrus@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testRejectsAWeakPassword(): void
    {
        $code = $this->printedCode();
        $this->post(['code' => $code, 'email' => 'chef@example.com', 'password' => 'court']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testNoCodeIsPrintedOnceAnAccountExists(): void
    {
        $this->post(['code' => $this->printedCode(), 'email' => 'chef@example.com', 'password' => self::PASSWORD]);
        self::assertResponseStatusCodeSame(201);
        $tester = $this->command();
        $tester->execute([]);
        self::assertStringNotContainsString('INSTALLATION', $tester->getDisplay());
    }

    public function testTheMarketplaceIsTestedWithTheSetupCodeThenItsKeyApproved(): void
    {
        $key = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        $this->client->disableReboot();
        $this->mockMarket($key);

        // Sans le code, le serveur n'appelle aucune adresse.
        $this->client->jsonRequest('POST', '/api/setup/marketplace-test', ['url' => 'https://ailleurs.test'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame(409);

        $code = $this->printedCode();
        $this->client->jsonRequest('POST', '/api/setup/marketplace-test', ['code' => $code, 'url' => 'https://ignoree.test'], ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseIsSuccessful();
        self::assertSame(['keys' => ['market' => $key], 'url' => 'http://marketplace.test', 'plugins' => 2], json_decode((string) $this->client->getResponse()->getContent(), true));

        // Clé différente de celle que publie le market : refus, aucun compte créé.
        $this->post(['code' => $code, 'email' => 'chef@example.com', 'password' => self::PASSWORD, 'marketplaceKeys' => ['market' => base64_encode(random_bytes(32))]]);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));

        $this->post(['code' => $code, 'email' => 'chef@example.com', 'password' => self::PASSWORD, 'marketplaceKeys' => ['market' => $key]]);
        self::assertResponseStatusCodeSame(201);
        $settings = self::getContainer()->get(SettingsStore::class);
        \assert($settings instanceof SettingsStore);
        self::assertSame(['market' => $key], $settings->marketplace()->getTrustedKeys());
    }

    private function mockMarket(string $key): void
    {
        self::getContainer()->set('http_client', new MockHttpClient(static function (string $method, string $url) use ($key): MockResponse {
            self::assertStringStartsWith('http://marketplace.test/', $url);

            return new MockResponse(str_contains($url, '/api/v1/keys') ? json_encode(['market' => $key], \JSON_THROW_ON_ERROR) : '{"items":[],"page":1,"total":2}', ['response_headers' => ['content-type' => 'application/json']]);
        }));
    }

    /** @param array<string, mixed> $body */
    private function post(array $body): void
    {
        $this->client->jsonRequest('POST', '/api/setup', $body, ['HTTP_X_XSRF_TOKEN' => 'tok']);
    }

    private function printedCode(): string
    {
        $tester = $this->command();
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        self::assertSame(1, preg_match('/code d’installation = ([2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4})/', $tester->getDisplay(), $m));

        return $m[1] ?? '';
    }

    private function command(): CommandTester
    {
        return new CommandTester((new Application($this->client->getKernel()))->find('app:setup:code'));
    }

    private function code(): SetupCode
    {
        $code = self::getContainer()->get(SetupCode::class);
        \assert($code instanceof SetupCode);

        return $code;
    }
}
