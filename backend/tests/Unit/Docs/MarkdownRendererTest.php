<?php

declare(strict_types=1);

namespace App\Tests\Unit\Docs;

use App\Docs\MarkdownRenderer;
use PHPUnit\Framework\TestCase;

final class MarkdownRendererTest extends TestCase
{
    public function testRawHtmlAndDangerousLinksAreRemoved(): void
    {
        $html = (new MarkdownRenderer())->toHtml("<script>alert(1)</script>\n\n[clic](javascript:alert(1)) <img src=x onerror=alert(1)>");

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('javascript:', $html);
        self::assertStringNotContainsString('onerror', $html);
    }

    public function testTablesBecomeLists(): void
    {
        $html = (new MarkdownRenderer())->toHtml("| Droit | Rôle |\n| --- | --- |\n| `view` | Lecteur |\n");

        self::assertStringNotContainsString('<table', $html);
        self::assertStringContainsString('<li><strong><code>view</code></strong> — Rôle : Lecteur</li>', $html);
    }
}
