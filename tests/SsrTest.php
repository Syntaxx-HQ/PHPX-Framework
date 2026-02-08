<?php

namespace Syntaxx\PHPX\Framework\Tests;

use PHPUnit\Framework\TestCase;
use Syntaxx\PHPX\Framework\Component;
use Syntaxx\PHPX\Framework\Hooks\HookManager;
use Syntaxx\PHPX\Framework\Reconciler\ComponentResolver;
use Syntaxx\PHPX\Framework\ServerRenderer;

/**
 * Server-side rendering: HTML string output, escaping, void elements,
 * data-phpx-id emission, server data seeding, and effect gating.
 */
final class SsrTest extends TestCase
{
    protected function setUp(): void
    {
        ComponentResolver::reset();
        HookManager::resetForTests();
    }

    public function testBasicElementAndAttributeOrderAndEscaping(): void
    {
        $html = ServerRenderer::renderToString(
            Component::create('div', ['className' => 'box', 'id' => 'x'], ['Hello & <world>'])
        );
        $this->assertSame('<div class="box" id="x">Hello &amp; &lt;world&gt;</div>', $html);
    }

    public function testVoidElementsSelfClose(): void
    {
        $html = ServerRenderer::renderToString(
            Component::create('input', ['type' => 'text', 'value' => 'hi'], [])
        );
        $this->assertSame('<input type="text" value="hi">', $html);
    }

    public function testNestedChildrenHaveNoInsignificantWhitespace(): void
    {
        $html = ServerRenderer::renderToString(
            Component::create('ul', [], [
                Component::create('li', [], ['a']),
                Component::create('li', [], ['b']),
            ])
        );
        $this->assertSame('<ul><li>a</li><li>b</li></ul>', $html);
    }

    public function testEventHandlerEmitsServerPhpxId(): void
    {
        $html = ServerRenderer::renderToString(
            Component::create('button', ['onClick' => static fn () => null], ['Go'])
        );
        $this->assertSame('<button data-phpx-id="s0">Go</button>', $html);
    }

    public function testDangerouslySetInnerHtmlIsRaw(): void
    {
        $html = ServerRenderer::renderToString(
            Component::create('div', ['dangerouslySetInnerHTML' => ['__html' => '<b>x</b>']], [])
        );
        $this->assertSame('<div><b>x</b></div>', $html);
    }

    public function testUseStateSeededFromServerState(): void
    {
        ComponentResolver::register('Counter', static function () {
            [$count] = HookManager::useState(0, 'count');
            return Component::create('span', [], [(string) $count]);
        });

        $html = ServerRenderer::renderToString(
            Component::create('Counter', [], []),
            ['count' => 7]
        );
        $this->assertSame('<span>7</span>', $html);
    }

    public function testEffectsDoNotRunOnServer(): void
    {
        $log = [];
        ComponentResolver::register('Eff', static function () use (&$log) {
            HookManager::useEffect(static function () use (&$log) {
                $log[] = 'ran';
            }, []);
            return Component::create('span', [], ['x']);
        });

        $html = ServerRenderer::renderToString(Component::create('Eff', [], []));
        $this->assertSame('<span>x</span>', $html);
        $this->assertSame([], $log, 'useEffect must not run during SSR');
    }
}
