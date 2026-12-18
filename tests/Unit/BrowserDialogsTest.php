<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

class BrowserDialogsTest extends TestCase
{
    public function test_interface_code_does_not_request_native_browser_dialogs(): void
    {
        $root = dirname(__DIR__, 2);
        $files = Finder::create()->files()
            ->in(["$root/resources/views", "$root/resources/js", "$root/app/Filament", "$root/app/Providers"])
            ->name(['*.php', '*.js', '*.ts']);

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression(
                '/\bwire:confirm\b|(?<!->)(?<!::)\b(?:alert|confirm|prompt)\s*\(/',
                $file->getContents(),
                "Use o feedback do Filament em {$file->getRelativePathname()} (UX-16).",
            );
        }
    }
}
