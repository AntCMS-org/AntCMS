<?php

/**
 * Copyright 2026 AntCMS
 */

namespace AntCMS;

use Exception;

class Config
{
    private static ?string $sourcePath = null;

    /** @var array<string, mixed>|null */
    private static ?array $config = null;

    /**
     * The config file behind this module. Defaults to PATH_CONFIG; tests point it at a temp file.
     */
    public static function sourcePath(): string
    {
        return self::$sourcePath ?? PATH_CONFIG;
    }

    public static function setSourcePath(?string $path): void
    {
        self::$sourcePath = $path;
        self::$config = null;
    }

    /**
     * Generates the default config file and saves it.
     */
    public static function generateConfig(): void
    {
        self::saveConfig(self::defaults());
    }

    /**
     * Retrieves the current configuration from the AntCMS config file.
     *
     * @param string|null $key The key of the configuration item to retrieve. Use dot notation to specify nested keys.
     * @return mixed The configuration array or a specific value if the key is specified.
     */
    public static function get(?string $key = null): mixed
    {
        $config = self::load();
        if (is_null($key)) {
            return $config;
        }
        foreach (explode('.', $key) as $segment) {
            if (is_array($config) && array_key_exists($segment, $config)) {
                $config = $config[$segment];
            } else {
                return null;
            }
        }
        return $config;
    }

    /**
     * Saves the AntCMS configuration
     *
     * @param array<mixed> $config The config data to be saved.
     * @throws exception
     */
    public static function saveConfig(array $config): bool
    {
        /** @var array<string, mixed> $config */
        $config = self::normalizeCacheMethods($config);
        self::assertComplete($config);

        $saved = AntYaml::saveFile(self::sourcePath(), $config);
        if ($saved) {
            self::$config = $config;
        }
        return $saved;
    }

    /**
     * Values bootstrap turns into constants, derived here so callers do not read the raw config structure.
     *
     * @return array{compressTextAssets: mixed, doOutputCompression: mixed, compressImageAssets: mixed, baseUrl: string, debugLevel: mixed, activeTheme: mixed, imageQuality: mixed, allowedCacheMethods: array<mixed>, pathCurrentTheme: string}
     */
    public static function derivedConstants(): array
    {
        $config = self::load();
        $performance = isset($config['performance']) && is_array($config['performance']) ? $config['performance'] : [];
        $allowedCacheMethods = $performance['allowedCacheMethods'] ?? ['apcu', 'php_file', 'filesystem'];
        $activeTheme = isset($config['activeTheme']) ? (string) $config['activeTheme'] : 'Default';

        return [
            'compressTextAssets' => $performance['compressTextAssets'] ?? true,
            'doOutputCompression' => $performance['doOutputCompression'] ?? true,
            'compressImageAssets' => $performance['compressImageAssets'] ?? true,
            'baseUrl' => rtrim(isset($config['baseUrl']) ? (string) $config['baseUrl'] : '', '/'),
            'debugLevel' => $config['debugLevel'] ?? 1,
            'activeTheme' => $activeTheme,
            'imageQuality' => $performance['imageQuality'] ?? 85,
            'allowedCacheMethods' => is_array($allowedCacheMethods) ? array_values($allowedCacheMethods) : [],
            'pathCurrentTheme' => PATH_THEMES . DIRECTORY_SEPARATOR . $activeTheme,
        ];
    }

    /**
     * The scheme for absolute URLs: https when forceHttps is on, otherwise the scheme the caller already has.
     */
    public static function schemeFor(string $currentScheme): string
    {
        return self::get('forceHttps') ? 'https' : $currentScheme;
    }

    /**
     * Loads the merged configuration once per process: defaults underneath the file, present values win.
     *
     * @return array<string, mixed>
     */
    private static function load(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }

        $raw = [];
        $path = self::sourcePath();
        if (is_file($path)) {
            $raw = AntYaml::parseFile($path);
        }

        self::$config = self::normalizeCacheMethods(self::mergeDefaults(self::defaults(), $raw));
        return self::$config;
    }

    /**
     * @return array<string, mixed>
     */
    private static function defaults(): array
    {
        $host = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : 'localhost';
        $scriptDir = dirname((string) ($_SERVER['PHP_SELF'] ?? 'index.php'));
        $baseUrl = $host . ($scriptDir === '.' ? '' : $scriptDir);

        return [
            'siteInfo' => [
                'title' => 'AntCMS',
            ],
            'performance' => [
                'doOutputCompression' => true,
                'compressTextAssets' => true,
                'compressImageAssets' => true,
                'imageQuality' => 85,
                'allowedCacheMethods' => ['apcu', 'php_file', 'filesystem'],
                'cacheMode' => 'auto',
            ],
            'forceHttps' => !Environment::isPHPDevServer(),
            'activeTheme' => 'Default',
            'debugLevel' => 1, // 0-2 at the moment
            'baseUrl' => $baseUrl,
            'embed' => [
                'allowed_domains' => ['youtube.com', 'twitter.com', 'github.com', 'vimeo.com', 'flickr.com', 'instagram.com', 'facebook.com'],
            ],
        ];
    }

    /**
     * Fills missing keys from defaults recursively; present values win and lists are replaced whole.
     *
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    private static function mergeDefaults(array $defaults, array $raw): array
    {
        $merged = $defaults;
        foreach ($raw as $key => $value) {
            if (array_key_exists($key, $merged) && is_array($merged[$key]) && is_array($value) && !array_is_list($merged[$key]) && !array_is_list($value)) {
                $merged[$key] = self::mergeDefaults($merged[$key], $value);
            } else {
                $merged[$key] = $value;
            }
        }
        return $merged;
    }

    /**
     * Maps the historical misspellings found in deployed configs onto the canonical adapter names.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function normalizeCacheMethods(array $config): array
    {
        if (!isset($config['performance']) || !is_array($config['performance']) || !isset($config['performance']['allowedCacheMethods']) || !is_array($config['performance']['allowedCacheMethods'])) {
            return $config;
        }

        $aliases = ['acpu' => 'apcu', 'php_files' => 'php_file'];
        $methods = [];
        foreach ($config['performance']['allowedCacheMethods'] as $method) {
            $method = is_string($method) ? ($aliases[$method] ?? $method) : $method;
            if (!in_array($method, $methods, true)) {
                $methods[] = $method;
            }
        }
        $config['performance']['allowedCacheMethods'] = $methods;
        return $config;
    }

    /**
     * Rejects saves missing any key present in the defaults, so a bad write fails here instead of warning on next boot.
     *
     * @param array<string, mixed> $config
     * @throws Exception
     */
    private static function assertComplete(array $config): void
    {
        foreach (self::requiredKeyPaths(self::defaults()) as $path) {
            $cursor = $config;
            foreach (explode('.', $path) as $segment) {
                if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                    throw new Exception("New config is missing the required {$path} key from its array!");
                }
                $cursor = $cursor[$segment];
            }
        }
    }

    /**
     * Dot paths of every leaf key in the defaults.
     *
     * @param array<string, mixed> $values
     * @return string[]
     */
    private static function requiredKeyPaths(array $values, string $prefix = ''): array
    {
        $paths = [];
        foreach ($values as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($value) && !array_is_list($value)) {
                $paths = [...$paths, ...self::requiredKeyPaths($value, $path)];
            } else {
                $paths[] = $path;
            }
        }
        return $paths;
    }
}
