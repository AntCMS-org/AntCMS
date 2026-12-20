<?php

declare(strict_types=1);

/**
 * Copyright 2026 AntCMS
 */

use AntCMS\AntYaml;
use AntCMS\Assets;
use AntCMS\Config;
use HostByBelle\CompressionBuffer;
use PHPUnit\Framework\TestCase;

class AssetsTest extends TestCase
{
    private string $testAsset = PATH_THEMES . DIRECTORY_SEPARATOR . 'Default' . DIRECTORY_SEPARATOR . 'Assets' . DIRECTORY_SEPARATOR . 'TinyZoom.js';
    private string $testImage = PATH_THEMES . DIRECTORY_SEPARATOR . 'Default' . DIRECTORY_SEPARATOR . 'Assets' . DIRECTORY_SEPARATOR . 'exampleImage.jpg';
    private ?string $acceptEncoding = null;

    protected function setUp(): void
    {
        $this->acceptEncoding = $_SERVER['HTTP_ACCEPT_ENCODING'] ?? null;
        $_SERVER['HTTP_ACCEPT_ENCODING'] = 'gzip';
        CompressionBuffer::setUp();
    }

    protected function tearDown(): void
    {
        if ($this->acceptEncoding === null) {
            unset($_SERVER['HTTP_ACCEPT_ENCODING']);
        } else {
            $_SERVER['HTTP_ACCEPT_ENCODING'] = $this->acceptEncoding;
        }
        CompressionBuffer::disable();
        CompressionBuffer::setUp();
    }

    public function testTextAssetDecision(): void
    {
        $plan = Assets::decide($this->testAsset);

        $this->assertSame($this->testAsset, $plan['path']);
        $this->assertSame('text/javascript', $plan['contentType']);
        $this->assertSame('text', $plan['category']);
        $this->assertSame('gzip', $plan['encoding']);
        $this->assertNull($plan['quality']);
        $this->assertTrue($plan['sendEtag']);
        $this->assertNotEmpty($plan['etag']);
    }

    public function testEmptyEncodingChoiceIsIdentity(): void
    {
        unset($_SERVER['HTTP_ACCEPT_ENCODING']);
        CompressionBuffer::setUp();

        $plan = Assets::decide($this->testAsset);

        $this->assertSame('text', $plan['category']);
        $this->assertSame('identity', $plan['encoding']);
    }

    public function testPlainAssetDecision(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'antcms-asset-');
        $this->assertIsString($path);
        file_put_contents($path, "\x00\x01\x02\x03\xff\xfe");

        try {
            $plan = Assets::decide($path);

            $this->assertSame('plain', $plan['category']);
            $this->assertSame('identity', $plan['encoding']);
            $this->assertNull($plan['quality']);
            $this->assertNotEmpty($plan['etag']);
        } finally {
            unlink($path);
        }
    }

    public function testImageAssetDecision(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('GD is required for image compression decisions');
        }

        $plan = Assets::decide($this->testImage);

        $this->assertSame('image', $plan['category']);
        $this->assertSame('identity', $plan['encoding']);
        $this->assertSame(IMAGE_QUALITY, $plan['quality']);
        $this->assertNotEmpty($plan['etag']);
    }

    public function testContentsEncodesTextInline(): void
    {
        if (!function_exists('gzencode')) {
            $this->markTestSkipped('zlib is required for inline text encoding');
        }

        $plan = Assets::decide($this->testAsset);
        $contents = Assets::contents($plan);

        $this->assertNotSame(file_get_contents($this->testAsset), $contents);
        $this->assertSame(file_get_contents($this->testAsset), gzdecode($contents));
    }

    public function testContentsReturnsRawBytesWhenEncodingIdentity(): void
    {
        $plan = Assets::decide($this->testAsset);
        $plan['encoding'] = 'identity';

        $this->assertSame(file_get_contents($this->testAsset), Assets::contents($plan));
    }

    public function testTextCompressionDisabledByConfig(): void
    {
        $configPath = $this->useTempConfig([
            'performance' => ['compressTextAssets' => false],
        ]);

        try {
            $plan = Assets::decide($this->testAsset);

            $this->assertSame('plain', $plan['category']);
            $this->assertSame('identity', $plan['encoding']);
            $this->assertStringEndsWith('asset', $plan['etag']);
        } finally {
            $this->restoreTempConfig($configPath);
        }
    }

    public function testImageCompressionDisabledByConfig(): void
    {
        if (!extension_loaded('gd')) {
            $this->markTestSkipped('GD is required for image compression decisions');
        }

        $configPath = $this->useTempConfig([
            'performance' => ['compressImageAssets' => false],
        ]);

        try {
            $plan = Assets::decide($this->testImage);

            $this->assertSame('plain', $plan['category']);
            $this->assertNull($plan['quality']);
        } finally {
            $this->restoreTempConfig($configPath);
        }
    }

    public function testSvgIsTextCategory(): void
    {
        $path = $this->tempAssetPath('.svg');
        file_put_contents($path, '<svg xmlns="http://www.w3.org/2000/svg"></svg>');

        try {
            $plan = Assets::decide($path);

            $this->assertSame('image/svg+xml', $plan['contentType']);
            $this->assertSame('text', $plan['category']);
        } finally {
            unlink($path);
        }
    }

    public function testUppercaseExtensionIsTextCategory(): void
    {
        $path = $this->tempAssetPath('.JS');
        file_put_contents($path, 'console.log(1);');

        try {
            $plan = Assets::decide($path);

            $this->assertSame('text/javascript', $plan['contentType']);
            $this->assertSame('text', $plan['category']);
        } finally {
            unlink($path);
        }
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function useTempConfig(array $raw): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'antcms-config-' . bin2hex(random_bytes(8)) . '.yaml';
        AntYaml::saveFile($path, $raw);
        Config::setSourcePath($path);
        return $path;
    }

    private function restoreTempConfig(string $path): void
    {
        Config::setSourcePath(null);
        if (is_file($path)) {
            unlink($path);
        }
    }

    private function tempAssetPath(string $suffix): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'antcms-asset-' . bin2hex(random_bytes(8)) . $suffix;
    }
}
