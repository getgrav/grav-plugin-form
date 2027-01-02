<?php

namespace Grav\Plugin;

use Composer\Autoload\ClassLoader;
use DateTime;
use Doctrine\Common\Cache\Cache;
use Exception;
use Grav\Common\Data\Data;
use Grav\Common\Data\ValidationException;
use Grav\Common\Filesystem\Folder;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Page\Pages;
use Grav\Common\Page\Types;
use Grav\Common\Plugin;
use Grav\Common\Twig\Twig;
use Grav\Common\Utils;
use Grav\Common\Uri;
use Grav\Common\Yaml;
use Grav\Framework\Form\Interfaces\FormInterface;
use Grav\Framework\Psr7\Response;
use Grav\Framework\Route\Route;
use Grav\Plugin\Form\Captcha\BasicCaptcha;
use Grav\Plugin\Form\Captcha\CaptchaManager;
use Grav\Plugin\Form\Form;
use Grav\Plugin\Form\Forms;
use Grav\Plugin\Form\TwigExtension;
use RecursiveArrayIterator;
use RecursiveIteratorIterator;
use ReflectionFunction;
use ReflectionMethod;
use ReflectionNamedType;
use RocketTheme\Toolbox\File\JsonFile;
use RocketTheme\Toolbox\File\YamlFile;
use RocketTheme\Toolbox\File\File;
use RocketTheme\Toolbox\Event\Event;
use Thunder\Shortcode\Shortcode\ShortcodeInterface;
use RuntimeException;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Twig\Extension\CoreExtension;
use Twig\TwigFunction;
use function count;
use function function_exists;
use function is_array;
use function is_string;
use function sprintf;

/**
 * Class FormPlugin
 * @package Grav\Plugin
 */
class FormPlugin extends Plugin
{
    /** @var array */
    public $features = [
        'blueprints' => 1000
    ];

    /** @var Form */
    protected $form;
    /** @var array[]|FormInterface[] */
    protected $forms = [];
    /** @var string|null The cache id the forms were last saved under */
    protected $forms_cache_id;
    /** @var FormInterface[] */
    protected $active_forms = [];
    /** @var list<PageInterface> pages whose [form] placeholders wait for Twig to be ready */
    protected $pending_form_shortcodes = [];
    /** @var bool */
    protected $twig_site_ready = false;
    /** @var array */
    protected $json_response = [];
    /** @var PageInterface|null the page this request was given, before any form action changes it */
    protected $request_page;


    /**
     * @return bool
     */
    public static function checkRequirements(): bool
    {
        return version_compare(GRAV_VERSION, '1.7', '>');
    }

    /**
     * @return array
     */
    public static function getSubscribedEvents()
    {
        if (!static::checkRequirements()) {
            return [];
        }

        return [
            'onPluginsInitialized' => ['onPluginsInitialized', 0],
            'onTwigExtensions' => ['onTwigExtensions', 0],
            'onTwigTemplatePaths' => ['onTwigTemplatePaths', 0],
            // Register the `form` page template unconditionally. This must NOT be
            // gated behind isAdmin(): under Admin Next the admin context (the API
            // plugin's AdminProxy) isn't established until route dispatch, long
            // after onPluginsInitialized runs — so an isAdmin() check here would be
            // false and the template would never appear in the page-type list.
            // The handler is context-free (just registers a type), so it is safe
            // to subscribe in every context; the event only fires from getTypes().
            'onGetPageTemplates' => ['onGetPageTemplates', 0],
            'onBuildTwigSandboxPolicy' => ['onBuildTwigSandboxPolicy', 0],
        ];
    }

    /**
     * Allow the Form object's safe, read-only value accessors under the Twig
     * content sandbox.
     *
     * Form `process.redirect` and `process.message` strings are rendered with
     * the sandboxed Twig::processString(), and a form's front matter is
     * editor-reachable (expert mode), so the sandbox must stay on. But a
     * redirect like `?x={{ form.value.email }}` needs to read the submitted
     * values, and `Form` is not a class the base sandbox allow-lists, so the
     * expression was throwing and soft-failing to the raw string (#4207,
     * regression from the content-sandbox hardening). We register only the
     * value getters — the data the submitter already controls — not the whole
     * object.
     *
     * @param Event $event
     * @return void
     */
    public function onBuildTwigSandboxPolicy(Event $event): void
    {
        $methods = $event['methods'];
        $methods[] = ['class' => Form::class, 'methods' => 'value, getValue, getValues, data'];
        $event['methods'] = $methods;
    }

    /**
     * @return ClassLoader
     */
    public function autoload()
    {
        return require __DIR__.'/vendor/autoload.php';
    }

    /**
     * Initialize forms from cache if possible
     *
     * @return void
     */
    public function onPluginsInitialized(): void
    {
        // Backwards compatibility for plugins that use forms.
        class_alias(Form::class, 'Grav\Plugin\Form');

        $this->grav['forms'] = function () {
            $forms = new Forms();
            $event = new Event(['forms' => $forms]);

            $this->grav->fireEvent('onFormRegisterTypes', $event);

            return $forms;
        };

        // Initialize the captcha manager
        CaptchaManager::initialize();

        /** @var Uri $uri */
        $uri = $this->grav['uri'];

        // Refresh Nonce Logic - Run early to catch both frontend and admin
        // Uri::param() returns false when missing, so use fallback even on falsey values.
        $task = $uri->param('task') ?: $uri->query('task') ?: ($_REQUEST['task'] ?? null);
        if ($task === 'get-nonce') {
            $action = $uri->param('action') ?: $uri->query('action') ?: ($_REQUEST['action'] ?? 'form');
            $nonce = Utils::getNonce($action);
            $response = new Response(200, ['Content-Type' => 'application/json'], json_encode(['nonce' => $nonce]));

            $this->grav->close($response);
        }

        if ($this->isAdmin()) {
            $this->enable([
                'onPageInitialized' => ['onPageInitialized', 0],
            ]);
            return;
        }

        // Mini Keep-Alive Logic
        if ($task === 'keep-alive') {
            $response = new Response(200);

            $this->grav->close($response);
        }

        $this->processBasicCaptchaImage($uri);
        $this->processCapRoutes($uri);

        $this->enable([
            'onPageProcessed' => ['onPageProcessed', 0],
            'onPagesInitialized' => ['onPagesInitialized', 0],
            'onPageInitialized' => ['onPageInitialized', 0],
            'onTwigInitialized' => ['onTwigInitialized', 0],
            'onTwigPageVariables' => ['onTwigVariables', 0],
            'onTwigSiteVariables' => [['onTwigVariables', 0], ['renderPendingFormShortcodes', -1000]],
            'onFormValidationProcessed' => ['onFormValidationProcessed', 0],
            'onShortcodeHandlers' => ['onShortcodeHandlers', 0],
            'onPageContent' => ['renderFormShortcodes', 0],
        ]);


    }

    /**
     * The `[form]` shortcode (Shortcode Core): `[form /]` for the page's own form,
     * `[form name="contact" /]` (or `[form]contact[/form]`) for a named one, and
     * `route="/forms/contact"` for a form defined on another page. `class` wraps
     * the form in a box with those classes.
     *
     * Page content is cached, and a form can't be: it carries the visitor's
     * session nonce, and its fields, captcha and XHR submit add their own
     * JavaScript and CSS. So the shortcode only leaves a placeholder in the
     * content, and renderFormShortcodes() puts the live form in its place on
     * every request, after the content has come out of the cache.
     */
    public function onShortcodeHandlers(Event $event): void
    {
        $this->grav['shortcode']->getHandlers()->add('form', static function (ShortcodeInterface $sc) {
            // The name can also be given as `form`, or between the tags:
            // [form]contact[/form], the same as the Forms Pro shortcode.
            $name = (string) ($sc->getParameter('name') ?? $sc->getParameter('form') ?? strip_tags((string) $sc->getContent()));
            $args = array_filter([
                'name' => trim($name),
                'route' => trim((string) $sc->getParameter('route', '')),
                'class' => trim((string) preg_replace('/[^A-Za-z0-9_\- ]/', '', (string) $sc->getParameter('class', ''))),
            ], static function ($value) {
                return $value !== '';
            });

            return '<!--grav-form:' . base64_encode((string) json_encode($args)) . '-->';
        });
    }

    /**
     * Replace the `[form]` placeholders in a page's content with the live forms.
     *
     * `onPageContent` fires after the page-content cache is read or written, so
     * this changes the copy for this request only. When something reads the
     * content before Twig has its site variables, the page waits for
     * renderPendingFormShortcodes().
     */
    public function renderFormShortcodes(Event $event): void
    {
        $page = $event['page'] ?? null;
        if (!$page instanceof PageInterface || !method_exists($page, 'getRawContent') || !method_exists($page, 'setRawContent')) {
            return;
        }
        if (!str_contains((string) $page->getRawContent(), '<!--grav-form:')) {
            return;
        }

        if (!$this->twig_site_ready) {
            $this->pending_form_shortcodes[] = $page;

            return;
        }

        $this->replaceFormShortcodes($page);
    }

    public function renderPendingFormShortcodes(): void
    {
        $this->twig_site_ready = true;
        $pending = $this->pending_form_shortcodes;
        $this->pending_form_shortcodes = [];
        foreach ($pending as $page) {
            $this->replaceFormShortcodes($page);
        }
    }

    protected function replaceFormShortcodes(PageInterface $page): void
    {
        $html = (string) $page->getRawContent();
        $twig = $this->grav['twig'];

        // Standard shortcodes run after Markdown, so one on its own line comes
        // wrapped in a paragraph, which can't hold a form.
        $replaced = preg_replace_callback(
            '~(<p>\s*)?<!--grav-form:([A-Za-z0-9+/=]*)-->(\s*</p>)?~',
            function (array $match) use ($page, $twig): string {
                $args = json_decode((string) base64_decode($match[2], true), true);
                $form = $this->formForShortcode(is_array($args) ? $args : [], $page);
                $html = $form ? $twig->processTemplate('forms/form.html.twig', ['form' => $form, 'page' => $page]) : '';
                $class = is_array($args) && is_string($args['class'] ?? null) ? $args['class'] : '';
                if ($html !== '' && $class !== '') {
                    $html = '<div class="' . htmlspecialchars($class, ENT_QUOTES) . '">' . $html . '</div>';
                }

                $open = $match[1] ?? '';
                $close = $match[3] ?? '';
                if ($open !== '' && $close !== '') {
                    return $html;
                }

                return $open . $html . $close;
            },
            $html
        );

        if (is_string($replaced) && $replaced !== $html) {
            $page->setRawContent($replaced);
        }
    }

    /**
     * The form a `[form]` shortcode names: with a route, that page's form;
     * otherwise the page's own form (by name, or its first one), then a form of
     * that name on any page the visitor may open.
     *
     * @param array<string, mixed> $args
     */
    protected function formForShortcode(array $args, PageInterface $page): ?FormInterface
    {
        $name = is_string($args['name'] ?? null) ? $args['name'] : '';
        $route = is_string($args['route'] ?? null) ? $args['route'] : '';

        if ($route !== '') {
            $target = $this->grav['pages']->find($route);
            if (!$target instanceof PageInterface || !$this->isPageAccessible($target)) {
                return null;
            }

            return $this->submittedForm($this->getForm(['name' => $name, 'route' => $target->route()]));
        }

        $form = $this->getForm(['name' => $name, 'route' => $page->route()]);
        if ($form === null && $name !== '') {
            $form = $this->getForm($name);
        }

        return $this->submittedForm($form);
    }

    /**
     * The form that was just submitted, when it is the one a `[form]` shortcode
     * shows. getForm() hands back the page's own copy, which knows nothing of
     * the submission, so without this the success message and the errors of a
     * submitted shortcode form were never shown.
     */
    protected function submittedForm(?FormInterface $form): ?FormInterface
    {
        /** @var Forms $forms */
        $forms = $this->grav['forms'];
        $active = $forms->getActiveForm();
        if (!$form || !$active || $active === $form || $active->getName() !== $form->getName()) {
            return $form;
        }

        try {
            $samePage = $active->getPage()->route() === $form->getPage()->route();
        } catch (\Throwable $e) {
            $samePage = false;
        }

        return $samePage ? $active : $form;
    }

    /**
     * @param  Event  $event
     * @return void
     */
    public function onGetPageTemplates(Event $event): void
    {
        /** @var Types $types */
        $types = $event->types;
        $types->register('form');
    }

    /**
     * Process forms after page header processing, but before caching
     *
     * @param  Event  $event
     * @return void
     */
    public function onPageProcessed(Event $event): void
    {
        /** @var PageInterface $page */
        $page = $event['page'];

        $forms = $page->getForms();
        if (!$forms) {
            return;
        }

        // Force never_cache_twig if modular form (recursively up)
        $current = $page;
        while ($current && $current->modularTwig()) {
            $header = $current->header();
            $header->never_cache_twig = true;

            $current = $current->parent();
        }
        $parent = $current && $current !== $page ? $current : null;

        // If the form was in the modular page, we need to add the form into the parent page as well.
        if ($parent) {
            $parent->addForms($forms);
        }

        // Store the page forms in the forms instance
        foreach ($forms as $name => $form) {
            if ($parent) {
                $this->addFormDefinition($parent, $name, $form);
            }

            $this->addFormDefinition($page, $name, $form);
        }
    }

    /**
     * Initialize all the forms
     *
     * @return void
     */
    public function onPagesInitialized(): void
    {
        $this->loadCachedForms();

        // A pages rebuild fires onPageProcessed, and so saves the forms, before it sets its final cache
        // id. Save them again under that id, or the next request misses them and forms from other pages,
        // such as a signup form included in the footer, are unknown until the cache is cleared again.
        if ($this->forms && $this->forms_cache_id !== null && $this->forms_cache_id !== $this->getFormCacheId()) {
            $this->saveCachedForms();
        }
    }

    /**
     * Catches form processing if user posts the form.
     *
     * @return void
     */
    public function onPageInitialized(): void
    {
        $submitted = false;
        $this->json_response = [];

        /** @var PageInterface $page */
        $page = $this->grav['page'];
        $this->request_page = $page;

        // DEPRECATED: This should no longer ever happen
        if (!$this->forms) {
            $this->onPageProcessed(new Event(['page' => $page]));
        }

        // Enable form events if there's a POST
        if ($this->shouldProcessForm()) {
            $this->enable([
                'onFormProcessed' => ['onFormProcessed', 0],
                'onFormValidationError' => ['onFormValidationError', 0],
                'onFormFieldTypes' => ['onFormFieldTypes', 0],
            ]);

            /** @var Uri $uri */
            $uri = $this->grav['uri'];

            /** @var Forms $forms */
            $forms = $this->grav['forms'];

            $form = $forms->getActiveForm();
            if ($form instanceof Form) {
                // Post the form
                $isJson = $uri->extension() === 'json';
                $task = (string) ($uri->post('task') ?? $uri->param('task'));

                if ($isJson) {
                    if ($task === 'store-state') {
                        $this->json_response = $form->storeState();
                    } elseif ($task === 'clear-state') {
                        $this->json_response = $form->clearState();
                    } elseif ($task === 'file-remove' || $uri->post('__form-file-remover__')) {
                        $this->json_response = $form->filesSessionRemove();
                    } elseif ($task === 'file-upload' || $uri->post('__form-file-uploader__')) {
                        $this->json_response = $form->uploadFiles();
                    }
                }

                if (empty($this->json_response)) {
                    if ($task === 'clear-state') {
                        $form->getFlash()->delete();
                        $redirect = $form->getBlueprint()->get('form/clear_redirect_url') ?? $page->route();
                        $this->grav->redirect($redirect, 303);
                    } else {
                        $form->post();
                        $submitted = true;
                    }
                }

                // Return JSON if we're not in form template.
                if ($this->json_response && $page->template() !== 'form') {
                    $status = $this->json_response['status'] ?? null;

                    $response = new Response(
                        $status !== 'error' ? 200 : 400,
                        ['Content-Type' => 'application/json'],
                        json_encode($this->json_response, JSON_THROW_ON_ERROR)
                    );

                    $this->grav->close($response);
                }
            }

            // Clear flash objects for previously uploaded files
            // whenever the user switches page / reloads
            // ignoring any JSON / extension call
            if (!$submitted && null === $uri->extension()) {
                // Discard any previously uploaded files session.
                // and if there were any uploaded file, remove them from the filesystem
                if ($flash = $this->grav['session']->getFlashObject('files-upload')) {
                    $flash = new RecursiveIteratorIterator(new RecursiveArrayIterator($flash));
                    foreach ($flash as $key => $value) {
                        if ($key !== 'tmp_name') {
                            continue;
                        }
                        @unlink($value);
                    }
                }
            }
        } else {
            // There is no active form to be posted.
            // Check all the forms for the current page; we are looking for forms with remember state turned on with random unique id.

            /** @var Forms $forms */
            $forms = $this->grav['forms'];

            $lang = $this->grav['language']->getLanguage();

            /** @var Route $route */
            $route = $this->grav['route'];
            $pageForms = $this->forms[$lang][$route->getRoute()] ?? [];

            /**
             * @var string $name
             * @var array|FormInterface $form
             */
            foreach ($pageForms as $name => $form) {
                if (is_array($form)) {
                    $form = $this->createForm($page, $name, $form);
                }
                if (!$form instanceof FormInterface) {
                    continue;
                }

                if ($form->get('remember_redirect')) {
                    // Found one; we need to check if unique id is set.
                    $formParam = $form->get('uniqueid_param', 'fid');
                    $uniqueId = $route->getGravParam($formParam);

                    // A NUL byte would reach the form flash path (PHP 8.6 throws a ValueError), so treat it as no id.
                    if ($uniqueId && preg_match('/[a-z\d]+/', (string) $uniqueId) && strpos((string) $uniqueId, "\0") === false) {
                        // URL contains unique id, initialize the current form.
                        $form->setUniqueId($uniqueId);
                        $form->initialize();

                        $forms->setActiveForm($form);

                        break;
                    }

                    // Append unique id to the URL and redirect.
                    $route = $route->withGravParam($formParam, $form->getUniqueId());
                    $page->redirect($route->toString());

                    // TODO: Do we want to add support for multiple forms with remembered state?
                    break;
                }
            }
        }
    }

    /**
     * Add simple `forms()` Twig function
     *
     * @return void
     */
    public function onTwigInitialized(): void
    {
        $this->grav['twig']->twig()->addFunction(
            new TwigFunction('forms', [$this, 'getForm'])
        );

        // Register yaml escaper for Twig
        $twig = $this->grav['twig'];
        if (method_exists($twig, 'setEscaper')) {
            // Grav 1.8.0-beta.29+ has setEscaper() helper
            $twig->setEscaper('yaml', function ($twig, $string, $charset) {
                return Yaml::dump($string);
            });
        } elseif (class_exists('Twig\Runtime\EscaperRuntime')) {
            // Grav 1.8.0-beta.1 to .28 with Twig 3.x (no helper yet)
            $twig->twig()->getRuntime('Twig\Runtime\EscaperRuntime')->setEscaper(
                'yaml',
                function ($string, $charset) {
                    return Yaml::dump($string);
                }
            );
        } else {
            // Grav 1.7 with Twig 1.x
            $twig->twig()->getExtension(CoreExtension::class)->setEscaper(
                'yaml',
                function ($twig, $string, $charset) {
                    return Yaml::dump($string);
                }
            );
        }

    }

    /**
     * @return void
     */
    public function onTwigExtensions(): void
    {
        $twig = $this->grav['twig']->twig;
        $twig->addExtension(new TwigExtension());
        // Cap field: the form's own endpoint segment and its signed render stamp.
        $twig->addFunction(new TwigFunction('cap_scope', function ($formName) {
            return \Grav\Plugin\Form\Captcha\CapGuard::scopeSegment((string)$formName);
        }));
        // Version suffix for the Cap widget files, so browsers fetch a new widget after an update
        // instead of running a cached one the server no longer matches.
        $twig->addFunction(new TwigFunction('cap_asset_version', function () {
            static $version = null;
            if ($version === null) {
                $widget = trim((string)@file_get_contents(__DIR__ . '/assets/captcha/cap/VERSION'));
                $plugin = (string)$this->getBlueprint()->get('version');
                $version = rawurlencode(trim($widget . '-' . $plugin, '-'));
            }
            return $version;
        }));
        $twig->addFunction(new TwigFunction('cap_stamp', function ($formName) {
            return \Grav\Plugin\Form\Captcha\CapGuard::stamp((string)$formName);
        }));

        $twig->addFunction(new TwigFunction('captcha_template_exists', function ($template) use ($twig) {
            return $twig->getLoader()->exists($template);
        }));

        // Add function to store basic captcha configuration in session
        $twig->addFunction(new TwigFunction('store_basic_captcha_config', function ($fieldId, $config) {
            $session = $this->grav['session'];
            $sessionKey = "basic_captcha_config_{$fieldId}";
            $session->{$sessionKey} = $config;
            return true;
        }));
    }

    /**
     * Add current directory to twig lookup paths.
     *
     * @return void
     */
    public function onTwigTemplatePaths(): void
    {
        $this->grav['twig']->twig_paths[] = __DIR__.'/templates';
    }

    /**
     * Make form accessible from twig.
     *
     * @param  Event|null  $event
     * @return void
     */
    public function onTwigVariables(?Event $event = null): void
    {
        if ($event && isset($event['page'])) {
            $page = $event['page'];
        } else {
            $page = $this->grav['page'];
        }

        $twig = $this->grav['twig'];

        if (!isset($twig->twig_vars['form'])) {
            $twig->twig_vars['form'] = $this->form($page);
        }

        if ($this->config->get('plugins.form.built_in_css')) {
            $this->grav['assets']->addCss('plugin://form/assets/form-styles.css');
        }
        if ($this->config->get('plugins.form.refresh_nonce')) {
            $timeout = (int)$this->config->get('system.session.timeout', 1800);
            // Nonce lifetime is ~12h (current + previous tick); cap refresh window to that.
            $effectiveTimeout = min($timeout, 43200);
            // Refresh close to expiry: 10% lead time, capped between 5s and 60s.
            $leadTime = min(60, max(5, (int)round($effectiveTimeout * 0.10)));
            $intervalSeconds = max(1, $effectiveTimeout - $leadTime);
            $interval = $intervalSeconds * 1000;

            $this->grav['assets']->addInlineJs("window.GravForm = window.GravForm || {}; window.GravForm.refresh_nonce_interval = $interval;", ['group' => 'bottom', 'position' => 'before']);
            $this->grav['assets']->addJs('plugin://form/assets/form-nonce-refresh.js', ['group' => 'bottom', 'defer' => true]);
        }
        $twig->twig_vars['form_max_filesize'] = Form::getMaxFilesize();
        $twig->twig_vars['form_json_response'] = $this->json_response;
    }

    /**
     * Handle form processing instructions.
     *
     * @param  Event  $event
     * @return void
     * @throws Exception
     * @throws TransportExceptionInterface
     */
    public function onFormProcessed(Event $event): void
    {
        /** @var Form $form */
        $form = $event['form'];
        $action = $event['action'];
        $params = $event['params'];

        $this->process($form);

        switch ($action) {
            case 'basic-captcha':
            case 'turnstile':
            case 'cap':
            case 'captcha':
                // Convert boolean params to array if needed
                $captcha_params = is_array($params) ? $params : [];

                // Use the captcha manager to validate
                $validated = CaptchaManager::validateCaptcha($form, $captcha_params, $action);
                if (!$validated) {
                    $event->stopPropagation();
                }
                break;

            case 'timestamp':
                $label = $params['label'] ?? 'Timestamp';
                $format = $params['format'] ?? 'Y-m-d H:i:s';
                $blueprint = $form->getBlueprint();
                $blueprint->set('form/fields/timestamp',
                    ['name' => 'timestamp', 'label' => $label, 'type' => 'hidden']);
                $now = new DateTime('now');
                $date_string = $now->format($format);
                $form->setFields($blueprint->fields());
                $form->setData('timestamp', $date_string);
                break;
            case 'ip':
                $label = $params['label'] ?? 'User IP';
                $blueprint = $form->getBlueprint();
                $blueprint->set('form/fields/ip', ['name' => 'ip', 'label' => $label, 'type' => 'hidden']);
                $form->setFields($blueprint->fields());
                $form->setData('ip', Uri::ip());
                break;
            case 'message':
                $translated_string = $this->grav['language']->translate($params);
                $vars = array(
                    'form' => $form
                );

                /** @var Twig $twig */
                $twig = $this->grav['twig'];
                $processed_string = $twig->processString($translated_string, $vars);

                $form->message = $processed_string;
                break;
            case 'redirect':
                $this->grav['session']->setFlashObject('form', $form);
                $template = ((string) $params);
                $vars = array(
                    'form' => $form
                );
                /** @var Twig $twig */
                $twig = $this->grav['twig'];
                $url = $twig->processString($template, $vars);

                // The redirect target is authored by the site, but the values it interpolates are
                // submitted by the visitor. Only honor an off-site jump where the site asked for one:
                // the authored template was already external, or the rendered URL still points here.
                // Anything else means the off-site part arrived in form data.
                if (Uri::isExternal($url) && !Uri::isExternal($template) && !$this->isSameHost($url)) {
                    $this->grav['log']->warning(sprintf('plugin.form: blocked off-site redirect to "%s" coming from form data (redirect: "%s")', $url, $template));
                    $url = $this->getCurrentPageRoute();
                }

                $message = $form->message;
                if ($message) {
                    $this->grav['messages']->add($form->message, 'success');
                }

                $this->grav->redirect($url);
                break;
            case 'reset':
                if (Utils::isPositive($params)) {
                    $message = $form->message;
                    $form->reset();
                    $form->message = $message;
                }
                break;
            case 'display':
                $route = (string) $params;
                if (!$route || $route[0] !== '/') {
                    /** @var Uri $uri */
                    $uri = $this->grav['uri'];
                    $route = rtrim((string) $uri->route(), '/').'/'.($route ?: '');
                }

                /** @var Twig $twig */
                $twig = $this->grav['twig'];
                $twig->twig_vars['form'] = $form;

                /** @var Pages $pages */
                $pages = $this->grav['pages'];
                $page = $pages->dispatch($route, true);

                if (!$page) {
                    throw new RuntimeException('Display page not found. Please check the page exists.', 400);
                }

                // Send a visitor who can't open the page to its URL instead, once the remaining actions
                // have run, so they get the same answer as from a direct visit.
                // A module follows the page that holds it.
                $holder = $page->isModule() ? $page->parent() : null;
                if (!$this->isPageAccessible($page) || ($holder && !$this->isPageAccessible($holder))) {
                    $page = $holder ?? $page;
                    $event['redirect'] = $page->url(true);
                    $event['redirect_code'] = 303;
                    break;
                }

                unset($this->grav['page']);
                $this->grav['page'] = $page;
                break;
            case 'remember':
                foreach ($params as $remember_field) {
                    $field_cookie = 'forms-'.$form['name'].'-'.$remember_field;
                    setcookie($field_cookie, (string) $form->value($remember_field), time() + 60 * 60 * 24 * 60);
                }
                break;
            case 'upload':
                if ($params !== false) {
                    $form->copyFiles();
                }
                break;
            case 'save':
                $prefix = $params['fileprefix'] ?? '';
                $format = $params['dateformat'] ?? 'Ymd-His-u';
                $raw_format = (bool) ($params['dateraw'] ?? false);
                $postfix = $params['filepostfix'] ?? '';
                $ext = !empty($params['extension']) ? '.'.trim((string) $params['extension'], '.') : '.txt';
                $filename = $params['filename'] ?? '';
                $folder = !empty($params['folder']) ? $params['folder'] : $form->getName();
                $operation = $params['operation'] ?? 'create';

                // Reject path traversal in the folder parameter (folder is never run through checkFilename).
                if (str_contains($folder, '..') || str_contains($folder, "\0")) {
                    throw new RuntimeException(sprintf('Form save: Invalid folder path: %s', $folder));
                }

                if (!$filename) {
                    if ($operation === 'add') {
                        throw new RuntimeException('Form save: \'operation: add\' is only supported with a static filename');
                    }

                    $filename = $prefix.$this->udate($format, $raw_format).$postfix.$ext;
                }

                // Handle bad filenames.
                if (!Utils::checkFilename($filename)) {
                    throw new RuntimeException(sprintf('Form save: File with extension not allowed: %s', $filename));
                }

                /** @var Twig $twig */
                $twig = $this->grav['twig'];
                $vars = [
                    'form' => $form
                ];

                // Process with Twig
                $filename = $twig->processString($filename, $vars);

                // Re-validate the rendered filename: checkFilename() above ran on the raw template, but Twig may
                // expand submitted form values into traversal sequences or dangerous extensions.
                if (!Utils::checkFilename($filename)) {
                    throw new RuntimeException(sprintf('Form save: Invalid rendered filename: %s', $filename));
                }

                $locator = $this->grav['locator'];
                $path = $locator->findResource('user-data://', true);
                $dir = $path.DS.$folder;
                $fullFileName = $dir.DS.$filename;

                // Final containment check: the resolved target must stay within user-data://. The target dir may
                // not exist yet on first save, so resolve the nearest existing ancestor instead of $dir itself.
                // Separators are normalized to '/' throughout: the locator emits '/'-style paths while DS and
                // realpath() use '\' on Windows, so $dir is mixed-separator. realpath() on a mixed-separator path
                // is unreliable on Windows, and a mismatched separator would break the prefix compare (#637).
                $normalize = static function ($p) {
                    return is_string($p) ? str_replace('\\', '/', $p) : $p;
                };
                $dataRoot = $normalize(realpath($path));
                $ancestor = $normalize($dir);
                while ($ancestor && !file_exists($ancestor) && dirname($ancestor) !== $ancestor) {
                    $ancestor = dirname($ancestor);
                }
                $realAncestor = $ancestor ? $normalize(realpath($ancestor)) : false;
                if ($dataRoot === false || $realAncestor === false
                    || ($realAncestor !== $dataRoot && !str_starts_with($realAncestor, $dataRoot.'/'))) {
                    throw new RuntimeException('Form save: Resolved path escapes the data directory.');
                }

                if (!empty($params['raw']) || !empty($params['template'])) {
                    // Save data as it comes from the form.
                    if ($operation === 'add') {
                        throw new RuntimeException('Form save: \'operation: add\' is not supported for raw files');
                    }
                    switch ($ext) {
                        case '.yaml':
                            $file = YamlFile::instance($fullFileName);
                            break;
                        case '.json':
                            $file = JsonFile::instance($fullFileName);
                            break;
                        default:
                            throw new RuntimeException('Form save: Unsupported RAW file format, please use either yaml or json');
                    }

                    $content = $form->getData();
                    $data = [
                        '_data_type' => 'form',
                        'template' => !empty($params['template']) ? $params['template'] : null,
                        'name' => $form->getName(),
                        'timestamp' => date('Y-m-d H:i:s'),
                        'content' => $content ? $content->toArray() : []
                    ];

                    $file->lock();
                    $form->copyFiles();
                    $file->save(array_filter($data));
                    break;
                }

                $file = File::instance($fullFileName);
                $file->lock();
                $form->copyFiles();

                if ($operation === 'create') {
                    $body = $twig->processString($params['body'] ?? '{% include "forms/data.save.txt.twig" %}', $vars);
                    $file->save($body);
                } elseif ($operation === 'add') {
                    if (!empty($params['body'])) {
                        // use body similar to 'create' action and append to file as a log
                        $body = $twig->processString($params['body'], $vars);

                        // create folder if it doesn't exist
                        if (!file_exists($dir)) {
                            Folder::create($dir);
                        }

                        // append data to existing file
                        $file->unlock();
                        file_put_contents($fullFileName, $body, FILE_APPEND | LOCK_EX);
                    } else {
                        // serialize YAML out to file for easier parsing as data sets
                        $vars = $vars['form']->value();

                        foreach ($form->fields as $field) {
                            if (!empty($field['process']['ignore'])) {
                                unset($vars[$field['name']]);
                            }
                        }

                        if (file_exists($fullFileName)) {
                            $data = Yaml::parse($file->content());
                            if (count($data) > 0) {
                                array_unshift($data, $vars);
                            } else {
                                $data[] = $vars;
                            }
                        } else {
                            $data[] = $vars;
                        }

                        $file->save(Yaml::dump($data));
                    }
                }
                break;
            case 'call':
                $callable = $params;

                if (is_array($callable) && !method_exists($callable[0], $callable[1])) {
                    throw new RuntimeException('Form cannot be processed (method does not exist)');
                }
                if (is_string($callable) && !function_exists($callable)) {
                    throw new RuntimeException('Form cannot be processed (function does not exist)');
                }
                if (!$this->isFormHandler($callable)) {
                    throw new RuntimeException('Form cannot be processed (the first parameter of the called function or method must be the form: name it $form or type it as FormInterface)');
                }

                $callable($form);
                break;
        }
    }

    /**
     * Whether the callable of a `call` action is written to handle a form.
     *
     * A form definition names the callable as text, so only functions and methods that take the form as
     * their first parameter are run: it is typed as the form class or interface, or it is called `$form`.
     * A closure or an object's method can only come from PHP code and is used as it is.
     *
     * @param mixed $callable
     * @return bool
     */
    protected function isFormHandler($callable): bool
    {
        if (is_string($callable)) {
            $function = new ReflectionFunction($callable);
        } elseif (is_array($callable) && is_string($callable[0])) {
            $function = new ReflectionMethod($callable[0], $callable[1]);
        } else {
            return true;
        }

        $parameter = $function->getParameters()[0] ?? null;
        if (null === $parameter) {
            return false;
        }

        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            return is_a($type->getName(), FormInterface::class, true);
        }

        return $parameter->getName() === 'form';
    }

    /**
     * Custom field logic can go in here
     *
     * @param  Event  $event
     * @return void
     */
    public function onFormValidationProcessed(Event $event): void
    {
        // special check for honeypot field
        foreach ($event['form']->fields() as $field) {
            if ($field['type'] === 'honeypot' && !empty($event['form']->value($field['name']))) {
                throw new ValidationException('Are you a bot?');
            }
        }
    }

    /**
     * Handle form validation error
     *
     * @param  Event  $event  An event object
     * @return void
     * @throws Exception
     */
    public function onFormValidationError(Event $event): void
    {
        /** @var FormInterface $form */
        $form = $event['form'];
        if (isset($event['message'])) {
            $form->status = 'error';
            $form->message = $event['message'];
            $form->messages = $event['messages'];
        }

        // Refresh prevention records the form's unique id before validation runs (see shouldProcessForm).
        // A failed submission must not consume that id, otherwise the user can't correct the mistake
        // (e.g. a mistyped captcha) and resubmit the same form. Release it here so the corrected
        // resubmission is allowed; a successful submission keeps the id recorded and still blocks refreshes.
        $uniqueId = $form->getUniqueId();
        if ($uniqueId && ($this->grav['session']->unique_form_id ?? null) === $uniqueId) {
            $this->grav['session']->unique_form_id = null;
        }

        /** @var Twig $twig */
        $twig = $this->grav['twig'];
        $twig->twig_vars['form'] = $form;

        // Go back to the page of this request, as a `display` action may have changed it. This is not
        // looked up by route: another plugin may have chosen a different page for it, such as the login page.
        if ($this->request_page) {
            unset($this->grav['page']);
            $this->grav['page'] = $this->request_page;
        }

        $event->stopPropagation();
    }

    /**
     * Add a form definition to the forms plugin
     *
     * @param  PageInterface  $page
     * @return void
     */
    public function addFormDefinition(PageInterface $page, string $name, array $form): void
    {
        $route = ($page->home() ? '/' : $page->route()) ?? '/';
        $lang = $this->grav['language']->getLanguage();

        $known = isset($this->forms[$lang][$route][$name]);
        if (!$known) {
            $form['_page_routable'] = !$page->isModule();
            $this->forms[$lang][$route][$name] = $form;
        }

        // The pages can be built more than once in a request, each time under their own cache id: the
        // sitemap builds them for every language. A form known from the first build has to be saved for
        // the later ones too, or the requests that load those pages from the cache never see it.
        if (!$known || $this->forms_cache_id !== $this->getFormCacheId()) {
            $this->saveCachedForms();
        }
    }

    /**
     * Add a form to the forms plugin
     *
     * @param  string|null  $route
     * @param  FormInterface|null  $form
     * @return void
     */
    public function addForm(?string $route, ?FormInterface $form): void
    {
        if (null === $form) {
            return;
        }

        $lang = $this->grav['language']->getLanguage();
        $name = $form->getName();
        // PHP 8.5 deprecates null as an array offset; it has always meant '' here.
        $route = $route ?? '';

        if (!isset($this->forms[$lang][$route][$name])) {
            $form['_page_routable'] = true;

            $this->forms[$lang][$route][$name] = $form;
            $this->saveCachedForms();
        }
    }

    /**
     * function to get a specific form
     *
     * @param  string|array|null  $data  Optional form name or ['name' => $name, 'route' => $route]
     * @return FormInterface|null
     */
    public function getForm($data = null): ?FormInterface
    {
        /** @var Pages $pages */
        $pages = $this->grav['pages'];
        $lang = $this->grav['language']->getLanguage();

        // Handle parameters.
        if (is_array($data)) {
            $name = (string) ($data['name'] ?? '');
            $route = (string) ($data['route'] ?? '');
        } elseif (is_string($data)) {
            $name = $data;
            $route = '';
        } else {
            $name = '';
            $route = '';
        }

        // Return always the same form instance.
        $form = $this->active_forms[$route][$name] ?? null;
        if ($form) {
            return $form;
        }

        $unnamed = $name === '';
        $routed = $route !== '';

        // Get the page.
        if ($routed) {
            // Use fixed route for the form.
            $route_provided = true;

            $page = $pages->find($route, true);
        } else {
            // Search form from the current page first.
            $route_provided = false;

            /** @var PageInterface|null $page */
            $page = $this->grav['page'] ?? null;
            if ($page) {
                $route = $page->route();
            } else {
                // Get page route with a fallback using current URI if page is not yet initialized.
                $route = $this->getCurrentPageRoute();
                $page = $pages->find($route);
            }
        }

        // Attempt to find the form from the page.
        if ('' !== $route) {
            $forms = $this->forms[$lang][$route] ?? [];

            if (!$unnamed) {
                // Get form by the name.
                $form = $forms[$name] ?? null;
            } else {
                // Get the first form.
                $form = reset($forms) ?: null;
                $name = key($forms);
            }
        }

        // Search the form from the other pages.
        if (null === $form) {
            // First check if we requested a specific form which didn't exist.
            if ($route_provided || $unnamed) {
                $this->grav['debugger']->addMessage(sprintf('Form %s not found in page %s', $name ?? 'unnamed', $route),
                    'warning');

                return null;
            }

            // Attempt to find any form with given name.
            $forms = $this->findFormByName($name);
            $first = reset($forms);
            if (!$first) {
                return null;
            }

            // Check for naming conflicts.
            if (count($forms) > 1) {
                $this->grav['debugger']->addMessage(sprintf('Fetching form by its name, but there are multiple pages with the same form name %s',
                    $name), 'warning');
            }

            [$route, $name, $form] = $first;

            $page = $pages->find($route);

            // The form lives on a different page than the one being requested.
            // Page access rules are only ever evaluated against the requested
            // page, so without this check an anonymous visitor could POST to any
            // public route with `__form-name__` set to a form that lives behind a
            // login wall and run its process actions (GHSA-33m4-m988-5fvh).
            if (null === $page || !$this->isPageAccessible($page)) {
                $this->grav['debugger']->addMessage(sprintf(
                    'Form %s was found on page %s, but that page is not accessible to the current user',
                    $name, $route
                ), 'warning');

                return null;
            }
        }

        // Form can be saved as an array or an object. If it's an array, we need to create object from it.
        if (is_array($form)) {
            // Form was cached as an array, try to create the object.
            if (null === $page) {
                $this->grav['debugger']->addMessage(sprintf('Form %s cannot be created as page %s does not exist',
                    $name, $route), 'warning');

                return null;
            }

            $form = $this->createForm($page, $name, $form);
        }

        // Register form to the active forms to get the same instance back next time.
        $this->active_forms[$route][$name] = $form;
        if ($unnamed) {
            $this->active_forms[$route][''] = $form;
        }

        // Also make aliases if route was not provided to the method.
        if (!$routed) {
            $this->active_forms[''][$name] = $form;
            if ($unnamed) {
                $this->active_forms[''][''] = $form;
            }
        }

        return $form;
    }

    /**
     * Get list of form field types specified in this plugin. Only special types needs to be listed.
     *
     * @return array
     */
    public function getFormFieldTypes(): array
    {
        return [
            'avatar' => [
                'input@' => false,
                'media_field' => true
            ],
            'captcha' => [
                'input@' => false
            ],
            'columns' => [
                'input@' => false
            ],
            'column' => [
                'input@' => false
            ],
            'conditional' => [
                'input@' => false
            ],
            'display' => [
                'input@' => false
            ],
            'fieldset' => [
                'input@' => false
            ],
            'file' => [
                'array' => true,
                'media_field' => true,
                'validate' => [
                    'type' => 'ignore'
                ]
            ],
            // the FilePond uploader stores the same value as `file`; without these defaults its value is
            // filtered as text, which turns the uploaded file list into an empty string
            'filepond' => [
                'array' => true,
                'media_field' => true,
                'validate' => [
                    'type' => 'ignore'
                ]
            ],
            'formname' => [
                'input@' => false
            ],
            'honeypot' => [
                'input@' => false
            ],
            'ignore' => [
                'input@' => false
            ],
            'key' => [
                'input@' => false
            ],
            'section' => [
                'input@' => false
            ],
            'spacer' => [
                'input@' => false
            ],
            'tabs' => [
                'input@' => false
            ],
            'tab' => [
                'input@' => false
            ],
            'uniqueid' => [
                'input@' => false
            ],
            'value' => [
                'input@' => false
            ]
        ];
    }

    /**
     * Process a form
     *
     * Currently available processing tasks:
     *
     * - fillWithCurrentDateTime
     *
     * @param  FormInterface  $form
     * @return void
     */
    protected function process($form)
    {
        foreach ($form->fields as $field) {
            if (!empty($field['process']['fillWithCurrentDateTime'])) {
                $form->setData($field['name'], gmdate('D, d M Y H:i:s', time()));
            }
        }
    }

    /**
     * Get current page's route
     *
     * @return string
     */
    protected function getCurrentPageRoute()
    {
        $path = $this->grav['uri']->route();

        return $path ?: '/';
    }

    /**
     * Check if a URL points back at this site.
     *
     * Both the requested host and the host of the configured base URL count as our own, as the
     * two differ when `system.custom_base_url` is set or the site runs behind a reverse proxy.
     *
     * @param  string $url
     * @return bool
     */
    protected function isSameHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!is_string($host) || $host === '') {
            return false;
        }

        /** @var Uri $uri */
        $uri = $this->grav['uri'];

        $own_hosts = [$uri->host(), parse_url((string) $uri->rootUrl(true), PHP_URL_HOST)];

        foreach ($own_hosts as $own_host) {
            if (is_string($own_host) && $own_host !== '' && strcasecmp($host, $own_host) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return all forms matching the given name.
     *
     * @param  string  $name
     * @return array
     */
    /**
     * Can the current user open a page, such as the one that owns a form?
     *
     * Access rules belong to the Login plugin, so ask it rather than re-reading
     * the `access:` header here: rules can be inherited from a parent when
     * `parent_acl` is enabled (in the plugin settings or the page's own `login:`
     * header, merged the way Login does it), a session that has not completed its 2FA challenge
     * must still be denied, and other plugins can veto through the same event.
     * With no Login plugin installed there are no page access rules on the site
     * at all, so there is nothing to enforce. (GHSA-33m4-m988-5fvh)
     *
     * @param  PageInterface  $page
     * @return bool
     */
    protected function isPageAccessible(PageInterface $page): bool
    {
        if (!$page->published()) {
            return false;
        }

        $login = $this->grav['login'] ?? null;
        if (null === $login || !method_exists($login, 'isUserAuthorizedForPage')) {
            return true;
        }

        $config = (array) $this->grav['config']->get('plugins.login');
        $header = $page->header()->login ?? null;
        if (is_array($header)) {
            $config = array_merge($config, $header);
        }

        return $login->isUserAuthorizedForPage($this->grav['user'], $page, new Data($config));
    }

    protected function findFormByName(string $name): array
    {
        $list = [];
        $lang = $this->grav['language']->getLanguage();
        $lang_forms = $this->forms[$lang] ?? [];

        foreach ($lang_forms as $route => $forms) {
            foreach ($forms as $key => $form) {
                if ($name === $key && !empty($form['_page_routable'])) {
                    $list[] = [$route, $key, $form];
                }
            }
        }

        return $list;
    }

    /**
     * Determine if the page has a form submission that should be processed
     *
     * @return bool
     */
    protected function shouldProcessForm(): bool
    {
        /** @var Uri $uri */
        $uri = $this->grav['uri'];
        $status = (bool) $uri->post('form-nonce');

        if ($status && $form = $this->form()) {
            // Make sure form is something we recognize.
            if (!$form instanceof Form) {
                return false;
            }

            // A disabled form is read-only: it renders without a nonce or buttons and is never processed.
            if (!$form->isEnabled()) {
                return false;
            }

            if (isset($form->xhr_submit) && $form->xhr_submit && $this->isFormXhrRequest()) {
                $form->set('template', $form->template ?? 'form-xhr');
            }

            // Set page template if passed by form
            if (isset($form->template)) {
                $this->grav['page']->template($form->template);
            }

            if (isset($form->refresh_prevention)) {
                $refresh_prevention = (bool) $form->refresh_prevention;
            } else {
                $refresh_prevention = $this->config->get('plugins.form.refresh_prevention', false);
            }

            $unique_form_id = $form->getUniqueId();

            if ($refresh_prevention && $unique_form_id) {
                if ($this->grav['session']->unique_form_id !== $unique_form_id) {
                    $isJson = $uri->extension() === 'json';
                    // AJAX tasks aren't submitting
                    if (!$isJson || !($uri->post('__form-file-uploader__') || $uri->post('__form-file-remover__'))) {
                        $this->grav['session']->unique_form_id = $unique_form_id;
                    }
                } else {
                    $status = false;
                    $form->message = $this->grav['language']->translate('PLUGIN_FORM.FORM_ALREADY_SUBMITTED');
                    $form->status = 'error';
                }
            }
        }

        return $status;
    }

    /**
     * Get the current form, should already be processed but can get it directly from the page if necessary
     *
     * @param  PageInterface|null  $page
     * @return FormInterface|null
     */
    protected function form(?PageInterface $page = null)
    {
        /** @var Forms $forms */
        $forms = $this->grav['forms'];

        $form = $forms->getActiveForm();
        if (null === $form) {
            // try to get the page if possible
            if (null === $page) {
                $page = $this->grav['page'];
            }

            // Try to find the posted form if available.
            $form_name = $this->grav['uri']->post('__form-name__', GRAV_SANITIZE_STRING) ?? '';
            $unique_id = $this->grav['uri']->post('__unique_form_id__', GRAV_SANITIZE_STRING) ?? '';

            if (!$form_name) {
                $form_name = $page ? $page->slug() : null;
            }

            $form = $form_name ? $this->getForm($form_name) : null;
            if ($form && '' === $unique_id) {
                // Reset form to change the cached unique id and to fire onFormInitialized event.
                $form->setUniqueId('');
                $form->reset();
            }

            // last attempt using current page's form
            if (!$form && $page) {
                $form = $this->createForm($page);
            }

            if ($form) {
                // Only set posted unique id if the form name matches to the one that was posted.
                if ($unique_id && $form_name === $form->getFormName()) {
                    $form->setUniqueId($unique_id);
                    $form->initialize();
                }

                $forms->setActiveForm($form);
            }
        }

        return $form;
    }

    /**
     * @param  PageInterface  $page
     * @param  string|null  $name
     * @param  array|null  $form
     * @return FormInterface|null
     */
    protected function createForm(PageInterface $page, ?string $name = null, ?array $form = null): ?FormInterface
    {
        /** @var Forms $forms */
        $forms = $this->grav['forms'];

        return $forms->createPageForm($page, $name, $form);
    }

    /**
     * Load cached forms and merge with any currently found forms
     *
     * @return void
     */
    protected function loadCachedForms(): void
    {
        // Get and set the cache of forms if it exists
        try {
            /** @var Cache $cache */
            $cache = $this->grav['cache'];

            $forms = $cache->fetch($this->getFormCacheId());
        } catch (Exception $e) {
            $this->grav['debugger']->addMessage(sprintf('Unserializing cached forms failed: %s', $e->getMessage()),
                'error');
            $forms = null;
        }

        if (!is_array($forms)) {
            return;
        }

        // Only update the forms if it's not empty
        if ($forms) {
            $this->forms = Utils::arrayMergeRecursiveUnique($this->forms, $forms);
            if ($this->config()['debug']) {
                $this->grav['log']->debug(sprintf("<<<< Loaded cached forms: %s\n%s", $this->getFormCacheId(),
                    $this->arrayToString($this->forms)));
            }

        }
    }

    /**
     * Save the current state of the forms
     *
     * @return void
     */
    protected function saveCachedForms(): void
    {
        /** @var Cache $cache */
        $cache = $this->grav['cache'];
        $cache_id = $this->getFormCacheId();

        $forms = $cache->fetch($cache_id);
        if ($forms) {
            $this->forms = Utils::arrayMergeRecursiveUnique($this->forms, $forms);
        }

        $cache->save($cache_id, $this->forms);
        $this->forms_cache_id = $cache_id;
        if ($this->config()['debug']) {
            $this->grav['log']->debug(sprintf(">>>> Saved cached forms: %s\n%s", $this->getFormCacheId(),
                $this->arrayToString($this->forms)));
        }
    }

    /**
     * Get the current page cache based id for the forms cache
     *
     * @return string
     */
    protected function getFormCacheId(): string
    {
        /** @var \Grav\Common\Cache $cache */
        $cache = $this->grav['cache'];
        /** @var Pages $pages */
        $pages = $this->grav['pages'];
//        $cache_id = $cache->getKey() . '-form-plugin';
        $cache_id = $pages->getPagesCacheId().'-form-plugin';
        return $cache_id;
    }

    /**
     * Create unix timestamp for storing the data into the filesystem.
     *
     * @param  string  $format
     * @param  bool  $raw
     * @return string
     */
    protected function udate($format = 'u', $raw = false)
    {
        if ($raw) {
            return date($format);
        }

        $utimestamp = microtime(true);
        $timestamp = floor($utimestamp);
        $milliseconds = round(($utimestamp - $timestamp) * 1000000);

        return date(preg_replace('`(?<!\\\\)u`', sprintf('%06d', $milliseconds), $format), $timestamp);
    }

    protected function processBasicCaptchaImage(Uri $uri): void
    {
        if ($uri->path() === '/forms-basic-captcha-image.jpg') {
            // Get field ID from query parameter
            $fieldId = $_GET['field'] ?? null;
            $fieldConfig = null;

            // Retrieve field-specific configuration from session if available
            if ($fieldId) {
                $session = $this->grav['session'];
                $sessionKey = "basic_captcha_config_{$fieldId}";
                $fieldConfig = $session->{$sessionKey} ?? null;
            }

            // Create captcha with field-specific or global config
            $captcha = new BasicCaptcha($fieldConfig);
            $code = $captcha->getCaptchaCode();
            $image = $captcha->createCaptchaImage($code);
            $captcha->renderCaptchaImage($image);
            exit;
        }
    }

    /**
     * Serve the cap.js-compatible challenge/redeem endpoints used by the
     * Cap captcha provider. Handled here (before Grav's page pipeline) so
     * they don't require a dedicated route page.
     */
    protected function processCapRoutes(Uri $uri): void
    {
        // Cap provider depends on trilbymedia/cap-php which requires PHP 8.1+
        if (PHP_VERSION_ID < 80100) {
            return;
        }

        // /forms-cap/{challenge|redeem} is the shared endpoint; /forms-cap/<form>/{challenge|redeem}
        // is a form's own, and the token it hands out only works on that form.
        if (!preg_match('#^/forms-cap/(?:([A-Za-z0-9_-]+)/)?(challenge|redeem)$#', $uri->path(), $m)) {
            return;
        }
        $scope = '';
        if ($m[1] !== '') {
            $scope = \Grav\Plugin\Form\Captcha\CapGuard::scopeFromSegment($m[1]);
            if ($scope === null) {
                return;
            }
        }
        $action = $m[2];

        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            exit;
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');

        try {
            if ($action === 'challenge') {
                echo json_encode(\Grav\Plugin\Form\Captcha\CapProvider::createChallenge(), JSON_UNESCAPED_SLASHES);
                exit;
            }

            // Redeem: the widget's JSON body goes through as sent (it carries the browser checks' results).
            $raw = (string)file_get_contents('php://input', false, null, 0, 524289);
            if (strlen($raw) > 524288) {
                http_response_code(413);
                echo json_encode(['success' => false, 'message' => 'Request body too large']);
                exit;
            }
            $body = json_decode($raw, true);
            if (!is_array($body)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid body']);
                exit;
            }
            $result = \Grav\Plugin\Form\Captcha\CapProvider::redeemChallenge($body, $scope);
            if (isset($result['status'])) {
                http_response_code((int)$result['status']);
                unset($result['status']);
            }
            echo json_encode($result, JSON_UNESCAPED_SLASHES);
            exit;
        } catch (\Throwable $e) {
            $this->grav['log']->error('Cap endpoint error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Server error']);
            exit;
        }
    }

    protected function arrayToString($array, $level = 2)
    {
        $result = $this->limitArrayLevels($array, $level);
        return json_encode($result, JSON_UNESCAPED_SLASHES);
    }

    protected function limitArrayLevels($array, $levelsToKeep, $currentLevel = 0)
    {
        if ($currentLevel >= $levelsToKeep) {
            return '-';
        }

        $result = [];
        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $value = $this->limitArrayLevels($value, $levelsToKeep, $currentLevel + 1);
            }
            $result[$key] = $value;
        }

        return $result;
    }

    protected function isFormXhrRequest(): bool
    {
        if (!$this->grav['request']) {
            return false;
        }

        // Check 1: Our custom header (most reliable for our purpose)
        $isCustomXhr = $this->grav['request']->getHeaderLine('X-Grav-Form-XHR') === 'true';

        // Check 2: Standard X-Requested-With (often added by libraries)
        $isStdXhr = $this->grav['request']->getHeaderLine('X-Requested-With') === 'XMLHttpRequest';

        // Require our custom header for the specific partial rendering logic.
        // You could use || $isStdXhr if you want to be more lenient, but $isCustomXhr is stricter.
        return $isCustomXhr && $isStdXhr;
    }
}
