<?php

namespace Syntaxx\PHPX\Framework\Tests;

use PHPUnit\Framework\TestCase;
use Syntaxx\PHPX\Framework\Browser;
use Syntaxx\PHPX\Framework\Environment;

final class BrowserTest extends TestCase
{
    protected function setUp(): void
    {
        Environment::$isServer = false;
        // A harmless default so nothing ever reaches the real \Vrzno in tests.
        Browser::setProvider(static fn () => new \stdClass());
    }

    protected function tearDown(): void
    {
        Environment::$isServer = false;
        Browser::setProvider(static fn () => new \stdClass());
    }

    public function testWindowReturnsTheProviderResult(): void
    {
        $win = new \stdClass();
        Browser::setProvider(static fn () => $win);
        $this->assertSame($win, Browser::window());
    }

    public function testWindowIsCachedAndProviderCalledOnce(): void
    {
        $calls = 0;
        Browser::setProvider(static function () use (&$calls) {
            $calls++;
            return new \stdClass();
        });
        $a = Browser::window();
        $b = Browser::window();
        $this->assertSame($a, $b);
        $this->assertSame(1, $calls);
    }

    public function testSetProviderResetsTheCache(): void
    {
        $first = new \stdClass();
        $second = new \stdClass();
        Browser::setProvider(static fn () => $first);
        $this->assertSame($first, Browser::window());
        Browser::setProvider(static fn () => $second);
        $this->assertSame($second, Browser::window());
    }

    public function testReturnsNullOnTheServer(): void
    {
        Environment::$isServer = true;
        $this->assertNull(Browser::window());
        $this->assertNull(Browser::document());
        $this->assertNull(Browser::navigator());
    }

    public function testDocumentAndNavigatorReadThroughWindow(): void
    {
        $doc = new \stdClass();
        $nav = new \stdClass();
        $win = new \stdClass();
        $win->document = $doc;
        $win->navigator = $nav;
        Browser::setProvider(static fn () => $win);

        $this->assertSame($doc, Browser::document());
        $this->assertSame($nav, Browser::navigator());
    }
}
