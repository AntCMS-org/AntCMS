<?php

/**
 * Copyright 2026 AntCMS
 */

use AntCMS\AntYaml;
use AntCMS\Config;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    public function testSaveConfigFailed(): void
    {
        $path = $this->tempConfigPath();
        Config::setSourcePath($path);

        try {
            $badConfig = [
                'cacheMode' => 'none',
            ];

            try {
                $result = Config::saveConfig($badConfig);
            } catch (Exception $exception) {
                $result = $exception;
            }

            $this->assertNotTrue($result);
            $this->assertFileDoesNotExist($path);
        } finally {
            $this->restoreConfig($path);
        }
    }

    public function testSaveConfigPassed(): void
    {
        $path = $this->tempConfigPath();
        Config::setSourcePath($path);

        try {
            $currentConfig = Config::get();

            try {
                $result = Config::saveConfig($currentConfig);
            } catch (Exception $exception) {
                $result = $exception;
            }

            $this->assertTrue($result);
            $this->assertFileExists($path);
        } finally {
            $this->restoreConfig($path);
        }
    }

    public function testMissingNestedKeysFilledFromDefaults(): void
    {
        $path = $this->useTempConfig([
            'siteInfo' => ['title' => 'Custom'],
            'performance' => [
                'compressTextAssets' => false,
                'allowedCacheMethods' => ['filesystem'],
            ],
        ]);

        try {
            $this->assertSame('Custom', Config::get('siteInfo.title'));
            $this->assertFalse(Config::get('performance.compressTextAssets'));
            $this->assertSame(85, Config::get('performance.imageQuality'));
            $this->assertSame('auto', Config::get('performance.cacheMode'));
            $this->assertSame(['filesystem'], Config::get('performance.allowedCacheMethods'));
        } finally {
            $this->restoreConfig($path);
        }
    }

    public function testAdapterMisspellingsNormalisedAndUnknownsPreserved(): void
    {
        $path = $this->useTempConfig([
            'performance' => [
                'allowedCacheMethods' => ['acpu', 'php_files', 'custom'],
            ],
        ]);

        try {
            $this->assertSame(['apcu', 'php_file', 'custom'], Config::get('performance.allowedCacheMethods'));
        } finally {
            $this->restoreConfig($path);
        }
    }

    public function testStrictSaveRejectsMissingNestedKey(): void
    {
        $path = $this->tempConfigPath();
        Config::setSourcePath($path);

        try {
            $config = Config::get();
            unset($config['performance']['cacheMode']);

            try {
                Config::saveConfig($config);
                $result = true;
            } catch (Exception $exception) {
                $result = $exception;
            }

            $this->assertInstanceOf(Exception::class, $result);
            $this->assertFileDoesNotExist($path);
        } finally {
            $this->restoreConfig($path);
        }
    }

    public function testDerivedConstants(): void
    {
        $path = $this->useTempConfig([
            'baseUrl' => 'example.com/',
            'performance' => [
                'allowedCacheMethods' => ['acpu'],
            ],
        ]);

        try {
            $derived = Config::derivedConstants();
            $this->assertSame('example.com', $derived['baseUrl']);
            $this->assertSame(['apcu'], $derived['allowedCacheMethods']);
            $this->assertSame(85, $derived['imageQuality']);
            $this->assertSame('Default', $derived['activeTheme']);
            $this->assertStringEndsWith('Themes' . DIRECTORY_SEPARATOR . 'Default', $derived['pathCurrentTheme']);
        } finally {
            $this->restoreConfig($path);
        }
    }

    public function testSchemeFor(): void
    {
        $httpsPath = $this->useTempConfig(['forceHttps' => true]);
        try {
            $this->assertSame('https', Config::schemeFor('http'));
        } finally {
            $this->restoreConfig($httpsPath);
        }

        $path = $this->useTempConfig(['forceHttps' => false]);
        try {
            $this->assertSame('http', Config::schemeFor('http'));
        } finally {
            $this->restoreConfig($path);
        }
    }

    public function testGenerateConfigWithoutHttpHost(): void
    {
        $path = $this->tempConfigPath();
        $httpHost = $_SERVER['HTTP_HOST'] ?? null;
        $phpSelf = $_SERVER['PHP_SELF'] ?? null;
        unset($_SERVER['HTTP_HOST']);
        $_SERVER['PHP_SELF'] = '/index.php';
        Config::setSourcePath($path);

        try {
            Config::generateConfig();
            $this->assertStringStartsWith('localhost', (string) Config::get('baseUrl'));
            $this->assertSame(['apcu', 'php_file', 'filesystem'], Config::get('performance.allowedCacheMethods'));
            $this->assertSame('auto', Config::get('performance.cacheMode'));
        } finally {
            $this->restoreConfig($path);
            if ($httpHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $httpHost;
            }
            if ($phpSelf === null) {
                unset($_SERVER['PHP_SELF']);
            } else {
                $_SERVER['PHP_SELF'] = $phpSelf;
            }
        }
    }

    private function tempConfigPath(): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'antcms-config-' . bin2hex(random_bytes(8)) . '.yaml';
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function useTempConfig(array $raw): string
    {
        $path = $this->tempConfigPath();
        AntYaml::saveFile($path, $raw);
        Config::setSourcePath($path);
        return $path;
    }

    private function restoreConfig(string $path): void
    {
        Config::setSourcePath(null);
        if (is_file($path)) {
            unlink($path);
        }
    }
}
