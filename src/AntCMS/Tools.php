<?php

/**
 * Copyright 2026 AntCMS
 */

namespace AntCMS;

use Flight;
use HostByBelle\CompressionBuffer;
use Symfony\Component\Filesystem\Path;

class Tools
{
    /**
     * Repairs a URL by replacing backslashes with forward slashes and removing duplicate slashes.
     *
     * @param string $url The URL to repair. Note: this function will not work correctly if the URL provided has its own protocol (like https://).
     * @return string The repaired URL
     */
    public static function repairURL(string $url): string
    {
        $newURL = str_replace('\\\\', '/', $url);
        $newURL = str_replace('\\', '/', $newURL);

        return str_replace('//', '/', $newURL);
    }

    public static function convertFunctionalToFullPath(string $path): string
    {
        $pagePath = path::join(PATH_CONTENT, $path);

        if (is_dir($pagePath)) {
            $pagePath = Path::join($pagePath, '/index.md');
        } elseif (!str_ends_with($pagePath, ".md")) {
            $pagePath .= '.md';
        }

        return path::normalize($pagePath);
    }

    /**
     * @param string[] $required
     * @param mixed[] $actual
     */
    public static function valuesNotNull(array $required, array $actual): bool
    {
        return array_all($required, fn(string $key): bool => array_key_exists($key, $actual) && !is_null($actual[$key]));
    }

    /**
     * @return array<string, float>
     */
    public static function getPerformanceMetrics(): array
    {
        return [
            'elapsedTime' => round((hrtime(true) - START) / 1e+6, 2),
            'memoryUsage' => round(memory_get_peak_usage() / 1e+6, 2),
        ];
    }

    private static function createDebugLogLine(string $wording, bool|string|int $value): string
    {
        if (is_bool($value)) {
            $value = $value ? "enabled" : "disabled";
        }
        return "<dd>{$wording}: <strong>{$value}</strong></dd>";
    }

    public static function buildDebugInfo(): string
    {
        if (DEBUG_LEVEL === 0) {
            return '';
        }

        $performance = self::getPerformanceMetrics();

        // Performance info
        $result = "<dl><dt>Performance Metrics</dt>";
        $result .= self::createDebugLogLine('Time to process request', $performance['elapsedTime'] . " ms");
        $result .= self::createDebugLogLine('Memory usage', $performance['memoryUsage'] . " MB");

        if (DEBUG_LEVEL >= 2) {
            // System info
            $result .= "<dt>System Info</dt>";
            $result .= self::createDebugLogLine('Output compression', COMPRESS_OUTPUT);

            if (CompressionBuffer::isEnabled() && COMPRESS_OUTPUT) {
                $method = CompressionBuffer::getFirstMethodChoice();
                if ($method === 'br') {
                    $method = 'brotli';
                }
                $result .= self::createDebugLogLine('This page was compressed with', $method);
            }

            $result .= self::createDebugLogLine('Page output size', Flight::response()->getContentLength());
            $result .= self::createDebugLogLine('Asset compression', COMPRESS_TEXT_ASSETS);
            $result .= self::createDebugLogLine('Image compression', COMPRESS_IMAGES);
            $result .= self::createDebugLogLine('PHP version', PHP_VERSION);
        }

        return $result . "</dl>";
    }

    public static function getUri(): string
    {
        $url = Flight::request()->url;
        $pos = strpos($url, '?');

        if ($pos !== false) {
            return substr($url, 0, $pos);
        }

        return $url;
    }
}
