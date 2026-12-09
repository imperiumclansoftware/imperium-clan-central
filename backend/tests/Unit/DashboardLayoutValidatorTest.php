<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Dashboard\LayoutValidator;
use App\Plugin\InvalidPluginException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Dispositions de tableau de bord reçues du navigateur : normalisées ou refusées. */
final class DashboardLayoutValidatorTest extends TestCase
{
    public function testValidLayoutIsNormalized(): void
    {
        $layout = LayoutValidator::validate(['version' => 1, 'columns' => 99, 'items' => [
            ['id' => 'w1', 'type' => 'imperium_tmdb--trending', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 4, 'title' => 'Ciné', 'config' => ['window' => 'day'], 'extra' => 'ignoré'],
        ]]);

        self::assertSame(['version' => 1, 'columns' => 12, 'items' => [
            ['id' => 'w1', 'type' => 'imperium_tmdb--trending', 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 4, 'title' => 'Ciné', 'config' => ['window' => 'day']],
        ]], $layout);
    }

    /** @return iterable<string, array{mixed}> */
    public static function invalid(): iterable
    {
        $item = ['id' => 'w1', 'type' => 'core--welcome', 'x' => 0, 'y' => 0, 'w' => 4, 'h' => 2];
        yield 'version inconnue' => [['version' => 2, 'items' => []]];
        yield 'dépasse la grille' => [['version' => 1, 'items' => [[...$item, 'x' => 10, 'w' => 4]]]];
        yield 'identifiant en double' => [['version' => 1, 'items' => [$item, $item]]];
        yield 'type avec caractères interdits' => [['version' => 1, 'items' => [[...$item, 'type' => '<script>']]]];
        yield 'réglages en liste' => [['version' => 1, 'items' => [[...$item, 'config' => ['a', 'b']]]]];
        yield 'réglages trop gros' => [['version' => 1, 'items' => [[...$item, 'config' => ['t' => str_repeat('x', 5000)]]]]];
        yield 'trop de widgets' => [['version' => 1, 'items' => array_map(static fn (int $i): array => [...$item, 'id' => 'w'.$i, 'y' => $i], range(1, 51))]];
    }

    #[DataProvider('invalid')]
    public function testInvalidLayoutIsRefused(mixed $layout): void
    {
        $this->expectException(InvalidPluginException::class);
        LayoutValidator::validate($layout);
    }
}
