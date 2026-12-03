<?php

namespace APP\plugins\generic\ompCollectionManager\tests\Unit;

use APP\plugins\generic\ompCollectionManager\classes\ConfiguredUrl;
use PHPUnit\Framework\TestCase;

class ConfiguredUrlTest extends TestCase
{
    public function testFromTheBaseUrl(): void
    {
        $this->assertSame(
            'https://press.example.org/omp/index.php/test/ompCollectionManager/chapter/k1',
            ConfiguredUrl::page('https://press.example.org/omp/', null, false, 'test', ['ompCollectionManager', 'chapter', 'k1'])
        );
    }

    public function testRestful(): void
    {
        $this->assertSame(
            'https://press.example.org/test/ompCollectionManager/chapter/k1',
            ConfiguredUrl::page('https://press.example.org', null, true, 'test', ['ompCollectionManager', 'chapter', 'k1'])
        );
    }

    public function testOverriddenPressUrlHasNoPath(): void
    {
        $this->assertSame(
            'https://books.example.org/index.php/ompCollectionManager/chapter/k%2F1',
            ConfiguredUrl::page('https://press.example.org', 'https://books.example.org/index.php', false, 'test', ['ompCollectionManager', 'chapter', 'k/1'])
        );
    }
}
