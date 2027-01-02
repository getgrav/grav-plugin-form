<?php

use Grav\Common\Cache;
use Grav\Common\Language\Language;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Page\Pages;
use Grav\Plugin\FormPlugin;
use PHPUnit\Framework\TestCase;
use Pimple\Container;

/**
 * Forms are cached beside the pages they come from, under the pages' cache id. The sitemap builds the
 * pages once per language in one request, so one form has to be saved under several ids.
 */
class FormCacheTest extends TestCase
{
    /** @var string */
    private $pagesId = 'no-language';

    /** @var array<string, mixed> */
    private $saved = [];

    /** @var int */
    private $saves = 0;

    public function testAFormIsSavedForEveryBuildOfThePages(): void
    {
        $plugin = $this->plugin();
        $page = $this->page('/forms/contact');

        $plugin->addFormDefinition($page, 'contact', ['fields' => []]);
        $this->pagesId = 'english';
        $plugin->addFormDefinition($page, 'contact', ['fields' => []]);

        self::assertArrayHasKey('contact', $this->saved['no-language-form-plugin']['en']['/forms/contact']);
        self::assertArrayHasKey('contact', $this->saved['english-form-plugin']['en']['/forms/contact'] ?? []);
    }

    public function testAKnownFormIsNotSavedAgainForTheSamePages(): void
    {
        $plugin = $this->plugin();
        $page = $this->page('/forms/contact');

        $plugin->addFormDefinition($page, 'contact', ['fields' => []]);
        $plugin->addFormDefinition($page, 'contact', ['fields' => []]);

        self::assertSame(1, $this->saves);
    }

    private function plugin(): FormPlugin
    {
        $cache = $this->createMock(Cache::class);
        $cache->method('fetch')->willReturnCallback(function ($id) {
            return $this->saved[$id] ?? false;
        });
        $cache->method('save')->willReturnCallback(function ($id, $forms) {
            $this->saves++;
            $this->saved[$id] = $forms;
        });
        $pages = $this->createMock(Pages::class);
        $pages->method('getPagesCacheId')->willReturnCallback(function () {
            return $this->pagesId;
        });
        $language = $this->createMock(Language::class);
        $language->method('getLanguage')->willReturn('en');

        $plugin = new class('form', new Container(['cache' => $cache, 'pages' => $pages, 'language' => $language])) extends FormPlugin {
            public function __construct($name, $grav)
            {
                $this->name = $name;
                $this->grav = $grav;
            }

            public function config()
            {
                return ['debug' => false];
            }
        };

        return $plugin;
    }

    private function page(string $route): PageInterface
    {
        $page = $this->createMock(PageInterface::class);
        $page->method('home')->willReturn(false);
        $page->method('route')->willReturn($route);
        $page->method('isModule')->willReturn(false);

        return $page;
    }
}
