<?php

use Grav\Common\Config\Config;
use Grav\Common\Data\Blueprint;
use Grav\Common\Data\Data;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Plugin\Form\Form;
use Grav\Plugin\FormPlugin;
use PHPUnit\Framework\TestCase;
use Pimple\Container;
use RocketTheme\Toolbox\Event\Event;

/**
 * Processing a form can change the page that is shown: a `display` action opens another one, and a
 * failed submission goes back to the form's page. Neither may show a page the visitor can't open.
 */
class PageAccessTest extends TestCase
{
    /** @var array<string, PageInterface> pages by route */
    private $pages = [];

    public function testFailedSubmissionKeepsThePageChosenForTheRequest(): void
    {
        $login = $this->page('/login');
        $this->page('/members', ['access' => ['site.login' => true]]);
        $grav = $this->grav($login, '/members');

        $this->failSubmission($grav, $login);

        self::assertSame($login, $grav['page']);
    }

    public function testFailedSubmissionGoesBackToTheFormPageAfterDisplay(): void
    {
        $contact = $this->page('/contact');
        $thanks = $this->page('/thanks');
        $grav = $this->grav($thanks, '/contact');

        $this->failSubmission($grav, $contact);

        self::assertSame($contact, $grav['page']);
    }

    public function testDisplayShowsAPageTheVisitorCanOpen(): void
    {
        $thanks = $this->page('/thanks');
        $grav = $this->grav($this->page('/contact'), '/contact');

        $event = $this->display($grav, '/thanks');

        self::assertSame($thanks, $grav['page']);
        self::assertNull($event['redirect']);
    }

    public function testDisplayRedirectsToAPageTheVisitorCannotOpen(): void
    {
        $contact = $this->page('/contact');
        $this->page('/members', ['access' => ['site.login' => true]]);
        $grav = $this->grav($contact, '/contact');

        $event = $this->display($grav, '/members');

        self::assertSame($contact, $grav['page']);
        self::assertSame('https://example.com/members', $event['redirect']);
    }

    public function testDisplayOfAModuleFollowsThePageThatHoldsIt(): void
    {
        $contact = $this->page('/contact');
        $members = $this->page('/members', ['access' => ['site.login' => true]]);
        $module = $this->page('/members/_part');
        $module->method('isModule')->willReturn(true);
        $module->method('parent')->willReturn($members);
        $grav = $this->grav($contact, '/contact');

        $event = $this->display($grav, '/members/_part');

        self::assertSame($contact, $grav['page']);
        self::assertSame('https://example.com/members', $event['redirect']);
    }

    public function testDisplayUsesTheLoginSettingsOfThePage(): void
    {
        $contact = $this->page('/contact');
        $this->page('/parent/child', ['login' => ['parent_acl' => true]]);
        $grav = $this->grav($contact, '/contact');

        $event = $this->display($grav, '/parent/child');

        self::assertSame($contact, $grav['page']);
        self::assertSame('https://example.com/parent/child', $event['redirect']);
    }

    private function failSubmission(Container $grav, PageInterface $requestPage): void
    {
        $plugin = $this->plugin($grav);
        if (property_exists($plugin, 'request_page')) {
            $this->setProperty($plugin, 'request_page', $requestPage);
        }
        $plugin->onFormValidationError(new Event(['form' => $this->form(), 'message' => 'Invalid', 'messages' => []]));
    }

    private function display(Container $grav, string $route): Event
    {
        $event = new Event(['form' => $this->form(), 'action' => 'display', 'params' => $route]);
        $this->plugin($grav)->onFormProcessed($event);

        return $event;
    }

    private function page(string $route, array $header = []): PageInterface
    {
        $page = $this->createMock(PageInterface::class);
        $page->method('published')->willReturn(true);
        $page->method('header')->willReturn((object) $header);
        $page->method('url')->willReturn('https://example.com' . $route);

        return $this->pages[$route] = $page;
    }

    private function form(): Form
    {
        $form = (new ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        $this->setProperty($form, 'items', ['name' => 'contact']);
        // A ready blueprint, so that reading the form's fields doesn't start Grav.
        $blueprint = $this->createMock(Blueprint::class);
        $blueprint->method('fields')->willReturn([]);
        $this->setProperty($form, 'blueprint', $blueprint);
        $form->setUniqueId('id');

        return $form;
    }

    private function grav(PageInterface $page, string $route): Container
    {
        $grav = new Container();
        $grav['page'] = $page;
        $grav['user'] = new stdClass();
        $grav['session'] = new stdClass();
        $grav['twig'] = new class {
            public $twig_vars = [];
        };
        $grav['config'] = new Config(['plugins' => ['login' => ['parent_acl' => false]]]);
        $grav['uri'] = new class($route) {
            private $route;

            public function __construct(string $route)
            {
                $this->route = $route;
            }

            public function route(): string
            {
                return $this->route;
            }
        };
        $grav['pages'] = new class($this->pages) {
            private $pages;

            public function __construct(array $pages)
            {
                $this->pages = $pages;
            }

            public function find($route, $all = false)
            {
                return $this->pages[$route] ?? null;
            }

            public function dispatch($route, $all = false)
            {
                return $this->find($route);
            }
        };
        // A visitor who is not signed in: pages with rules, their own or their parent's, are closed.
        $grav['login'] = new class {
            public function isUserAuthorizedForPage($user, PageInterface $page, ?Data $config = null): bool
            {
                return empty($page->header()->access) && !$config->get('parent_acl');
            }
        };

        return $grav;
    }

    private function plugin(Container $grav): FormPlugin
    {
        require_once dirname(__DIR__, 2) . '/form.php';

        $plugin = (new ReflectionClass(FormPlugin::class))->newInstanceWithoutConstructor();
        $this->setProperty($plugin, 'grav', $grav);

        return $plugin;
    }

    /** @param mixed $value */
    private function setProperty(object $object, string $name, $value): void
    {
        $property = new ReflectionProperty($object, $name);
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $property->setValue($object, $value);
    }
}
