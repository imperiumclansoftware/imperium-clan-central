<?php

declare(strict_types=1);

namespace App\Tests\Unit\Menu;

use App\Menu\CorePages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CorePagesTest extends TestCase
{
    /** @return iterable<string, array{string|null, string|null}> */
    public static function icons(): iterable
    {
        yield 'nom Font Awesome proposé' => ['gear', 'gear'];
        yield 'ancien nom Lucide' => ['settings', 'gear'];
        yield 'ancien nom identique' => ['star', 'star'];
        yield 'ancien nom hors liste des menus' => ['trash-2', null];
        yield 'inconnu' => ['../x', null];
        yield 'absent' => [null, null];
    }

    #[DataProvider('icons')]
    public function testIcon(?string $declared, ?string $expected): void
    {
        self::assertSame($expected, CorePages::icon($declared));
    }

    public function testPageIconsAreMenuIcons(): void
    {
        foreach (CorePages::ALL as $path => $page) {
            self::assertContains($page['icon'], CorePages::ICONS, $path);
        }
    }
}
