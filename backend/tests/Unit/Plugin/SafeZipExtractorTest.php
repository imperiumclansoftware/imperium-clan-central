<?php

declare(strict_types=1);

namespace App\Tests\Unit\Plugin;

use App\Plugin\InvalidPluginException;
use App\Plugin\Package\SafeZipExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SafeZipExtractorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/icc-zip-'.bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        SafeZipExtractor::removeTree($this->dir);
    }

    public function testExtractsAllowedLayout(): void
    {
        $zip = $this->zip([
            'plugin.json' => '{}',
            'backend/src/HelloPlugin.php' => '<?php',
            'backend/migrations/Version1.php' => '<?php',
            'frontend/remoteEntry.json' => '{}',
            'frontend/chunk-AB12.js' => 'export {}',
            'docs/index.md' => '# Documentation',
            'i18n/sources.json' => '{}',
            'i18n/en.json' => '{}',
            'i18n/pt-BR.json' => '{}',
        ]);

        (new SafeZipExtractor())->extract($zip, $this->dir.'/out');

        self::assertFileExists($this->dir.'/out/backend/src/HelloPlugin.php');
        self::assertFileExists($this->dir.'/out/frontend/chunk-AB12.js');
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function maliciousArchives(): iterable
    {
        yield 'zip slip' => [['plugin.json' => '{}', '../../evil.php' => '<?php']];
        yield 'chemin absolu' => [['plugin.json' => '{}', '/tmp/evil.php' => '<?php']];
        yield 'antislash' => [['plugin.json' => '{}', 'backend\\..\\evil.php' => '<?php']];
        yield 'fichier caché' => [['plugin.json' => '{}', 'frontend/.htaccess' => 'x']];
        yield 'PHP dans frontend' => [['plugin.json' => '{}', 'frontend/shell.php' => '<?php']];
        yield 'PHP à la racine' => [['plugin.json' => '{}', 'index.php' => '<?php']];
        yield 'répertoire inconnu' => [['plugin.json' => '{}', 'public/index.html' => 'x']];
        yield 'HTML dans frontend' => [['plugin.json' => '{}', 'frontend/index.html' => '<script>']];
        yield 'sans manifeste' => [['backend/src/X.php' => '<?php']];
        yield 'HTML dans docs' => [['plugin.json' => '{}', 'docs/index.html' => '<script>']];
        yield 'sous-dossier dans docs' => [['plugin.json' => '{}', 'docs/a/b.md' => '#']];
        yield 'PHP dans i18n' => [['plugin.json' => '{}', 'i18n/en.php' => '<?php']];
        yield 'locale invalide dans i18n' => [['plugin.json' => '{}', 'i18n/../en.json' => '{}']];
        yield 'nom libre dans i18n' => [['plugin.json' => '{}', 'i18n/evil.json' => '{}']];
    }

    /** @param array<string, string> $files */
    #[DataProvider('maliciousArchives')]
    public function testRejectsMaliciousArchive(array $files): void
    {
        $zip = $this->zip($files);

        try {
            (new SafeZipExtractor())->extract($zip, $this->dir.'/out');
            self::fail('Archive acceptée.');
        } catch (InvalidPluginException) {
            self::assertDirectoryDoesNotExist($this->dir.'/out');
            self::assertFileDoesNotExist($this->dir.'/evil.php');
        }
    }

    public function testRejectsSymlink(): void
    {
        $path = $this->dir.'/symlink.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('plugin.json', '{}');
        $zip->addFromString('frontend/link.js', '/etc/passwd');
        $zip->setExternalAttributesName('frontend/link.js', \ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->close();

        $this->expectException(InvalidPluginException::class);
        (new SafeZipExtractor())->extract($path, $this->dir.'/out');
    }

    public function testRejectsOversizedFile(): void
    {
        $zip = $this->zip(['plugin.json' => '{}', 'frontend/big.js' => str_repeat('a', SafeZipExtractor::MAX_FILE_BYTES + 1)]);

        $this->expectException(InvalidPluginException::class);
        (new SafeZipExtractor())->extract($zip, $this->dir.'/out');
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $path = $this->dir.'/'.bin2hex(random_bytes(4)).'.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }
}
