<?php

use Grav\Plugin\Form\Form;
use PHPUnit\Framework\TestCase;

class UploadNameTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/form-upload-name-' . bin2hex(random_bytes(4));
        mkdir($this->folder, 0777, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->folder . '/*') ?: []);
        rmdir($this->folder);
    }

    public function testFreeNameIsKept(): void
    {
        self::assertSame('photo.jpg', Form::freeUploadName($this->folder, 'photo.jpg', '20261210120000'));
    }

    public function testNameOfAnExistingFileGetsADatePrefix(): void
    {
        file_put_contents($this->folder . '/photo.jpg', 'page media');

        self::assertSame('20261210120000-photo.jpg', Form::freeUploadName($this->folder, 'photo.jpg', '20261210120000'));
    }

    public function testPrefixedNameThatIsTakenGetsACounter(): void
    {
        file_put_contents($this->folder . '/photo.jpg', 'page media');
        file_put_contents($this->folder . '/20261210120000-photo.jpg', 'an earlier upload');
        file_put_contents($this->folder . '/20261210120000-2-photo.jpg', 'another earlier upload');

        self::assertSame('20261210120000-3-photo.jpg', Form::freeUploadName($this->folder . '/', 'photo.jpg', '20261210120000'));
    }

    public function testDefaultPrefixIsTheDateAndTime(): void
    {
        file_put_contents($this->folder . '/photo.jpg', 'page media');

        self::assertMatchesRegularExpression('/^\d{14}-photo\.jpg$/', Form::freeUploadName($this->folder, 'photo.jpg'));
    }
}
