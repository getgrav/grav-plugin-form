<?php

namespace Grav\Plugin\Form;

use ArrayAccess;
use Grav\Common\Config\Config;
use Grav\Common\Data\Data;
use Grav\Common\Data\Blueprint;
use Grav\Common\Data\ValidationException;
use Grav\Common\Filesystem\Folder;
use Grav\Common\Form\FormFlash;
use Grav\Common\Grav;
use Grav\Common\Inflector;
use Grav\Common\Language\Language;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Page\Pages;
use Grav\Common\Security;
use Grav\Common\Uri;
use Grav\Common\Utils;
use Grav\Framework\Filesystem\Filesystem;
use Grav\Framework\Form\FormFlashFile;
use Grav\Framework\Form\Interfaces\FormInterface;
use Grav\Framework\Form\Traits\FormTrait;
use Grav\Framework\Route\Route;
use Grav\Plugin\Form\Captcha\CaptchaManager;
use RocketTheme\Toolbox\ArrayTraits\NestedArrayAccessWithGetters;
use RocketTheme\Toolbox\Event\Event;
use RocketTheme\Toolbox\ResourceLocator\UniformResourceLocator;
use LengthException;
use RuntimeException;
use stdClass;
use function is_array;
use function is_int;
use function is_string;
use function json_encode;

/**
 * Class Form
 * @package Grav\Plugin\Form
 *
 * @property string $id
 * @property string $uniqueid
 * @property string $name
 * @property string $noncename
 * @property string $nonceaction
 * @property string $action
 * @property Data $data
 * @property array $files
 * @property Data $value
 * @property array $errors
 * @property array $fields
 * @property Blueprint $blueprint
 * @property PageInterface $page
 */
class Form implements FormInterface, ArrayAccess
{
    use NestedArrayAccessWithGetters {
        NestedArrayAccessWithGetters::get as private traitGet;
        NestedArrayAccessWithGetters::set as private traitSet;
    }
    use FormTrait {
        FormTrait::reset as private traitReset;
        FormTrait::setUniqueId as private traitSetUniqueId;
        FormTrait::doSerialize as private doTraitSerialize;
        FormTrait::doUnserialize as private doTraitUnserialize;
    }

    /** @var int */
    public const BYTES_TO_MB = 1048576;

    /** The one folder of cache/ and tmp/ that form uploads may go in, as cache://form-uploads or tmp://form-uploads. */
    public const SCRATCH_UPLOAD_FOLDER = 'form-uploads';

    /** @var string */
    public $message;
    /** @var int */
    public $response_code;
    /** @var string */
    public $status = 'success';

    /** @var array */
    protected $header_data = [];
    /** @var array */
    protected $rules = [];

    /**
     * Form header items
     *
     * @var array $items
     */
    protected $items = [];

    /**
     * All the form data values, including non-data
     *
     * @var Data $values
     */
    protected $values;

    /**
     * The form page route
     *
     * @var string $page
     */
    protected $page;

    /**
     * Create form for the given page.
     *
     * @param PageInterface $page
     * @param string|int|null $name
     * @param array|null $form
     */
    public function __construct(PageInterface $page, $name = null, $form = null)
    {
        $this->nestedSeparator = '/';

        $slug = $page->slug();
        $header = $page->header();
        $this->rules = $header->rules ?? [];
        $this->header_data = $header->data ?? [];

        if ($form) {
            // If form is given, use it.
            $this->items = $form;
        } else {
            // Otherwise get all forms in the page.
            $forms = $page->getForms();
            if ($name) {
                // If form with given name was found, use that.
                $this->items = $forms[$name] ?? [];
            } else {
                // Otherwise pick up the first form.
                $this->items = reset($forms) ?: [];
                $name = key($forms);
            }
        }

        // If we're on a modular page, find the real page.
        while ($page && $page->modularTwig()) {
            $header = $page->header();
            $header->never_cache_twig = true;
            $page = $page->parent();
        }

        $this->page = $page ? $page->route() : '/';

        // Add form specific rules.
        if (!empty($this->items['rules']) && is_array($this->items['rules'])) {
            $this->rules += $this->items['rules'];
        }

        // Set form name if not set.
        if ($name && !is_int($name)) {
            $this->items['name'] = $name;
        } elseif (empty($this->items['name'])) {
            $this->items['name'] = $slug;
        }

        // Set form id if not set.
        if (empty($this->items['id'])) {
            $this->items['id'] = Inflector::hyphenize($this->items['name']);
        }

        if (empty($this->items['nonce']['name'])) {
            $this->items['nonce']['name'] = 'form-nonce';
        }

        if (empty($this->items['nonce']['action'])) {
            $this->items['nonce']['action'] = 'form';
        }

        if (Utils::isPositive($this->items['disabled'] ?? false)) {
            $this->disable();
        }

        // Initialize form properties.
        $this->name = $this->items['name'];
        $this->setId($this->items['id']);

        $uniqueid = $this->items['uniqueid'] ?? null;
        if (null === $uniqueid && !empty($this->items['remember_state'])) {
            $this->set('remember_redirect', true);
        }
        $this->setUniqueId($uniqueid ?? strtolower(Utils::generateRandomString($this->items['uniqueid_len'] ?? 20)));

        $this->initialize();
    }

    /**
     * @return $this
     */
    public function initialize()
    {
        // Reset and initialize the form
        $this->errors = [];
        $this->submitted = false;
        $this->unsetFlash();

        // Remember form state.
        $flash = $this->getFlash();
        if ($flash->exists()) {
            $data = $flash->getData() ?? $this->header_data;
        } else {
            $data = $this->header_data;
        }

        // Remember data and files.
        $this->setAllData($data);
        $this->setAllFiles($flash);
        $this->values = new Data();

        // Fire event
        $grav = Grav::instance();
        $grav->fireEvent('onFormInitialized', new Event(['form' => $this]));

        return $this;
    }

    /**
     * @param FormFlash $flash
     * @return void
     */
    protected function setAllFiles(FormFlash $flash)
    {
        if (!$flash->exists()) {
            return;
        }

        /** @var Uri $url */
        $url = Grav::instance()['uri'];
        $fields = $flash->getFilesByFields(true);
        foreach ($fields as $field => $files) {
            if (strpos($field, '/') !== false) {
                continue;
            }

            $list = [];
            /**
             * @var string $filename
             * @var FormFlashFile $file
             */
            foreach ($files as $filename => $file) {
                $original = $fields["{$field}/original"][$filename] ?? $file;
                $basename = basename($filename);
                if ($file) {
                    $imagePath = $original->getTmpFile();
                    $thumbPath = $file->getTmpFile();
                    // Filenames may contain '#' or '?' which would otherwise be
                    // treated as URL fragment/query delimiters by the browser.
                    $imageRel = str_replace(['#', '?'], ['%23', '%3F'], Folder::getRelativePath($imagePath));
                    $thumbRel = str_replace(['#', '?'], ['%23', '%3F'], Folder::getRelativePath($thumbPath));
                    $list[$basename] = [
                        'name' => $file->getClientFilename(),
                        'type' => $file->getClientMediaType(),
                        'size' => $file->getSize(),
                        'image_url' => $url->rootUrl() . '/' . $imageRel . '?' . filemtime($imagePath),
                        'thumb_url' => $url->rootUrl() . '/' . $thumbRel . '?' . filemtime($thumbPath),
                        'cropData' => $original->getMetaData()['crop'] ?? []
                    ];
                }
            }

            $this->setData($field, $list);
        }
    }

    /**
     * Reset form.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->traitReset();

        // Reset and initialize the form
        $this->blueprint = null;
        $this->setAllData($this->header_data);
        $this->values = new Data();

        // Reset unique id (allow multiple form submits)
        $uniqueid = $this->items['uniqueid'] ?? null;
        $this->set('remember_redirect', null === $uniqueid && !empty($this->items['remember_state']));
        $this->setUniqueId($uniqueid ?? strtolower(Utils::generateRandomString($this->items['uniqueid_len'] ?? 20)));

        // Fire event
        $grav = Grav::instance();
        $grav->fireEvent('onFormInitialized', new Event(['form' => $this]));
    }

    /**
     * A posted `__unique_form_id__` (or the remembered-state URL parameter) ends up in the form flash
     * folder path, and PHP 8.6 filesystem functions throw a ValueError on a NUL byte, so a unique id
     * with one is ignored and the form keeps its current id.
     *
     * @param string $uniqueId
     * @return void
     */
    public function setUniqueId(string $uniqueId): void
    {
        if (strpos($uniqueId, "\0") !== false) {
            return;
        }

        $this->traitSetUniqueId($uniqueId);
    }

    /**
     * @param string $name
     * @param mixed|null $default
     * @param string|null $separator
     * @return mixed
     */
    public function get($name, $default = null, $separator = null)
    {
        switch (strtolower($name)) {
            case 'id':
            case 'uniqueid':
            case 'name':
            case 'noncename':
            case 'nonceaction':
            case 'action':
            case 'data':
            case 'files':
            case 'errors':
            case 'fields':
            case 'blueprint':
            case 'page':
                $method = 'get' . $name;
                return $this->{$method}();
        }

        return $this->traitGet($name, $default, $separator);
    }

    /**
     * @return string
     */
    public function getAction(): string
    {
        return $this->items['action'] ?? $this->page;
    }

    /**
     * @param string $message
     * @param string $type
     * @todo Type not used
     */
    public function setMessage($message, $type = 'error')
    {
        $this->setError($message);
    }

    /**
     * @param string $name
     * @param mixed $value
     * @param string|null $separator
     * @return Form
     */
    public function set($name, $value, $separator = null)
    {
        switch (strtolower($name)) {
            case 'id':
            case 'uniqueid':
                $method = 'set' . $name;
                return $this->{$method}();
        }

        return $this->traitSet($name, $value, $separator);
    }

    /**
     * Get the nonce value for a form
     *
     * @return string
     */
    public function getNonce(): string
    {
        return Utils::getNonce($this->getNonceAction());
    }

    /**
     * @inheritdoc
     */
    public function getNonceName(): string
    {
        return $this->items['nonce']['name'];
    }

    /**
     * @inheritdoc
     */
    public function getNonceAction(): string
    {
        return $this->items['nonce']['action'];
    }

    /**
     * @inheritdoc
     */
    public function getValue(string $name)
    {
        return $this->values->get($name);
    }

    /**
     * @return Data
     */
    public function getValues(): Data
    {
        return $this->values;
    }

    /**
     * @inheritdoc
     */
    public function getFields(): array
    {
        return $this->getBlueprint()->fields();
    }

    /**
     * Return page object for the form.
     *
     * Can be called only after onPageInitialize event has fired.
     *
     * @return PageInterface
     * @throws \LogicException
     */
    public function getPage(): PageInterface
    {
        /** @var Pages $pages */
        $pages = Grav::instance()['pages'];
        $page = $pages->find($this->page);
        if (null === $page) {
            throw new \LogicException('Form::getPage() method was called too early!');
        }

        return $page;
    }

    /**
     * @inheritdoc
     */
    public function getBlueprint(): Blueprint
    {
        if (null === $this->blueprint) {
            // Fix naming for fields (supports nested fields now!)
            if (isset($this->items['fields'])) {
                $this->items['fields'] = $this->processFields($this->items['fields']);
            }

            $blueprint = new Blueprint($this->name, ['form' => $this->items, 'rules' => $this->rules]);
            $blueprint->load()->init();

            $this->blueprint = $blueprint;
        }

        return $this->blueprint;
    }

    /**
     * Allow overriding of fields.
     *
     * @param array $fields
     * @return void
     */
    public function setFields(array $fields = [])
    {
        $this->items['fields'] = $fields;
        unset($this->items['field']);

        // Reset blueprint.
        $this->blueprint = null;

        // Update data to contain the new blueprints.
        $this->setAllData($this->data->toArray());
    }

    /**
     * Get value of given variable (or all values).
     * First look in the $data array, fallback to the $values array
     *
     * @param string|null $name
     * @param bool $fallback
     * @return mixed
     */
    public function value($name = null, $fallback = false)
    {
        if (!$name) {
            // Return the values as a plain array rather than the Data object.
            // Twig resolves `form.value.<field>` as native array access, which
            // the content sandbox does not gate — a Data object would trip the
            // sandbox on the sub-key (regression #4207) and, more broadly, this
            // is the safer "get all values" contract to hand a template.
            return $this->data ? $this->data->toArray() : [];
        }

        if (isset($this->data[$name])) {
            return $this->data[$name];
        }

        if ($fallback) {
            return $this->values[$name];
        }

        return null;
    }

    /**
     * Get value of given variable (or all values).
     *
     * @param string|null $name
     * @return mixed
     */
    public function data($name = null)
    {
        return $this->value($name);
    }

    /**
     * Set value of given variable in the values array
     *
     * @param string|null $name
     * @param mixed $value
     * @return void
     */
    public function setValue($name = null, $value = '')
    {
        if (!$name) {
            return;
        }

        $this->values->set($name, $value);
    }

    /**
     * Set value of given variable in the data array
     *
     * @param string|null $name
     * @param string $value
     * @return bool
     */
    public function setData($name = null, $value = '')
    {
        if (!$name) {
            return false;
        }

        $this->data->set($name, $value);

        return true;
    }

    /**
     * @param array $array
     * @return void
     */
    public function setAllData($array): void
    {
        $callable = function () {
            return $this->getBlueprint();
        };

        $this->data = new Data($array, $callable);
    }

    /**
     * Handles ajax upload for files.
     * Stores in a flash object the temporary file and deals with potential file errors.
     *
     * @return mixed True if the action was performed.
     */
    public function uploadFiles()
    {
        $grav = Grav::instance();

        /** @var Uri $uri */
        $uri = $grav['uri'];

        $url = $uri->url;
        $post = $uri->post();

        if (!empty($post['__unique_form_id__'])) {
            $this->setUniqueId($post['__unique_form_id__']);
        }

        $name = $post['name'] ?? null;
        $task = $post['task'] ?? null;

        /** @var Language $language */
        $language = $grav['language'];

        /** @var Config $config */
        $config = $grav['config'];

        $schemaSettings = $this->getBlueprint()->schema()->getProperty($name);
        $isDeclared = is_array($schemaSettings) && in_array($schemaSettings['type'] ?? null, ['file', 'filepond'], true);
        $settings = (object) array_merge(
            ['destination' => $config->get('plugins.form.files.destination', 'self@'),
                'avoid_overwriting' => $config->get('plugins.form.files.avoid_overwriting', false),
                'random_name' => $config->get('plugins.form.files.random_name', false),
                'accept' => $config->get('plugins.form.files.accept', ['image/*']),
                'limit' => $config->get('plugins.form.files.limit', 10),
                'filesize' => static::getMaxFilesize(),
            ],
            (array) $schemaSettings,
            ['name' => $name]
        );
        $defaultSettings = (array) $settings;

        // Allow plugins to adapt settings for a given post name
        // Useful if schema retrieval is not an option, e.g. dynamically created forms
        $grav->fireEvent('onFormUploadSettings', new Event(['settings' => &$settings, 'post' => $post]));

        // Only accept an upload for a file field the form declares, or one a plugin changed the settings for.
        if (!$isDeclared && (array) $settings == $defaultSettings) {
            return [
                'status'  => 'error',
                'message' => sprintf($language->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_UPLOAD', null),
                    Utils::basename((string) ($post['filename'] ?? $name)), 'Unknown upload field')
            ];
        }

        $upload = json_decode(json_encode($this->normalizeFiles($_FILES['data'], $settings->name)), true);
        // Strip any path component from the POST-supplied filename. The admin
        // controllers already do this; the public form path historically did
        // not, which let an attacker collide the upload with files outside
        // the intended destination.
        $filename = Utils::basename((string) ($post['filename'] ?? $upload['file']['name']));
        $field = $upload['field'];

        // Handle errors and breaks without proceeding further
        if ($upload['file']['error'] !== UPLOAD_ERR_OK) {
            // json_response
            return [
                'status' => 'error',
                'message' => sprintf(
                    $language->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_UPLOAD', null, true),
                    $filename,
                    $this->getFileUploadError($upload['file']['error'], $language)
                )
            ];
        }

        // Handle bad filenames.
        if (!Utils::checkFilename($filename)) {
            return [
                'status'  => 'error',
                'message' => sprintf($language->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_UPLOAD', null),
                    $filename, 'Bad filename')
            ];
        }

        // Hard-block page-content extensions regardless of the configurable
        // dangerous-extensions list. With destination: self@ (the default),
        // an upload lands in the page directory, and a permissive accept
        // policy would otherwise let an unauthenticated user overwrite the
        // page's own .md/.yaml — turning a file upload into arbitrary
        // page-content takeover (GHSA-w4rc-p66m-x6qq).
        $extension = strtolower((string) pathinfo($filename, PATHINFO_EXTENSION));
        if (in_array($extension, ['md', 'yaml', 'yml', 'json', 'twig', 'ini'], true)) {
            return [
                'status'  => 'error',
                'message' => sprintf($language->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_UPLOAD', null),
                    $filename, 'File type not allowed')
            ];
        }

        if (!isset($settings->destination)) {
            return [
                'status'  => 'error',
                'message' => $language->translate('PLUGIN_FORM.DESTINATION_NOT_SPECIFIED', null)
            ];
        }

        // Remove the error object to avoid storing it
        unset($upload['file']['error']);


        // Handle Accepted file types
        // Accept can only be mime types (image/png | image/*) or file extensions (.pdf|.jpg)
        $accepted = false;
        $errors = [];

        // Do not trust mimetype sent by the browser
        $mime = Utils::getMimeByFilename($filename);

        foreach ((array)$settings->accept as $type) {
            // Force acceptance of any file when star notation
            if ($type === '*') {
                $accepted = true;
                break;
            }

            $isMime = strstr((string) $type, '/');
            $find   = str_replace(['.', '*', '+'], ['\.', '.*', '\+'], $type);

            if ($isMime) {
                $match = preg_match('#' . $find . '$#', $mime);
                if (!$match) {
                    $errors[] = sprintf($language->translate('PLUGIN_FORM.INVALID_MIME_TYPE', null, true), $mime, $filename);
                } else {
                    $accepted = true;
                    break;
                }
            } else {
                $match = preg_match('#' . $find . '$#', $filename);
                if (!$match) {
                    $errors[] = sprintf($language->translate('PLUGIN_FORM.INVALID_FILE_EXTENSION', null, true), $filename);
                } else {
                    $accepted = true;
                    break;
                }
            }
        }

        if (!$accepted) {
            // json_response
            return [
                'status' => 'error',
                'message' => implode('<br/>', $errors)
            ];
        }


        // Handle file size limits
        $settings->filesize *= self::BYTES_TO_MB; // 1024 * 1024 [MB in Bytes]
        if ($settings->filesize > 0 && $upload['file']['size'] > $settings->filesize) {
            $grav['log']->warning(sprintf('Form upload rejected: %s (%d bytes) exceeds limit %d bytes', $filename, $upload['file']['size'], $settings->filesize));
            // json_response
            return [
                'status'  => 'error',
                'message' => $language->translate('PLUGIN_FORM.EXCEEDED_GRAV_FILESIZE_LIMIT')
            ];
        }

        // Generate random name if required
        if ($settings->random_name) {
            $extension = pathinfo($filename, PATHINFO_EXTENSION);
            $filename = Utils::generateRandomString(15) . '.' . $extension;
        }

        // Look up for destination
        /** @var UniformResourceLocator $locator */
        $locator = $grav['locator'];
        $destination = $settings->destination;
        if (!$locator->isStream($destination)) {
            $destination = $this->getPagePathFromToken(Folder::getRelativePath(rtrim($settings->destination, '/')));
        }

        // The destination is set by whoever edits the page and the file comes from
        // whoever submits the form, so keep it inside user/ or the form-uploads folder
        // of cache/ or tmp/, and out of every folder Twig loads templates from.
        if (!static::isAllowedUploadFolder((string) $destination)) {
            $grav['log']->warning(sprintf('Form upload refused: destination "%s" is outside user/, cache://form-uploads and tmp://form-uploads, or in a folder uploads may not go', $settings->destination));

            return [
                'status'  => 'error',
                'message' => sprintf($language->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_UPLOAD', null),
                    $filename, 'Destination not allowed')
            ];
        }

        // Never replace a file that's already in the destination, such as the page's
        // own media or an earlier visitor's upload: a name that's taken gets a date prefix.
        $filename = static::freeUploadName((string) $destination, $filename);

        // Prepare object for later save
        $path = $destination . '/' . $filename;
        $upload['file']['name'] = $filename;
        $upload['file']['path'] = $path;

        $tmp_name = $upload['file']['tmp_name'];

        // A file under an extension Grav can't type is one the web server may send
        // with no Content-Type at all (Apache, Caddy), and the browser then sniffs
        // markup in it as HTML or XML and runs its script in the site's origin.
        if ($mime === 'application/octet-stream' && !static::isSvgUpload($filename, $mime, $tmp_name)
            && static::startsWithMarkup($tmp_name)) {
            return [
                'status'  => 'error',
                'message' => sprintf($language->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_UPLOAD', null),
                    $filename, 'File type not allowed')
            ];
        }

        // Special Sanitization for SVG, decided from every extension of the name and
        // not just the last: Apache serves `drawing.svg.foo` as image/svg+xml.
        if (method_exists('Grav\Common\Security', 'sanitizeSVG') && static::isSvgUpload($filename, $mime, $tmp_name)) {
            $sanitized = false;
            try {
                Security::sanitizeSVG($tmp_name);
                $sanitized = true;
            } catch (\Throwable $e) {
                // The sanitizer failed. Core quarantines the file in most cases, but never rely on that.
            }

            // The sanitizer writes back whatever its parser kept, which is
            // nothing for a file that isn't SVG markup. Refuse the upload
            // rather than save an empty file or a file that was not sanitized.
            clearstatcache(true, $tmp_name);
            if (!$sanitized || !is_file($tmp_name) || filesize($tmp_name) === 0) {
                if (is_file($tmp_name)) {
                    @unlink($tmp_name);
                }

                // json_response
                return [
                    'status' => 'error',
                    'message' => sprintf($language->translate('PLUGIN_FORM.INVALID_SVG', null, true), $filename)
                ];
            }
        }

        // We need to store the file into flash object or it will not be available upon save later on.
        $flash = $this->getFlash();
        $flash->setUrl($url)->setUser($grav['user'] ?? null);

        if ($task === 'cropupload') {
            $crop = $post['crop'];
            if (is_string($crop)) {
                $crop = json_decode($crop, true);
            }
            $success = $flash->cropFile($field, $filename, $upload, $crop);
        } else {
            $success = $flash->uploadFile($field, $filename, $upload);
        }

        if (!$success) {
            // json_response
            return [
                'status' => 'error',
                'message' => sprintf($language->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_MOVE', null, true), '', $flash->getTmpDir())
            ];
        }

        try {
            $flash->save();
        } catch (RuntimeException $e) {
            // The form state is over the size or depth limit of the flash storage.
            $flash->removeFile($filename, $field);

            // json_response
            return [
                'status' => 'error',
                'message' => $language->translate('PLUGIN_FORM.FORM_STATE_TOO_LARGE', null, true)
            ];
        }

        // json_response
        $json_response = [
            'status' => 'success',
            'session' => json_encode([
                'sessionField' => base64_encode($url),
                'path' => $path,
                'field' => $settings->name,
                'uniqueid' => $this->uniqueid
            ])
        ];

        // Return JSON
        header('Content-Type: application/json');
        echo json_encode($json_response);
        exit;
    }

    /**
     * Return an error message for a PHP file upload error code
     * https://www.php.net/manual/en/features.file-upload.errors.php
     *
     * @param int $error PHP file upload error code
     * @param Language|null $language
     * @return string File upload error message
     */
    public function getFileUploadError(int $error, ?Language $language = null): string
    {
        if (!$language) {
            $grav = Grav::instance();

            /** @var Language $language */
            $language = $grav['language'];
        }

        switch ($error) {
            case UPLOAD_ERR_OK:
                $item = 'FILEUPLOAD_ERR_OK';
                break;
            case UPLOAD_ERR_INI_SIZE:
                $item = 'FILEUPLOAD_ERR_INI_SIZE';
                break;
            case UPLOAD_ERR_FORM_SIZE:
                $item = 'FILEUPLOAD_ERR_FORM_SIZE';
                break;
            case UPLOAD_ERR_PARTIAL:
                $item = 'FILEUPLOAD_ERR_PARTIAL';
                break;
            case UPLOAD_ERR_NO_FILE:
                $item = 'FILEUPLOAD_ERR_NO_FILE';
                break;
            case UPLOAD_ERR_NO_TMP_DIR:
                $item = 'FILEUPLOAD_ERR_NO_TMP_DIR';
                break;
            case UPLOAD_ERR_CANT_WRITE:
                $item = 'FILEUPLOAD_ERR_CANT_WRITE';
                break;
            case UPLOAD_ERR_EXTENSION:
                $item = 'FILEUPLOAD_ERR_EXTENSION';
                break;
            default:
                $item = 'FILEUPLOAD_ERR_UNKNOWN';
        }
        return $language->translate('PLUGIN_FORM.'.$item);
    }

    /**
     * Removes a file from the flash object session, before it gets saved.
     *
     * @return void
     */
    public function filesSessionRemove(): void
    {
        $callable = function (): array {
            $field = $this->values->get('name');
            $filename = $this->values->get('filename');

            if (!isset($field, $filename)) {
                throw new RuntimeException('Bad Request: name and/or filename are missing', 400);
            }

            $this->removeFlashUpload($filename, $field);

            return ['status' => 'success'];
        };

        $this->sendJsonResponse($callable);
    }

    /**
     * @return void
     */
    public function storeState()
    {
        $callable = function (): array {
            $this->updateFlashData($this->values->get('data') ?? []);

            return ['status' => 'success'];
        };

        $this->sendJsonResponse($callable);
    }

    /**
     * @return void
     */
    public function clearState(): void
    {
        $callable = function (): array {
            $this->getFlash()->delete();

            return ['status' => 'success'];
        };

        $this->sendJsonResponse($callable);
    }

    /**
     * Handle form processing on POST action.
     *
     * @return void
     */
    public function post()
    {
        $grav = Grav::instance();

        /** @var Uri $uri */
        $uri = $grav['uri'];

        // Get POST data and decode JSON fields into arrays
        $post = $uri->post();
        $post['data'] = $this->decodeData($post['data'] ?? []);

        if ($post) {
            $this->values = new Data((array)$post);
            $data = $this->values->get('data');

            // Add post data to form dataset
            if (!$data) {
                $data = $this->values->toArray();
            }

            if (!$this->values->get('form-nonce') || !Utils::verifyNonce($this->values->get('form-nonce'), 'form')) {
                $this->status = 'error';
                $event = new Event(['form' => $this,
                    'message' => $grav['language']->translate('PLUGIN_FORM.NONCE_NOT_VALIDATED')
                ]);
                $grav->fireEvent('onFormValidationError', $event);

                return;
            }

            $i = 0;
            foreach ($this->items['fields'] as $key => $field) {
                $name = $field['name'] ?? $key;
                if (!isset($field['name'])) {
                    if (isset($data[$i])) { //Handle input@ false fields
                        $data[$name] = $data[$i];
                        unset($data[$i]);
                    }
                }
                if ($field['type'] === 'checkbox' || $field['type'] === 'switch') {
                    $data[$name] = isset($data[$name]) ? true : false;
                }
                $i++;
            }

            $this->data->merge($data);
        }

        if (!empty($post['__unique_form_id__'])) {
            $this->setUniqueId($post['__unique_form_id__']);
        }

        // Ensure file field values are populated from the flash storage before validation.
        $flash = $this->getFlash();
        if ($flash->exists()) {
            $this->setAllFiles($flash);
        }

        // Validate and filter data
        try {
            $grav->fireEvent('onFormPrepareValidation', new Event(['form' => $this]));

            $this->ignoreHiddenConditionalFields();

            $this->data->validate();
            $this->data->filter();

            // Required upload fields: the files live in the form flash, not in the
            // posted data, so check them there. Fields inside steps, columns,
            // fieldsets and tabs count too.
            foreach ($this->requiredUploadFields($this->fields) as $field) {
                $flashObject = $this->getFlash();
                if (!$flashObject->exists() || empty($flashObject->getFilesByField($field['name']))) {
                    $fieldLabel = $field['label'] ?? $field['name'];
                    $this->setError("$fieldLabel " . $grav['language']->translate("PLUGIN_FORM.FIELD_REQUIRED"));
                    throw new ValidationException();
                }
            }

            $grav->fireEvent('onFormValidationProcessed', new Event(['form' => $this]));
        } catch (ValidationException | RuntimeException $e) {
            $this->status = 'error';
            $this->message = $this->message ?? $e->getMessage();
            $this->messages = array_merge($this->messages, $e instanceof ValidationException ? $e->getMessages() : []);
            $event = new Event(['form' => $this, 'message' => $this->message, 'messages' => $this->messages]);
            $grav->fireEvent('onFormValidationError', $event);
            if ($event->isPropagationStopped()) {
                return;
            }
        }

        $redirect = $redirect_code = null;
        $process = $this->items['process'] ?? [];
        $legacyUploads = !isset($process['upload']) || $process['upload'] !== true;

        // Uploaded files are only saved to their destination once the captcha has passed,
        // so a submission the captcha refuses can't leave files behind. They are saved
        // just before the first action that isn't a captcha check, which is still before
        // anything (save, email, a plugin's action) that needs them.
        $copyPending = $legacyUploads;
        $stopped = false;
        if ($legacyUploads) {
            $this->legacyUploads();
        }

        if (is_array($process)) {
            // A captcha field only puts the captcha on the page; the `captcha` process
            // action is what checks it. A form that has the field but leaves the action
            // out would let every submission through, so check it anyway, first.
            if (!CaptchaManager::hasProcessAction($process) && CaptchaManager::findCaptchaField($this) !== null) {
                $grav['log']->warning("Form '{$this->name}' has a captcha field but no `captcha: true` process action; checking the captcha anyway. Add it as the first process action.");
                $process = ['captcha' => true] + $process;
            }

            foreach ($process as $action => $data) {
                if (is_numeric($action)) {
                    // `- captcha` (a bare action name) is the same as `- captcha: true`
                    if (is_string($data)) {
                        $action = $data;
                        $data = true;
                    } else {
                        $action = key($data);
                        $data = $data[$action];
                    }
                }

                // do not execute action, if deactivated
                if (false === $data) {
                    continue;
                }

                if ($copyPending && !in_array($action, CaptchaManager::PROCESS_ACTIONS, true)) {
                    $this->copyFiles();
                    $copyPending = false;
                }

                $event = new Event(['form' => $this, 'action' => $action, 'params' => $data]);
                $grav->fireEvent('onFormProcessed', $event);

                if ($event['redirect']) {
                    $redirect = $event['redirect'];
                    $redirect_code = $event['redirect_code'];
                }
                if ($event->isPropagationStopped()) {
                    $stopped = true;
                    break;
                }
            }
        }

        if ($copyPending && !$stopped) {
            $this->copyFiles();
        }

        $this->getFlash()->delete();

        if ($redirect) {
            $grav->redirect($redirect, $redirect_code);
        }
    }

    /**
     * @return string
     * @deprecated 3.0 Use $form->getName() instead
     */
    public function name(): string
    {
        return $this->getName();
    }

    /**
     * @return array
     * @deprecated 3.0 Use $form->getFields() instead
     */
    public function fields(): array
    {
        return $this->getFields();
    }

    /**
     * @return PageInterface
     * @deprecated 3.0 Use $form->getPage() instead
     */
    public function page(): PageInterface
    {
        return $this->getPage();
    }

    /**
     * Backwards compatibility
     *
     * @return void
     * @deprecated 3.0 Calling $form->filter() is not needed anymore (does nothing)
     */
    public function filter(): void
    {
    }

    /**
     * Store form uploads to the final location.
     *
     * @return void
     */
    public function copyFiles()
    {
        // Get flash object in order to save the files.
        $flash = $this->getFlash();
        $fields = $flash->getFilesByFields();

        foreach ($fields as $key => $uploads) {
            /** @var FormFlashFile $upload */
            foreach ($uploads as $upload) {
                if (null === $upload || $upload->isMoved()) {
                    continue;
                }

                $destination = $upload->getDestination();

                $filesystem = Filesystem::getInstance();
                $folder = $filesystem->dirname($destination);

                // Some streams can't be written through, user:// among them, so save
                // to the real folder the stream points to.
                /** @var UniformResourceLocator $locator */
                $locator = Grav::instance()['locator'];
                if ($locator->isStream($folder)) {
                    $resolved = (string) $locator->findResource($folder, true, true);
                    if ($resolved !== '') {
                        $destination = $resolved . '/' . $filesystem->basename($destination);
                        $folder = $resolved;
                    }
                }

                if (!static::isAllowedUploadFolder($folder)
                    || (!is_dir($folder) && !@mkdir($folder, 0777, true) && !is_dir($folder))) {
                    $grav = Grav::instance();
                    throw new RuntimeException(sprintf($grav['language']->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_MOVE', null, true), '"' . $upload->getClientFilename() . '"', $destination));
                }

                // The name was free when the file was uploaded, but another submission
                // may have saved a file under it since. Don't replace that file.
                if (file_exists($destination)) {
                    $grav = Grav::instance();
                    $grav['log']->warning(sprintf('Form upload not saved: %s already exists', $destination));
                    throw new RuntimeException(sprintf($grav['language']->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_MOVE', null, true), '"' . $upload->getClientFilename() . '"', $destination));
                }

                try {
                    $upload->moveTo($destination);
                } catch (RuntimeException $e) {
                    $grav = Grav::instance();
                    throw new RuntimeException(sprintf($grav['language']->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_MOVE', null, true), '"' . $upload->getClientFilename() . '"', $destination));
                }
            }
        }

        $flash->clearFiles();
    }

    /**
     * The upload fields marked required, including ones nested in other fields.
     * A field counts as an upload when it's a `file` or `filepond` field, or when
     * it sets both `filesize` and `accept`, as custom upload fields do.
     *
     * @param array $fields
     * @return array
     */
    protected function requiredUploadFields(array $fields): array
    {
        $found = [];
        foreach ($fields as $key => $field) {
            if (!is_array($field)) {
                continue;
            }
            $isUpload = in_array($field['type'] ?? null, ['file', 'filepond'], true)
                || (isset($field['filesize']) && isset($field['accept']));
            if ($isUpload && !empty($field['validate']['required']) && empty($field['validate']['ignore'])) {
                $field['name'] = $field['name'] ?? $key;
                $found[] = $field;
            }
            if (isset($field['fields']) && is_array($field['fields'])) {
                array_push($found, ...$this->requiredUploadFields($field['fields']));
            }
        }

        return $found;
    }

    /**
     * The fields of a `conditional` field are only rendered when its `condition` is true. Evaluate the
     * same condition against the submitted values, the way the template does, and mark the fields of
     * every conditional that comes out false as `validate.ignore`. They are then neither validated nor
     * kept: a required field the visitor was never shown can't block the form, and a value posted for
     * it by hand never reaches the process actions.
     *
     * @return void
     */
    protected function ignoreHiddenConditionalFields(): void
    {
        $fields = $this->items['fields'] ?? null;
        if (!is_array($fields) || !$this->ignoreFalseConditionals($fields)) {
            return;
        }

        $data = $this->data->toArray();
        $this->items['fields'] = $fields;
        $this->blueprint = null;
        $this->setAllData($data);
    }

    /**
     * @param array $fields
     * @return bool True if any field was marked to be ignored.
     */
    protected function ignoreFalseConditionals(array &$fields): bool
    {
        $changed = false;
        foreach ($fields as &$field) {
            if (!is_array($field) || empty($field['fields']) || !is_array($field['fields'])) {
                continue;
            }

            if (($field['type'] ?? null) === 'conditional' && isset($field['condition'])
                && !$this->evaluateCondition((string) $field['condition'])) {
                Blueprint::addPropertyRecursive($field, 'validate', ['ignore' => true]);
                $changed = true;

                continue;
            }

            $changed = $this->ignoreFalseConditionals($field['fields']) || $changed;
        }
        unset($field);

        return $changed;
    }

    /**
     * Same evaluation as templates/forms/fields/conditional/conditional.html.twig: the sandboxed
     * `evaluate()`, with `'true'` and `'false'` read as booleans. A condition that fails to render
     * counts as true, so its fields keep being validated as before.
     *
     * @param string $condition
     * @return bool
     */
    protected function evaluateCondition(string $condition): bool
    {
        $grav = Grav::instance();
        $vars = ['form' => $this];
        // Twig only gets `page` when the page renders, and the template's condition can use it.
        if (isset($grav['page'])) {
            $vars['page'] = $grav['page'];
        }

        try {
            $value = $grav['twig']->processString('{{ ' . $condition . ' }}', $vars);
        } catch (\Throwable $e) {
            $grav['log']->warning(sprintf("Form '%s': conditional field condition failed: %s", $this->name, $e->getMessage()));

            return true;
        }

        if ($value === 'true') {
            return true;
        }
        if ($value === 'false') {
            return false;
        }

        return (bool) $value;
    }

    /**
     * @return void
     */
    public function legacyUploads()
    {
        // Get flash object in order to save the files.
        $flash = $this->getFlash();
        $queue = $verify = $flash->getLegacyFiles();

        if (!$queue) {
            return;
        }

        $grav = Grav::instance();

        /** @var Uri $uri */
        $uri = $grav['uri'];

        // Get POST data and decode JSON fields into arrays
        $post = $uri->post();
        $post['data'] = $this->decodeData($post['data'] ?? []);

        // Allow plugins to implement additional / alternative logic
        $grav->fireEvent('onFormStoreUploads', new Event(['form' => $this, 'queue' => &$queue, 'post' => $post]));

        $modified = $queue !== $verify;

        if (!$modified) {
            // Fill file fields just like before.
            foreach ($queue as $key => $files) {
                foreach ($files as $destination => $file) {
                    unset($files[$destination]['tmp_name']);
                }

                $this->setImageField($key, $files);
            }
        } else {
            user_error('Event onFormStoreUploads is deprecated.', E_USER_DEPRECATED);

            if (is_array($queue)) {
                foreach ($queue as $key => $files) {
                    foreach ($files as $destination => $file) {
                        $filesystem = Filesystem::getInstance();
                        $folder = $filesystem->dirname($destination);

                        if (!is_dir($folder) && !@mkdir($folder, 0777, true) && !is_dir($folder)) {
                            $grav = Grav::instance();
                            throw new RuntimeException(sprintf($grav['language']->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_MOVE', null, true), '"' . $file['tmp_name'] . '"', $destination));
                        }

                        if (!rename($file['tmp_name'], $destination)) {
                            $grav = Grav::instance();
                            throw new RuntimeException(sprintf($grav['language']->translate('PLUGIN_FORM.FILEUPLOAD_UNABLE_TO_MOVE', null, true), '"' . $file['tmp_name'] . '"', $destination));
                        }

                        if (file_exists($file['tmp_name'] . '.yaml')) {
                            unlink($file['tmp_name'] . '.yaml');
                        }

                        unset($files[$destination]['tmp_name']);
                    }

                    $this->setImageField($key, $files);
                }
            }

            $flash->clearFiles();
        }
    }

    /**
     * @param string $path
     * @return string
     */
    public function getPagePathFromToken($path)
    {
        return Utils::getPagePathFromToken($path, $this->getPage());
    }

    /**
     * @return Route|null
     */
    public function getFileUploadAjaxRoute(): ?Route
    {
        $route = Uri::getCurrentRoute()->withExtension('json')->withGravParam('task', 'file-upload');

        return $route;
    }

    /**
     * @param string|null $field
     * @param string|null $filename
     * @return Route|null
     */
    public function getFileDeleteAjaxRoute($field = null, $filename = null): ?Route
    {
        $route = Uri::getCurrentRoute()->withExtension('json')->withGravParam('task', 'file-remove');

        return $route;
    }

    /**
     * @param int|null $code
     * @return int|mixed
     */
    public function responseCode($code = null)
    {
        if ($code) {
            $this->response_code = $code;
        }
        return $this->response_code;
    }

    /**
     * @return array
     */
    public function doSerialize()
    {
        return $this->doTraitSerialize() + [
                'items' => $this->items,
                'message' => $this->message,
                'status' => $this->status,
                'header_data' => $this->header_data,
                'rules' => $this->rules,
                'values' => $this->values->toArray(),
                'page' => $this->page
            ];
    }

    /**
     * @param array $data
     * @return void
     */
    public function doUnserialize(array $data)
    {
        $this->items = $data['items'];
        $this->message = $data['message'];
        $this->status = $data['status'];
        $this->header_data = $data['header_data'];
        $this->rules = $data['rules'];
        $this->values = new Data($data['values']);
        $this->page = $data['page'];

        // Backwards compatibility.
        $defaults = [
            'name' => $this->items['name'],
            'id' => $this->items['id'],
            'uniqueid' => $this->items['uniqueid'] ?? null,
            'data' => []
        ];

        $this->doTraitUnserialize($data + $defaults);
    }

    /**
     * Is this upload an SVG, by any extension of its name or by its last extension's type?
     *
     * @param string $filename Name the file is stored under
     * @param string $mime Type of the last extension
     * @param string $file Path to the uploaded file
     * @return bool
     */
    protected static function isSvgUpload(string $filename, string $mime, string $file): bool
    {
        if (Utils::contains($mime, 'svg', false)) {
            return true;
        }
        if (method_exists(Security::class, 'isSvgFile')) {
            return Security::isSvgFile($filename, $file);
        }

        // Grav 1.7 core has no Security::isSvgFile(); this is the same rule.
        $extensions = array_map('mb_strtolower', array_slice(explode('.', Utils::basename($filename)), 1));
        if (!in_array('svg', $extensions, true)) {
            return false;
        }
        $head = ltrim(static::readHead($file), "\xEF\xBB\xBF\xFE\xFF\0 \t\r\n");

        return $head === '' || $head[0] === '<';
    }

    /**
     * Does the file start with markup (`<`), once a byte order mark and whitespace are skipped?
     *
     * @param string $file
     * @return bool
     */
    protected static function startsWithMarkup(string $file): bool
    {
        $head = ltrim(static::readHead($file), "\xEF\xBB\xBF\xFE\xFF\0 \t\r\n\f");

        return $head !== '' && $head[0] === '<';
    }

    /**
     * Can a form upload be stored in this folder? Only inside user/, or inside the
     * form-uploads folder of cache/ or tmp/, and never in a folder Twig loads templates
     * from (every file there is template code, whatever its extension, and a theme
     * template can include it by name), nor in the configuration, environment, account,
     * theme, plugin or blueprint folders. The rest of cache/ and tmp/ is where Grav and
     * plugins keep compiled code, cached objects, locks and saved state under names
     * that can be worked out in advance, so uploads never go there.
     *
     * @param string $folder A path relative to the Grav root, an absolute path or a stream.
     * @return bool
     */
    public static function isAllowedUploadFolder(string $folder): bool
    {
        $grav = Grav::instance();

        /** @var UniformResourceLocator $locator */
        $locator = $grav['locator'];

        try {
            if ($locator->isStream($folder)) {
                $folder = (string) $locator->findResource($folder, true, true);
            }
            $user = (string) $locator->findResource('user://', true);
            $scratch = array_values(array_filter([
                (string) $locator->findResource('cache://', true, true),
                (string) $locator->findResource('tmp://', true, true),
            ]));

            $twig = $grav['twig'];
            $twig->init();
            $templates = (array) $twig->twig_paths;
            $loader = $twig->loader();
            foreach ($loader->getNamespaces() as $namespace) {
                $templates = array_merge($templates, $loader->getPaths($namespace));
            }
        } catch (\Throwable $e) {
            return false;
        }

        return static::uploadFolderAllowed($folder, $user, $templates, $scratch);
    }

    /**
     * A name for an upload that no file in the folder has yet: the name itself when
     * it's free, otherwise the name with a date prefix, plus a counter if that's taken too.
     *
     * @param string $folder
     * @param string $filename
     * @param string|null $prefix Defaults to the current date and time (YmdHis).
     * @return string
     */
    public static function freeUploadName(string $folder, string $filename, ?string $prefix = null): string
    {
        $folder = rtrim($folder, '/');
        if (!file_exists($folder . '/' . $filename)) {
            return $filename;
        }

        $prefix = $prefix ?? date('YmdHis');
        $candidate = $prefix . '-' . $filename;
        for ($i = 2; file_exists($folder . '/' . $candidate); $i++) {
            $candidate = $prefix . '-' . $i . '-' . $filename;
        }

        return $candidate;
    }

    /**
     * The check behind {@see isAllowedUploadFolder()}, on paths given to it.
     *
     * @param string $folder
     * @param string $userRoot
     * @param array $templatePaths
     * @param array $scratchRoots The cache and tmp folders.
     * @return bool
     */
    public static function uploadFolderAllowed(string $folder, string $userRoot, array $templatePaths, array $scratchRoots = []): bool
    {
        $folder = static::normalizeFolder($folder);
        if ($folder === '' || static::inTemplateFolder($folder, $templatePaths)) {
            return false;
        }

        foreach ($scratchRoots as $root) {
            $root = is_string($root) ? static::normalizeFolder($root) : '';
            if ($root === '' || !str_starts_with($folder, $root . '/')) {
                continue;
            }

            // Only the folder kept for form uploads: everything else in cache/ and tmp/
            // belongs to Grav and plugins, which read their files back by name.
            return (bool) preg_match('#^' . preg_quote(static::SCRATCH_UPLOAD_FOLDER, '#') . '(?:/|$)#', substr($folder, strlen($root) + 1));
        }

        $userRoot = static::normalizeFolder($userRoot);
        if ($userRoot === '' || !str_starts_with($folder, $userRoot . '/')) {
            return false;
        }

        $relative = substr($folder, strlen($userRoot) + 1);

        // Folders Grav reads configuration, environments and accounts from.
        if (preg_match('#^(?:config|env|accounts)(?:/|$)#', $relative)) {
            return false;
        }

        // Folders Grav loads code, templates and blueprints from: every theme and plugin, enabled or not.
        if (preg_match('#^(?:themes|plugins|blueprints)(?:/|$)#', $relative)) {
            return false;
        }

        return true;
    }

    /**
     * Is a normalized folder one of the Twig template folders, or inside one?
     *
     * @param string $folder
     * @param array $templatePaths
     * @return bool
     */
    protected static function inTemplateFolder(string $folder, array $templatePaths): bool
    {
        foreach ($templatePaths as $path) {
            $path = is_string($path) ? static::normalizeFolder($path) : '';
            if ($path !== '' && ($folder === $path || str_starts_with($folder, $path . '/'))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Absolute, lower-cased path of a folder that may not exist yet: a relative path
     * is taken from the Grav root, `.` and `..` are resolved, and the deepest part
     * that exists goes through realpath(), so a symlink is matched by where it leads.
     *
     * @param string $path
     * @return string
     */
    protected static function normalizeFolder(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        if ($path === '') {
            return '';
        }
        if (!preg_match('#^(?:[a-z]:)?/#i', $path)) {
            $path = (defined('GRAV_ROOT') ? GRAV_ROOT : getcwd()) . '/' . $path;
        }
        preg_match('#^(?:[a-z]:)?/#i', $path, $match);
        $prefix = $match[0];

        $parts = [];
        foreach (explode('/', substr($path, strlen($prefix))) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        $missing = [];
        while (($real = realpath($prefix . implode('/', $parts))) === false && $parts) {
            array_unshift($missing, array_pop($parts));
        }
        $base = $real !== false ? str_replace('\\', '/', $real) : $prefix;

        return strtolower(rtrim(rtrim($base, '/') . '/' . implode('/', $missing), '/'));
    }

    /**
     * @param string $file
     * @return string
     */
    private static function readHead(string $file): string
    {
        return is_file($file) ? (string)file_get_contents($file, false, null, 0, 1024) : '';
    }

    /**
     * Get the configured max file size in bytes
     *
     * @param bool $mbytes return size in MB
     * @return int
     */
    public static function getMaxFilesize($mbytes = false)
    {
        $config = Grav::instance()['config'];

        $system_filesize = 0;
        $form_filesize = $config->get('plugins.form.files.filesize', 0);
        $upload_limit = (int) Utils::getUploadLimit();

        if ($upload_limit > 0) {
            $system_filesize = intval($upload_limit / static::BYTES_TO_MB);
        }

        if ($form_filesize > $system_filesize || $form_filesize == 0) {
            $form_filesize = $system_filesize;
        }

        if ($mbytes) {
            return $form_filesize * static::BYTES_TO_MB;
        }

        return $form_filesize;
    }

    /**
     * @param callable $callable
     * @return void
     */
    protected function sendJsonResponse(callable $callable)
    {
        $grav = Grav::instance();

        /** @var Uri $uri */
        $uri  = $grav['uri'];

        // Get POST data and decode JSON fields into arrays
        $post = $uri->post();
        $post['data'] = $this->decodeData($post['data'] ?? []);

        if (!empty($post['__unique_form_id__'])) {
            $this->setUniqueId($post['__unique_form_id__']);
        }

        if (empty($post['form-nonce']) || !Utils::verifyNonce($post['form-nonce'], 'form')) {
            throw new RuntimeException('Bad Request: Nonce is missing or invalid', 400);
        }

        $this->values = new Data($post);

        try {
            $json_response = $callable($post);
        } catch (LengthException $e) {
            http_response_code(400);
            $json_response = [
                'status' => 'error',
                'message' => $grav['language']->translate('PLUGIN_FORM.FORM_STATE_TOO_LARGE', null, true)
            ];
        }

        // Return JSON
        header('Content-Type: application/json');
        echo json_encode($json_response);
        exit;
    }

    /**
     * Remove uploaded file from flash object.
     *
     * @param string $filename
     * @param string|null $field
     * @return void
     */
    protected function removeFlashUpload(string $filename, ?string $field = null)
    {
        $flash = $this->getFlash();
        $flash->removeFile($filename, $field);
        $this->saveFlash($flash);
    }

    /**
     * Save the flash object. Form state over the size or depth limit of the flash storage is refused with a
     * LengthException, which sendJsonResponse() answers as a Bad Request.
     *
     * @param FormFlash $flash
     * @return void
     */
    protected function saveFlash(FormFlash $flash): void
    {
        try {
            $flash->save();
        } catch (RuntimeException $e) {
            throw new LengthException('Form state is too large or nested too deep', 400, $e);
        }
    }

    /**
     * Store updated data into flash object.
     *
     * @param array $data
     * @return void
     */
    protected function updateFlashData(array $data)
    {
        // Store updated data into flash.
        $flash = $this->getFlash();

        // Check special case where there are no changes made to the form.
        if (!$flash->exists() && $data === $this->header_data) {
            return;
        }

        $this->setAllData($flash->getData() ?? []);

        $this->data->merge($data);

        $flash->setData($this->data->toArray());
        $this->saveFlash($flash);
    }

    /**
     * @param array $data
     * @param array $files
     * @return void
     */
    protected function doSubmit(array $data, array $files)
    {
        return;
    }

    /**
     * @param array $fields
     * @return array
     */
    protected function processFields($fields)
    {
        $types = Grav::instance()['plugins']->formFieldTypes;

        $return = [];
        foreach ($fields as $key => $value) {
            // Default to text if not set
            if (!isset($value['type'])) {
                $value['type'] = 'text';
            }

            // Manually merging the field types
            if ($types !== null && array_key_exists($value['type'], $types)) {
                $value += $types[$value['type']];
            }

            // Fix numeric indexes
            if (is_numeric($key) && isset($value['name'])) {
                $key = $value['name'];
            }

            // Recursively process children
            if (isset($value['fields']) && is_array($value['fields'])) {
                $value['fields'] = $this->processFields($value['fields']);
            }

            $return[$key] = $value;
        }

        return $return;
    }

    /**
     * @param string $key
     * @param array $files
     * @return void
     */
    protected function setImageField($key, $files)
    {
        $field = $this->data->blueprints()->schema()->get($key);

        if (isset($field['type']) && !empty($field['array'])) {
            $this->data->set($key, $files);
        }
    }

    /**
     * Decode data
     *
     * @param array $data
     * @return array
     */
    protected function decodeData($data)
    {
        if (!is_array($data)) {
            return [];
        }

        // Decode JSON encoded fields and merge them to data.
        if (isset($data['_json'])) {
            $data = array_replace_recursive($data, $this->jsonDecode($data['_json']));
            unset($data['_json']);
        }

        $data = $this->cleanDataKeys($data);

        return $data;
    }

    /**
     * Decode [] in the data keys
     *
     * @param array $source
     * @return array
     */
    protected function cleanDataKeys($source = [])
    {
        $out = [];

        if (is_array($source)) {
            foreach ($source as $key => $value) {
                $key = str_replace(['%5B', '%5D'], ['[', ']'], $key);
                if (is_array($value)) {
                    $out[$key] = $this->cleanDataKeys($value);
                } else {
                    $out[$key] = $value;
                }
            }
        }

        return $out;
    }

    /**
     * Internal method to normalize the $_FILES array
     *
     * @param array  $data $_FILES starting point data
     * @param string $key
     * @return object a new Object with a normalized list of files
     */
    protected function normalizeFiles($data, $key = '')
    {
        $files = new stdClass();
        $files->field = $key;
        $files->file = new stdClass();

        foreach ($data as $fieldName => $fieldValue) {
            // Since Files Upload are always happening via Ajax
            // we are not interested in handling `multiple="true"`
            // because they are always handled one at a time.
            // For this reason we normalize the value to string,
            // in case it is arriving as an array.
            $value = (array) Utils::getDotNotation($fieldValue, $key);
            $files->file->{$fieldName} = array_shift($value);
        }

        return $files;
    }
}
