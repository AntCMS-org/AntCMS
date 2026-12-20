<?php

/**
 * Copyright 2026 AntCMS
 */

namespace AntCMS;

use Flight;
use HostByBelle\CompressionBuffer;
use Symfony\Contracts\Cache\ItemInterface;
use Throwable;

class Assets
{
    /**
     * @var string[]
     */
    private static array $textAssets = [
        'css',
        'html',
        'htm',
        'js',
        'xml',
        'md',
        'log',
        'json',
        'txt',
        'svg',
        'map',
    ];

    /**
     * Decides how an asset will be delivered: category, encoding, etag, and the headers they imply. Decided once per request.
     *
     * @return array{path: string, contentType: string, encoding: string, etag: string, category: string, quality: int|null, sendEtag: bool}
     */
    public static function decide(string $path): array
    {
        $contentType = self::getContentType($path);
        $isText = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::$textAssets, true) || str_starts_with($contentType, 'text/');
        $isImage = !$isText && Config::get('performance.compressImageAssets') && self::isCompressibleImage($path);

        $category = 'plain';
        $encoding = 'identity';
        $quality = null;
        if ($isText && Config::get('performance.compressTextAssets')) {
            $category = 'text';
            $tryOrder = CompressionBuffer::getTryOrder();
            $encoding = $tryOrder[0] ?? 'identity';
        } elseif ($isImage) {
            $category = 'image';
            $quality = self::pickImageQuality();
        }

        $salt = match ($category) {
            'text' => "assetCompression-{$encoding}",
            'image' => "image-q{$quality}",
            default => 'asset',
        };

        return [
            'path' => $path,
            'contentType' => $contentType,
            'encoding' => $encoding,
            'etag' => Cache::createCacheKeyFile($path, $salt),
            'category' => $category,
            'quality' => $quality,
            // Asset compression broke Caddy previously, but we've made bugfixes here. Does it work now?
            'sendEtag' => !str_contains($_SERVER['SERVER_SOFTWARE'] ?? '', 'Caddy'),
        ];
    }

    /**
     * Produces the asset body from a decision made by decide(). Never re-decides.
     *
     * @param array{path: string, contentType: string, encoding: string, etag: string, category: string, quality: int|null, sendEtag: bool} $plan
     */
    public static function contents(array $plan): string
    {
        $path = $plan['path'];

        // Compression happens here, per the plan. Disable CompressionBuffer so the Flight output handler does not compress again.
        CompressionBuffer::disable();

        if ($plan['category'] === 'text') {
            $raw = file_get_contents($path);
            return $raw === false ? '' : self::encodeText($raw, $plan['encoding']);
        }

        $contents = null;
        if ($plan['category'] === 'image') {
            $contents = Cache::get($plan['etag'], function (ItemInterface $item) use ($path, $plan): string {
                $item->expiresAfter(604800);
                return self::compressImage($path, is_int($plan['quality']) ? $plan['quality'] : null);
            });
        }

        // Handle cases were we didn't do compression or an error occurred
        if (!is_string($contents)) {
            $raw = file_get_contents($path);
            return $raw === false ? '' : $raw;
        }

        return $contents;
    }

    private static function encodeText(string $contents, string $encoding): string
    {
        $encoded = match ($encoding) {
            'gzip' => function_exists('gzencode') ? gzencode($contents, 4, ZLIB_ENCODING_GZIP) : false,
            'deflate' => function_exists('gzencode') ? gzencode($contents, 4, ZLIB_ENCODING_DEFLATE) : false,
            'br' => function_exists('brotli_compress') ? brotli_compress($contents, 3) : false,
            'zstd' => function_exists('zstd_compress') ? zstd_compress($contents, 3) : false,
            default => false,
        };

        return $encoded === false ? $contents : $encoded;
    }

    private static function getContentType(string $path): string
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $type = match ($ext) {
            'html', 'htm' => 'text/html',
            'txt' => 'text/plain',
            'css' => 'text/css',
            'js' => 'text/javascript',
            'json' => 'application/json',
            'xml' => 'application/xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'mp4' => 'video/mp4',
            'avi' => 'video/x-msvideo',
            default => mime_content_type($path),
        };
        if ($type === false) {
            return 'application/octet-stream';
        }
        return $type;
    }

    private static function isCompressibleImage(string $path): bool
    {
        // We require GD to perform image compression / detect the image type
        if (!extension_loaded('gd')) {
            return false;
        }

        $result = getimagesize($path);
        $gdInfo = gd_info();

        if ($result === false) {
            return false;
        }

        return match ($result['mime']) {
            'image/jpeg', 'image/jpg' => isset($gdInfo['JPEG Support']) && $gdInfo['JPEG Support'],
            'image/png' => isset($gdInfo['PNG Support']) && $gdInfo['PNG Support'],
            'image/webp' => isset($gdInfo['WebP Support']) && $gdInfo['WebP Support'],
            default => false,
        };
    }

    private static function compressImage(string $path, ?int $quality = null): string
    {
        $quality ??= IMAGE_QUALITY;

        // Get the image type
        $imageInfo = getimagesize($path);
        $original = file_get_contents($path);
        if ($original === false) {
            return '';
        }

        // If we failed to get the image type, return the original
        if ($imageInfo === false) {
            return $original;
        }

        // Animated images would lose all but the first frame when re-encoded
        if (($imageInfo['mime'] === 'image/webp' && str_contains($original, 'ANIM')) || ($imageInfo['mime'] === 'image/png' && str_contains($original, 'acTL'))) {
            return $original;
        }

        // GD ignores EXIF orientation, so re-encoding a rotated photo would un-rotate it
        if (in_array($imageInfo['mime'], ['image/jpeg', 'image/jpg'], true) && function_exists('exif_read_data')) {
            $exif = @exif_read_data($path, 'Orientation');
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            if ($orientation > 1) {
                return $original;
            }
        }

        $startingSize = strlen($original);

        // Create image based on type
        $image = match ($imageInfo['mime']) {
            'image/jpeg', 'image/jpg' => imagecreatefromjpeg($path),
            'image/png' => imagecreatefrompng($path),
            'image/webp' => imagecreatefromwebp($path),
            default => null,
        };

        if ($image === false) {
            return $original;
        }

        // Compress the image and capture the output generated by GD.
        ob_start();
        try {
            switch ($imageInfo['mime']) {
                case 'image/jpeg':
                case 'image/jpg':
                    imagejpeg($image, null, $quality);
                    break;
                case 'image/png':
                    // PNG compression is lossless, so there's no reason to use the passed quality level
                    imagepng($image, null, -1);
                    break;
                case 'image/webp':
                    imagewebp($image, null, $quality);
                    break;
                default:
                    echo $original;
            }
        } catch (Throwable) {
            ob_end_clean();
            return $original;
        }

        $result = ob_get_clean();
        if ($result === false) {
            return $original;
        }

        // Ensure we return the original if it's size went up
        if (strlen($result) >= $startingSize) {
            return $original;
        }
        return $result;
    }

    /**
     * Checks the request query / headers to decide on what quality level to use when compressing images.
     */
    private static function pickImageQuality(): int
    {
        $quality = Flight::request()->query['imageQuality'] ?? IMAGE_QUALITY;
        return (int) match ($quality) {
            'veryhigh' => 95,
            'high' => 80,
            'medium' => 65,
            'low' => 25,
            'verylow' => 0,
            default => IMAGE_QUALITY,
        };
    }
}
