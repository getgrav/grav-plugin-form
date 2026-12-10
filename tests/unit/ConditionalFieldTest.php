<?php

use Grav\Common\Config\Config;
use Grav\Common\Data\ValidationException;
use Grav\Common\Grav;
use Grav\Plugin\Form\Form;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

/**
 * The fields of a `conditional` field are only rendered when its condition is true. On submit the
 * same condition decides whether they are validated and kept (getgrav/grav-plugin-form#668).
 */
class ConditionalFieldTest extends TestCase
{
    /** @var Grav|null */
    private $previous;

    protected function setUp(): void
    {
        $property = new ReflectionProperty(Grav::class, 'instance');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $this->previous = $property->getValue();

        // Only what the form's blueprint and the condition need. The condition is rendered with
        // plain Twig, standing in for the sandboxed Twig::processString() the plugin calls.
        $grav = (new ReflectionClass(Grav::class))->newInstanceWithoutConstructor();
        $grav['plugins'] = new class {
            public $formFieldTypes = ['conditional' => ['input@' => false]];
        };
        $grav['twig'] = new class {
            public function processString($string, array $vars = [])
            {
                $twig = new Environment(new ArrayLoader(['t' => $string]));

                return $twig->render('t', $vars);
            }
        };
        $grav['config'] = new Config(['security' => Symfony\Component\Yaml\Yaml::parseFile((getenv('GRAV_ROOT') ?: dirname(__DIR__, 5)) . '/system/config/security.yaml')]);
        $grav['log'] = new class {
            public function warning($message): void
            {
            }
        };
        $grav['language'] = new class {
            public function translate($key)
            {
                return is_array($key) ? reset($key) : $key;
            }
        };
        $property->setValue(null, $grav);
    }

    protected function tearDown(): void
    {
        $property = new ReflectionProperty(Grav::class, 'instance');
        if (PHP_VERSION_ID < 80100) {
            $property->setAccessible(true);
        }
        $property->setValue(null, $this->previous);
    }

    public function testRequiredFieldInFalseConditionalDoesNotBlockSubmit(): void
    {
        $form = $this->submit(['reason' => 'other']);

        self::assertSame(['reason' => 'other'], $form->getData()->toArray());
    }

    public function testValuePostedForFalseConditionalIsDropped(): void
    {
        $form = $this->submit(['reason' => 'other', 'company' => 'Example']);

        self::assertSame(['reason' => 'other'], $form->getData()->toArray());
    }

    public function testRequiredFieldInTrueConditionalIsStillRequired(): void
    {
        $this->expectException(ValidationException::class);

        $this->submit(['reason' => 'company']);
    }

    public function testValueOfTrueConditionalIsKept(): void
    {
        $form = $this->submit(['reason' => 'company', 'company' => 'ACME']);

        self::assertSame(['reason' => 'company', 'company' => 'ACME'], $form->getData()->toArray());
    }

    public function testConditionalInsideFieldsetIsEvaluated(): void
    {
        $fields = ['group' => ['type' => 'fieldset', 'input@' => false, 'fields' => $this->fields()]];
        $form = $this->submit(['reason' => 'other', 'company' => 'Example'], $fields);

        self::assertSame(['reason' => 'other'], $form->getData()->toArray());
    }

    private function fields(): array
    {
        return [
            'reason' => [
                'type' => 'select',
                'options' => ['other' => 'Other', 'company' => 'Company'],
                'validate' => ['required' => true],
            ],
            'company_block' => [
                'type' => 'conditional',
                'condition' => "form.value('reason') == 'company'",
                'fields' => [
                    'company' => ['type' => 'text', 'label' => 'Company', 'validate' => ['required' => true]],
                ],
            ],
        ];
    }

    /**
     * The validation part of Form::post(), after the posted data has been merged.
     */
    private function submit(array $data, ?array $fields = null): Form
    {
        $form = (new ReflectionClass(Form::class))->newInstanceWithoutConstructor();
        $items = new ReflectionProperty(Form::class, 'items');
        $name = new ReflectionProperty(Form::class, 'name');
        if (PHP_VERSION_ID < 80100) {
            $items->setAccessible(true);
            $name->setAccessible(true);
        }
        $items->setValue($form, ['name' => 'condtest', 'fields' => $fields ?? $this->fields()]);
        $name->setValue($form, 'condtest');
        $form->setAllData($data);

        $method = new ReflectionMethod(Form::class, 'ignoreHiddenConditionalFields');
        if (PHP_VERSION_ID < 80100) {
            $method->setAccessible(true);
        }
        $method->invoke($form);

        $form->getData()->validate();
        $form->getData()->filter();

        return $form;
    }
}
