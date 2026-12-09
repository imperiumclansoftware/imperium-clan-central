<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Access\Setup;
use App\Entity\Role;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class BootstrapAdminTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private string $file;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $schema = new SchemaTool($em);
        $schema->dropSchema($em->getMetadataFactory()->getAllMetadata());
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());
        $setup = self::getContainer()->get(Setup::class);
        \assert($setup instanceof Setup);
        $setup->run();
        $this->file = sys_get_temp_dir().'/icc-admin-'.bin2hex(random_bytes(6)).'.txt';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function testCreatesTheFirstAdministratorOnceWithAPrivateCredentialsFile(): void
    {
        $tester = $this->tester();
        $tester->execute(['email' => 'Chef@Example.com', 'credentials-file' => $this->file]);
        $tester->assertCommandIsSuccessful();
        self::assertStringNotContainsString('Mot de passe :', $tester->getDisplay(), 'le mot de passe ne doit pas être affiché');

        self::assertSame(0o600, fileperms($this->file) & 0o777);
        preg_match('/Mot de passe : (\S+)/', (string) file_get_contents($this->file), $m);
        $password = $m[1] ?? '';
        self::assertNotSame('', $password);
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'chef@example.com']);
        self::assertInstanceOf(User::class, $user);
        self::assertContains(Role::ADMIN, array_map(static fn (Role $r): string => $r->getCode(), $user->getAccessRoles()));
        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        \assert($hasher instanceof UserPasswordHasherInterface);
        self::assertTrue($hasher->isPasswordValid($user, $password));

        // Relance (redémarrage du conteneur) : rien n'est recréé ni réécrit.
        unlink($this->file);
        $this->tester()->execute(['email' => 'autre@example.com', 'credentials-file' => $this->file]);
        self::assertFileDoesNotExist($this->file);
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
    }

    public function testRejectsAnInvalidAddress(): void
    {
        $tester = $this->tester();
        self::assertSame(1, $tester->execute(['email' => 'pas-une-adresse', 'credentials-file' => $this->file]));
        self::assertFileDoesNotExist($this->file);
    }

    private function tester(): CommandTester
    {
        \assert(null !== self::$kernel);

        return new CommandTester((new Application(self::$kernel))->find('app:admin:bootstrap'));
    }
}
