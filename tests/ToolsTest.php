<?php

declare(strict_types=1);

/**
 * Copyright 2026 AntCMS
 */

use AntCMS\Tools;
use PHPUnit\Framework\TestCase;

class ToolsTest extends TestCase
{
    public function testUrlRepair(): void
    {
        $badUrls = ["example.com\path", "example.com/path/", "example.com//path", "example.com/path/to//file", "example.com\path\\to\\file", "example.com\path\\to\\file?download=yes"];
        $expectedUrls = ["example.com/path", "example.com/path/", "example.com/path", "example.com/path/to/file", "example.com/path/to/file", "example.com/path/to/file?download=yes"];


        foreach ($badUrls as $index => $badUrl) {
            $goodUrl = Tools::repairURL($badUrl);
            $this->assertEquals($expectedUrls[$index], $goodUrl, "Expected '{$expectedUrls[$index]}' but got '{$goodUrl}' for input '{$badUrl}'");
        }
    }
}
