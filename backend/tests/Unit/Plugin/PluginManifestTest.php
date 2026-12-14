<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Plugin\InvalidPluginException;
use App\Plugin\Manifest\PluginManifest;
use App\Plugin\Manifest\PluginType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PluginManifestTest extends TestCase
{
    /** @return array<string, mixed> */
    public static function valid(): array
    {
        return [
            'schema' => 1,
            'id' => 'imperium.hello',
            'name' => 'Hello',
            'version' => '1.0.0',
            'vendor' => 'Imperium Clan',
            'core' => '^0.1',
            'backend' => ['namespace' => 'Plugin\\Imperium\\Hello\\', 'bundle' => 'Plugin\\Imperium\\Hello\\HelloPlugin'],
            'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes', 'menu' => [['label' => 'Hello', 'path' => '']]],
        ];
    }

    public function testValidManifest(): void
    {
        $manifest = PluginManifest::fromArray(self::valid());

        self::assertSame('imperium.hello', $manifest->id);
        self::assertSame('Plugin\\Imperium\\Hello\\HelloPlugin', $manifest->backendBundle);
        self::assertCount(1, $manifest->menu);
        self::assertSame('imperium_hello', PluginManifest::slug($manifest->id));
    }

    public function testDependenciesAreDeclaredWithAVersionConstraint(): void
    {
        $manifest = PluginManifest::fromArray([...self::valid(), 'dependencies' => ['imperium.tmdb' => '^1.2', 'imperium.i18n' => '>=1.0 <3']]);

        self::assertSame(['imperium.i18n' => '>=1.0 <3', 'imperium.tmdb' => '^1.2'], $manifest->dependencies);
        self::assertSame([], PluginManifest::fromArray(self::valid())->dependencies);
        self::assertSame([], PluginManifest::fromArray([...self::valid(), 'dependencies' => []])->dependencies);
    }

    public function testOptionalDependenciesAreDeclaredLikeDependencies(): void
    {
        $manifest = PluginManifest::fromArray([...self::valid(), 'dependencies' => ['imperium.tmdb' => '^1.2'], 'optionalDependencies' => ['imperium.immich' => '^1.0', 'imperium.media' => '^1.0']]);

        self::assertSame(['imperium.immich' => '^1.0', 'imperium.media' => '^1.0'], $manifest->optionalDependencies);
        self::assertSame([], PluginManifest::fromArray(self::valid())->optionalDependencies);

        foreach ([
            ['dependencies' => ['imperium.tmdb' => '^1.2'], 'optionalDependencies' => ['imperium.tmdb' => '^1.2']], // les deux à la fois
            ['optionalDependencies' => ['imperium.immich' => 'pas une contrainte']],
            ['optionalDependencies' => ['imperium.immich']],
        ] as $invalid) {
            try {
                PluginManifest::fromArray([...self::valid(), ...$invalid]);
                self::fail('Manifeste accepté : '.json_encode($invalid));
            } catch (InvalidPluginException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTypes(): void
    {
        self::assertSame(PluginType::Feature, PluginManifest::fromArray(self::valid())->type);

        $service = self::valid();
        unset($service['frontend']);
        self::assertSame(PluginType::Service, PluginManifest::fromArray([...$service, 'type' => 'service'])->type);

        $admin = PluginManifest::fromArray([...self::valid(), 'type' => 'admin',
            'permissions' => [['code' => 'logs.view', 'label' => 'Voir']],
            'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes', 'menu' => [['label' => 'Journaux', 'path' => '', 'permission' => 'logs.view']]],
        ]);
        self::assertSame(PluginType::Admin, $admin->type);
    }

    public function testPermissionsArePrefixedWithThePluginId(): void
    {
        $manifest = PluginManifest::fromArray([...self::valid(), 'permissions' => [['code' => 'greetings.create', 'label' => 'Saluer']]]);

        self::assertSame('imperium.hello.greetings.create', $manifest->permissionCode($manifest->permissions[0]->code));
    }

    public function testSettingsAreDeclaredAndValidated(): void
    {
        $manifest = PluginManifest::fromArray([...self::valid(), 'settings' => [
            ['code' => 'apiToken', 'label' => 'Jeton', 'type' => 'secret', 'required' => true],
            ['code' => 'cacheHours', 'label' => 'Cache', 'type' => 'integer', 'min' => 1, 'max' => 168, 'default' => 24],
            ['code' => 'mode', 'label' => 'Mode', 'type' => 'choice', 'choices' => [['value' => 'a', 'label' => 'A']], 'default' => 'a'],
            ['code' => 'site', 'label' => 'Site', 'type' => 'url'],
        ]]);

        self::assertSame(['apiToken', 'cacheHours', 'mode', 'site'], array_map(static fn ($s) => $s->code, $manifest->settings));
        self::assertSame(24, $manifest->settings[1]->default);
        self::assertSame(48, $manifest->settings[1]->normalize(48));
        self::assertNull($manifest->settings[0]->normalize(''));
        foreach ([[1, 500], [2, 'b'], [3, 'http://non-chiffre.example'], [3, 'javascript:alert(1)']] as [$index, $value]) {
            try {
                $manifest->settings[$index]->normalize($value);
                self::fail('Valeur refusée attendue : '.json_encode($value));
            } catch (InvalidPluginException) {
                self::addToAssertionCount(1);
            }
        }
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidManifests(): iterable
    {
        $v = self::valid();
        yield 'champ inconnu' => [[...$v, 'scripts' => ['post-install' => 'rm -rf /']]];
        yield 'id sans éditeur' => [[...$v, 'id' => 'hello']];
        yield 'id avec chemin' => [[...$v, 'id' => '../evil.x']];
        yield 'version non semver' => [[...$v, 'version' => '1.0']];
        yield 'contrainte core invalide' => [[...$v, 'core' => 'pas une contrainte']];
        yield 'namespace du cœur' => [[...$v, 'backend' => ['namespace' => 'App\\', 'bundle' => 'App\\Kernel']]];
        yield 'bundle hors namespace' => [[...$v, 'backend' => ['namespace' => 'Plugin\\Imperium\\Hello\\', 'bundle' => 'App\\Evil']]];
        yield 'bundle dans un sous-namespace' => [[...$v, 'backend' => ['namespace' => 'Plugin\\Imperium\\Hello\\', 'bundle' => 'Plugin\\Imperium\\Hello\\Sub\\X']]];
        yield 'remoteEntry hors du dossier' => [[...$v, 'frontend' => ['remoteEntry' => '../remoteEntry.json', 'exposedModule' => './routes']]];
        yield 'remoteEntry URL externe' => [[...$v, 'frontend' => ['remoteEntry' => 'https://evil.example/remoteEntry.json', 'exposedModule' => './routes']]];
        yield 'chemin de menu absolu' => [[...$v, 'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes', 'menu' => [['label' => 'x', 'path' => '//evil']]]]];
        yield 'nom avec caractère de contrôle' => [[...$v, 'name' => "Hello\x1b[31m"]];
        yield 'ni backend ni frontend' => [array_diff_key($v, ['backend' => 1, 'frontend' => 1])];
        yield 'schéma inconnu' => [[...$v, 'schema' => 2]];
        yield 'droit au code invalide' => [[...$v, 'permissions' => [['code' => 'Greetings View', 'label' => 'x']]]];
        yield 'droit en double' => [[...$v, 'permissions' => [['code' => 'a.b', 'label' => 'x'], ['code' => 'a.b', 'label' => 'y']]]];
        yield 'menu avec droit non déclaré' => [[...$v, 'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes', 'menu' => [['label' => 'x', 'path' => '', 'permission' => 'admin.all']]]]];
        yield 'type inconnu' => [[...$v, 'type' => 'theme']];
        yield 'rôle avec droit non déclaré' => [[...$v, 'roles' => [['code' => 'reader', 'name' => 'Lecteur', 'permissions' => ['logs.view']]]]];
        yield 'rôle au code invalide' => [[...$v, 'permissions' => [['code' => 'view', 'label' => 'Voir']], 'roles' => [['code' => 'Lecteur Pro', 'name' => 'x', 'permissions' => ['view']]]]];
        yield 'service avec interface' => [[...$v, 'type' => 'service']];
        yield 'admin sans droit sur une page' => [[...$v, 'type' => 'admin']];
        yield 'admin sans page' => [[...$v, 'type' => 'admin', 'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes']]];
        yield 'réglage au code invalide' => [[...$v, 'settings' => [['code' => 'api-token', 'label' => 'x', 'type' => 'text']]]];
        yield 'réglage au type inconnu' => [[...$v, 'settings' => [['code' => 'token', 'label' => 'x', 'type' => 'file']]]];
        yield 'secret avec valeur par défaut' => [[...$v, 'settings' => [['code' => 'token', 'label' => 'x', 'type' => 'secret', 'default' => 'abc']]]];
        yield 'défaut hors bornes' => [[...$v, 'settings' => [['code' => 'ttl', 'label' => 'x', 'type' => 'integer', 'min' => 1, 'max' => 10, 'default' => 50]]]];
        yield 'choix sans liste' => [[...$v, 'settings' => [['code' => 'mode', 'label' => 'x', 'type' => 'choice']]]];
        yield 'réglage en double' => [[...$v, 'settings' => [['code' => 'a', 'label' => 'x', 'type' => 'text'], ['code' => 'a', 'label' => 'y', 'type' => 'text']]]];
        yield 'dépendances en liste' => [[...$v, 'dependencies' => ['imperium.tmdb']]];
        yield 'dépendance à l’identifiant invalide' => [[...$v, 'dependencies' => ['TMDB' => '^1.0']]];
        yield 'dépendance à soi-même' => [[...$v, 'dependencies' => ['imperium.hello' => '^1.0']]];
        yield 'contrainte de dépendance invalide' => [[...$v, 'dependencies' => ['imperium.tmdb' => 'dernière']]];
        yield 'contrainte de dépendance vide' => [[...$v, 'dependencies' => ['imperium.tmdb' => '']]];
        yield 'trop de dépendances' => [[...$v, 'dependencies' => array_combine(array_map(static fn (int $i): string => 'imperium.dep'.$i, range(1, 11)), array_fill(0, 11, '^1.0'))]];
        yield 'icône invalide' => [[...$v, 'frontend' => ['remoteEntry' => 'remoteEntry.json', 'exposedModule' => './routes', 'menu' => [['label' => 'x', 'path' => '', 'icon' => '../x']]]]];
    }

    /** @param array<string, mixed> $data */
    #[DataProvider('invalidManifests')]
    public function testInvalidManifestIsRejected(array $data): void
    {
        $this->expectException(InvalidPluginException::class);
        PluginManifest::fromArray($data);
    }
}
