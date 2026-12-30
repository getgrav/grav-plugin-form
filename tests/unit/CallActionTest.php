<?php

use Grav\Framework\Form\Interfaces\FormInterface;
use Grav\Plugin\Form\Form;
use Grav\Plugin\FormPlugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RocketTheme\Toolbox\Event\Event;

/**
 * The `call` process action runs a function or method only when its first parameter is the form.
 */
class CallActionTest extends TestCase
{
    /** @var array */
    public static $calls = [];

    protected function setUp(): void
    {
        self::$calls = [];
    }

    #[DataProvider('handlers')]
    public function testRunsFormHandlers($callable): void
    {
        $this->process($callable);

        self::assertCount(1, self::$calls);
        self::assertInstanceOf(Form::class, self::$calls[0]);
    }

    public static function handlers(): array
    {
        return [
            'untyped $form' => [[CallActionHandlers::class, 'untyped']],
            'typed as the form class' => [[CallActionHandlers::class, 'typedClass']],
            'typed as the form interface' => [[CallActionHandlers::class, 'typedInterface']],
            'method of an object' => [[new CallActionHandlers(), 'fromObject']],
            'closure' => [static function ($anything) {
                CallActionTest::$calls[] = $anything;
            }],
        ];
    }

    #[DataProvider('others')]
    public function testRefusesOtherCallables($callable): void
    {
        try {
            $this->process($callable);
            self::fail('The callable was run.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('Form cannot be processed', $e->getMessage());
        }

        self::assertSame([], self::$calls);
    }

    public static function others(): array
    {
        return [
            'PHP function' => ['gettype'],
            'method without parameters' => [[CallActionHandlers::class, 'nothing']],
            'method that takes something else' => [[CallActionHandlers::class, 'other']],
            'method that takes any object' => [[CallActionHandlers::class, 'anyObject']],
            'method typed as another class' => [[CallActionHandlers::class, 'otherClass']],
            'missing method' => [[CallActionHandlers::class, 'missing']],
        ];
    }

    private function process($callable): void
    {
        require_once dirname(__DIR__, 2) . '/form.php';

        $form = (new ReflectionClass(CallActionForm::class))->newInstanceWithoutConstructor();
        $plugin = (new ReflectionClass(FormPlugin::class))->newInstanceWithoutConstructor();

        $plugin->onFormProcessed(new Event(['form' => $form, 'action' => 'call', 'params' => $callable]));
    }
}

class CallActionForm extends Form
{
    public $fields = [];
}

class CallActionHandlers
{
    public static function untyped($form): void
    {
        CallActionTest::$calls[] = $form;
    }

    public static function typedClass(Form $data): void
    {
        CallActionTest::$calls[] = $data;
    }

    public static function typedInterface(FormInterface $data): void
    {
        CallActionTest::$calls[] = $data;
    }

    public function fromObject($anything): void
    {
        CallActionTest::$calls[] = $anything;
    }

    public static function nothing(): void
    {
        CallActionTest::$calls[] = null;
    }

    public static function other($type): void
    {
        CallActionTest::$calls[] = $type;
    }

    public static function anyObject(object $routes): void
    {
        CallActionTest::$calls[] = $routes;
    }

    public static function otherClass(\ArrayAccess $form): void
    {
        CallActionTest::$calls[] = $form;
    }
}
