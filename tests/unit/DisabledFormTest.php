<?php

use Grav\Common\Config\Config;
use Grav\Plugin\Form\Form;
use Grav\Plugin\FormPlugin;
use PHPUnit\Framework\TestCase;
use Pimple\Container;

/**
 * A form with `disabled: true` is shown read-only, without a nonce or submit button. A POST
 * sent by hand must not run its process actions either.
 */
class DisabledFormTest extends TestCase
{
    public function testDisabledFormIsNotProcessed(): void
    {
        $form = $this->form();
        $form->disable();

        self::assertFalse($this->shouldProcess($form));
    }

    public function testEnabledFormIsProcessed(): void
    {
        self::assertTrue($this->shouldProcess($this->form()));
    }

    private function form(): Form
    {
        $form = (new ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        $this->setProperty($form, 'items', ['name' => 'contact']);
        $form->setUniqueId('');

        return $form;
    }

    private function shouldProcess(Form $form): bool
    {
        require_once dirname(__DIR__, 2) . '/form.php';

        $grav = new Container();
        // A POST that carries a nonce, as any visitor can send.
        $grav['uri'] = new class {
            public function post($key = null)
            {
                return $key === 'form-nonce' ? 'nonce' : null;
            }
        };
        $grav['forms'] = new class($form) {
            private $form;

            public function __construct(Form $form)
            {
                $this->form = $form;
            }

            public function getActiveForm(): Form
            {
                return $this->form;
            }
        };

        $plugin = (new ReflectionClass(FormPlugin::class))->newInstanceWithoutConstructor();
        $this->setProperty($plugin, 'grav', $grav);
        $this->setProperty($plugin, 'config', new Config([]));

        $method = new ReflectionMethod($plugin, 'shouldProcessForm');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }

        return $method->invoke($plugin);
    }

    private function setProperty($object, string $property, $value): void
    {
        $reflection = new ReflectionProperty($object, $property);
        if (PHP_VERSION_ID < 80100) {
            $reflection->setAccessible(true);
        }
        $reflection->setValue($object, $value);
    }
}
