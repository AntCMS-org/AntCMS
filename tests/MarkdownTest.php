<?php

/**
 * Copyright 2026 AntCMS
 */

use AntCMS\Config;
use AntCMS\Markdown;
use PHPUnit\Framework\TestCase;

class MarkdownTest extends TestCase
{
    public function testCanRenderMarkdown(): void
    {
        $result = trim(Markdown::parse("# Test Content!"));
        $this->assertEquals('<h1>Test Content!</h1>', $result);
    }

    public function testMarkdownParseBehaviour(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'antcms-config-' . bin2hex(random_bytes(8)) . '.yaml';
        Config::setSourcePath($path);

        try {
            $this->assertSame('auto', Config::get('performance.cacheMode'));

            $markdown = "# Test Content!";
            $first = Markdown::parse($markdown);
            $second = Markdown::parse($markdown);
            $this->assertSame('<h1>Test Content!</h1>', trim($first));
            $this->assertSame($first, $second);

            $config = Config::get();
            $config['performance']['cacheMode'] = 'none';
            $this->assertTrue(Config::saveConfig($config));
            $this->assertSame('none', Config::get('performance.cacheMode'));
        } finally {
            Config::setSourcePath(null);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
