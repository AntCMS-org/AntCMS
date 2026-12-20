<?php

/**
 * Copyright 2026 AntCMS
 */

use AntCMS\Cache;
use AntCMS\Config;
use AntCMS\Twig;

define('START', hrtime(true));

$logFile = __DIR__ . DIRECTORY_SEPARATOR . 'php_error.log';
ini_set('log_errors', 1);
ini_set('error_log', $logFile);
ini_set('display_errors', '0');

set_error_handler(function ($errno, $errstr, $errfile, $errline): bool {
    if ((error_reporting() & $errno) === 0) {
        return false;
    }
    error_log(sprintf('Error: [%d] %s', $errno, $errstr));
    return true;
});

set_exception_handler(function (Throwable $throwable): void {
    $code = $throwable->getCode();
    $message = $throwable->getMessage();
    $file = $throwable->getFile();
    $line = $throwable->getLine();
    error_log(sprintf('Error: [%s] [%s] at [%s][%s]', $code, $message, $file, $line));
});

// Registering constants
const PATH_ROOT = __DIR__;
const PATH_CACHE = __DIR__ . DIRECTORY_SEPARATOR . 'Cache';
const PATH_CONFIG = __DIR__ . DIRECTORY_SEPARATOR . 'Config' . DIRECTORY_SEPARATOR . 'Config.yaml';
const PATH_CONTENT = __DIR__ . DIRECTORY_SEPARATOR . 'Content';
const PATH_THEMES = __DIR__ . DIRECTORY_SEPARATOR . 'Themes';
const PATH_PLUGINS = __DIR__ . DIRECTORY_SEPARATOR . 'Plugins';

// Load the Vendor autoloader
require_once __DIR__ . DIRECTORY_SEPARATOR . 'Vendor' . DIRECTORY_SEPARATOR . 'autoload.php';

// Setup and register AntLoader
$loader = new \AntCMS\AntLoader(['path' => PATH_CACHE . DIRECTORY_SEPARATOR . 'classMap.php']);
$loader->addNamespace('AntCMS\\', __DIR__ . DIRECTORY_SEPARATOR . 'AntCMS');
$loader->addNamespace('AntCMS\\Plugins\\', __DIR__ . DIRECTORY_SEPARATOR . 'Plugins');
$loader->checkClassMap();
$loader->register(true);

// First-time related checks
if (!file_exists(PATH_CONFIG)) {
    Config::generateConfig();
}

// Define config-related constants, derived by the Config module
$derived = Config::derivedConstants();
define('COMPRESS_TEXT_ASSETS', $derived['compressTextAssets']);
define('COMPRESS_OUTPUT', $derived['doOutputCompression']);
define('COMPRESS_IMAGES', $derived['compressImageAssets']);
define('BASE_URL', $derived['baseUrl']);
define('DEBUG_LEVEL', $derived['debugLevel']);
define('CURRENT_THEME', $derived['activeTheme']);
define('PATH_CURRENT_THEME', $derived['pathCurrentTheme']);
define('IMAGE_QUALITY', $derived['imageQuality']);

// Setup our cache adapter
Cache::setup($derived['allowedCacheMethods']);

// Setup our twig environment
Twig::registerTwig(null, $derived['activeTheme']);
