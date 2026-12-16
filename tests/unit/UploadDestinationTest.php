<?php

use Grav\Plugin\Form\Form;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UploadDestinationTest extends TestCase
{
    private static string $root;

    public static function setUpBeforeClass(): void
    {
        self::$root = sys_get_temp_dir() . '/form-dest-' . bin2hex(random_bytes(4));
        foreach (['user/themes/quark/templates/partials', 'user/themes/quark/images', 'user/plugins/blog/templates',
                     'user/plugins/blog/admin/templates', 'user/data', 'user/pages/01.home', 'system/templates', 'outside', 'cache/twig', 'tmp/forms'] as $dir) {
            mkdir(self::$root . '/' . $dir, 0777, true);
        }
        symlink(self::$root . '/user/themes/quark/templates', self::$root . '/user/data/linked');
    }

    #[DataProvider('allowed')]
    public function testAllowedFolders(string $folder): void
    {
        self::assertTrue($this->check($folder));
    }

    public static function allowed(): array
    {
        return [
            'page folder' => ['user/pages/01.home'],
            'data folder' => ['user/data/uploads'],
            'folder not created yet' => ['user/data/not/yet/created'],
            'self@ style page subfolder' => ['user/pages/01.home/uploads'],
            'data folder with a config-like name' => ['user/data/config'],
            'page folder named like an account' => ['user/pages/accounts'],
            'folder starting like a refused one' => ['user/configuration'],
            'images folder' => ['user/images/uploads'],
            'cache form-uploads folder' => ['cache/form-uploads'],
            'cache form-uploads subfolder not created yet' => ['cache/form-uploads/resumes'],
            'tmp form-uploads subfolder' => ['tmp/form-uploads/applications'],
        ];
    }

    #[DataProvider('refused')]
    public function testRefusedFolders(string $folder): void
    {
        self::assertFalse($this->check($folder));
    }

    public static function refused(): array
    {
        return [
            'theme templates' => ['user/themes/quark/templates'],
            'theme templates subfolder' => ['user/themes/quark/templates/partials'],
            'templates of a theme not active' => ['user/themes/other/templates/new'],
            'plugin templates' => ['user/plugins/blog/templates'],
            'nested plugin templates' => ['user/plugins/blog/admin/templates'],
            'registered Twig namespace' => ['user/themes/quark/images'],
            'core templates' => ['system/templates'],
            'outside user' => ['outside'],
            'user root' => ['user'],
            'dot-dot out of user' => ['user/data/../../outside'],
            'dot-dot into templates' => ['user/data/../themes/quark/templates'],
            'symlink into templates' => ['user/data/linked'],
            'absolute path elsewhere' => ['/etc'],
            'config folder' => ['user/config'],
            'config subfolder' => ['user/config/system'],
            'config folder named like a file' => ['user/config/system/debugger/enabled/x.yaml'],
            'environment folder' => ['user/env'],
            'environment subfolder' => ['user/env/example.com/config'],
            'accounts folder' => ['user/accounts'],
            'accounts subfolder' => ['user/accounts/avatars'],
            'config folder in capitals' => ['user/CONFIG/system'],
            'dot-dot into config' => ['user/data/../config/system'],
            'themes folder' => ['user/themes'],
            'theme folder' => ['user/themes/quark'],
            'theme subfolder' => ['user/themes/quark/uploads'],
            'plugins folder' => ['user/plugins'],
            'plugin folder' => ['user/plugins/blog/files'],
            'blueprints folder' => ['user/blueprints'],
            'blueprints subfolder' => ['user/blueprints/pages'],
            'cache root' => ['cache'],
            'tmp root' => ['tmp'],
            'compiled cache' => ['cache/compiled'],
            'compiled config cache' => ['cache/compiled/config'],
            'Twig cache' => ['cache/twig/ab'],
            'Doctrine cache' => ['cache/doctrine/abc123'],
            'Twig cache in capitals' => ['cache/TWIG'],
            'form state in tmp' => ['tmp/forms/session/form'],
            'dot-dot out of cache' => ['cache/applications/../../outside'],
            'dot-dot from cache into config' => ['cache/../user/config'],
            'dot-dot from cache into compiled' => ['cache/applications/../compiled'],
            'folder next to cache' => ['cache-old/applications'],
            'cache folder outside form-uploads' => ['cache/applications'],
            'tmp folder outside form-uploads' => ['tmp/uploads'],
            'cache folder named like a refused one' => ['cache/twiglets'],
            'plugin object cache' => ['cache/login/login_attempts/@/X/B'],
            'plugin cache folder' => ['cache/api'],
            'core object cache' => ['cache/grav/abc123/g-def456/A/B'],
            'job lock folder' => ['tmp/scheduler'],
            'captcha token folder' => ['tmp/cap/t/ab'],
            'folder starting like form-uploads' => ['cache/form-uploads-old'],
            'form-uploads below another folder' => ['cache/login/form-uploads'],
            'dot-dot out of form-uploads' => ['cache/form-uploads/../login/login_attempts'],
        ];
    }

    private function check(string $folder): bool
    {
        $path = $folder[0] === '/' ? $folder : self::$root . '/' . $folder;
        $templates = [self::$root . '/user/themes/quark/templates', self::$root . '/user/themes/quark/images', self::$root . '/system/templates'];

        return Form::uploadFolderAllowed($path, self::$root . '/user', $templates, [self::$root . '/cache', self::$root . '/tmp']);
    }
}
