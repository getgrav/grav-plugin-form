<?php

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * form.min.js needs jQuery, so every template that loads it goes through partials/form-scripts.html.twig (#669).
 */
class FormScriptsTest extends TestCase
{
    private const PARTIAL = 'partials/form-scripts.html.twig';

    public function testOnlyThePartialLoadsTheFormScript(): void
    {
        $templates = dirname(__DIR__, 2) . '/templates';
        $loading = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($templates, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_contains((string)file_get_contents($file->getPathname()), 'assets/form.min.js')) {
                $loading[] = substr($file->getPathname(), strlen($templates) + 1);
            }
        }

        self::assertSame([self::PARTIAL], $loading);
    }

    public function testJQueryIsAddedWhenTheThemeHasNone(): void
    {
        self::assertSame(
            ['jquery', 'plugin://form/assets/form.vendor.js', 'plugin://form/assets/form.min.js'],
            $this->addedScripts([])
        );
    }

    public function testTheThemesOwnJQueryIsLeftAlone(): void
    {
        self::assertSame(
            ['plugin://form/assets/form.vendor.js', 'plugin://form/assets/form.min.js'],
            $this->addedScripts(['system://assets/jquery/jquery-3.x.min.js'])
        );
    }

    private function addedScripts(array $registered): array
    {
        $assets = new class($registered) {
            public array $added = [];

            public function __construct(private array $registered)
            {
            }

            public function getCollections(): array
            {
                return ['jquery' => 'system://assets/jquery/jquery-3.x.min.js'];
            }

            public function getJs(string $key): ?string
            {
                return in_array($key, $this->registered, true) ? $key : null;
            }

            public function addJs(string $asset, array $options): void
            {
                $this->added[] = $asset;
            }
        };
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'));
        $twig->render(self::PARTIAL, ['assets' => $assets]);

        return $assets->added;
    }
}
