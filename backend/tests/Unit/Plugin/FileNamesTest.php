<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Plugin\Sdk\Files\FileNames;
use PHPUnit\Framework\TestCase;

/** Noms lisibles des dossiers et fichiers publiés par les plugins (cœur 0.1.9). */
final class FileNamesTest extends TestCase
{
    public function testLabelsBecomeSafeNames(): void
    {
        self::assertSame('Inception (2010)', FileNames::sanitize('Inception (2010)'));
        self::assertSame('Mission Impossible Dead Reckoning', FileNames::sanitize('Mission: Impossible / Dead Reckoning'));
        self::assertSame('Sans titre', FileNames::sanitize(' ..  '));
        self::assertSame('Sans titre', FileNames::sanitize('CON'));
        self::assertSame('Sans titre', FileNames::sanitize("\x00\x1F"));
        self::assertSame('Amélie', FileNames::sanitize("Ame\u{301}lie"), 'forme normalisée NFC');
        self::assertSame(100, mb_strlen(FileNames::sanitize(str_repeat('é', 150))));
    }

    public function testUniqueNamesGetANumber(): void
    {
        $taken = ['Nom.jpg', 'Nom (2).jpg'];
        self::assertSame('Nom (3).jpg', FileNames::unique('Nom', static fn (string $n): bool => \in_array($n, $taken, true), 'jpg'));
        self::assertSame('Autre', FileNames::unique('Autre', static fn (): bool => false));
    }

    public function testRelativePathsRejectTraversal(): void
    {
        self::assertSame('Films/Inception (2010)/Affiche.jpg', FileNames::relative('Films/Inception (2010)/Affiche.jpg'));
        self::assertSame('.vignettes/a.jpg', FileNames::relative('.vignettes/a.jpg'));
        foreach (['../etc/passwd', 'a/../b', '/abs', 'a//b', 'a/./b', '', 'a\\b', "a\x00b", ' a', 'a/b '] as $bad) {
            self::assertNull(FileNames::relative($bad), $bad);
        }
    }
}
