<?php

namespace Syntaxx\PHPX\Framework\Tests;

use PHPUnit\Framework\TestCase;
use Syntaxx\PHPX\Framework\Component;
use Syntaxx\PHPX\Framework\Hooks\HookManager;
use Syntaxx\PHPX\Framework\Reconciler\ComponentResolver;
use Syntaxx\PHPX\Framework\Reconciler\FakeDomBackend;
use Syntaxx\PHPX\Framework\Reconciler\FakeNode;
use Syntaxx\PHPX\Framework\Reconciler\Reconciler;

/**
 * Exercises the reconciler against the in-memory FakeDomBackend (no browser):
 * tree output, surgical updates with node-identity preservation, and keyed
 * list reconciliation (insert / move / remove without recreating reused nodes).
 */
final class ReconcilerTest extends TestCase
{
    protected function setUp(): void
    {
        ComponentResolver::reset();
        HookManager::resetForTests();
    }

    private function newRoot(): array
    {
        $backend = new FakeDomBackend();
        $container = new FakeNode('#container');
        return [new Reconciler($backend, $container), $container, $backend];
    }

    public function testBasicMount(): void
    {
        [$r, $container] = $this->newRoot();
        $r->render(Component::create('div', ['className' => 'box'], ['Hello']));

        $this->assertSame('<div class="box">Hello</div>', $container->children[0]->toHtml());
    }

    public function testNestedAndMixedChildren(): void
    {
        [$r, $container] = $this->newRoot();
        $r->render(Component::create('ul', [], [
            Component::create('li', [], ['a']),
            Component::create('li', [], ['b']),
        ]));

        $this->assertSame('<ul><li>a</li><li>b</li></ul>', $container->children[0]->toHtml());
    }

    public function testUpdatePreservesNodeIdentityAndPatchesMinimally(): void
    {
        [$r, $container, $backend] = $this->newRoot();
        $r->render(Component::create('div', ['id' => 'x'], ['A']));

        $div = $container->children[0];
        $text = $div->children[0];

        $backend->log = [];
        $r->render(Component::create('div', ['id' => 'x'], ['B']));

        // Same host + text node objects survive the update (focus/caret proxy).
        $this->assertSame($div, $container->children[0]);
        $this->assertSame($text, $div->children[0]);
        $this->assertSame('<div id="x">B</div>', $div->toHtml());

        // Only the text changed: no element re-creation, no prop churn.
        $this->assertContains('setText:B', $backend->log);
        $this->assertNotContains('create:div', $backend->log);
        $this->assertNotContains('setProp:id', $backend->log);
    }

    public function testPropAddAndRemove(): void
    {
        [$r, $container] = $this->newRoot();
        $r->render(Component::create('input', ['type' => 'text', 'disabled' => 'true'], []));
        $node = $container->children[0];
        $this->assertArrayHasKey('disabled', $node->props);

        $r->render(Component::create('input', ['type' => 'text', 'placeholder' => 'hi'], []));
        $this->assertArrayNotHasKey('disabled', $node->props);
        $this->assertSame('hi', $node->props['placeholder']);
    }

    private function listVNode(array $keys): Component
    {
        $items = [];
        foreach ($keys as $k) {
            $items[] = Component::create('li', ['key' => $k], [$k]);
        }
        return Component::create('ul', [], $items);
    }

    public function testKeyedReorderReusesNodes(): void
    {
        [$r, $container] = $this->newRoot();
        $r->render($this->listVNode(['a', 'b', 'c']));
        $ul = $container->children[0];

        // Capture nodes by their text key.
        $byKey = [];
        foreach ($ul->children as $li) {
            $byKey[$li->children[0]->text] = $li;
        }

        $r->render($this->listVNode(['c', 'a', 'b']));

        $this->assertSame('<ul><li>c</li><li>a</li><li>b</li></ul>', $ul->toHtml());
        // Reused, not recreated:
        $this->assertSame($byKey['c'], $ul->children[0]);
        $this->assertSame($byKey['a'], $ul->children[1]);
        $this->assertSame($byKey['b'], $ul->children[2]);
    }

    public function testKeyedInsertAndRemove(): void
    {
        [$r, $container] = $this->newRoot();
        $r->render($this->listVNode(['a', 'b', 'c']));
        $ul = $container->children[0];
        $a = $ul->children[0];
        $c = $ul->children[2];

        // Remove b, insert d at front: [d, a, c]
        $r->render($this->listVNode(['d', 'a', 'c']));

        $this->assertSame('<ul><li>d</li><li>a</li><li>c</li></ul>', $ul->toHtml());
        $this->assertSame($a, $ul->children[1]);  // 'a' reused
        $this->assertSame($c, $ul->children[2]);  // 'c' reused
        $this->assertCount(3, $ul->children);
    }

    public function testTypeChangeReplacesNode(): void
    {
        [$r, $container] = $this->newRoot();
        $r->render(Component::create('div', [], [Component::create('span', [], ['x'])]));
        $outer = $container->children[0];
        $span = $outer->children[0];

        $r->render(Component::create('div', [], [Component::create('p', [], ['x'])]));
        $this->assertSame('<div><p>x</p></div>', $outer->toHtml());
        $this->assertNotSame($span, $outer->children[0]);
    }

    public function testComponentRendering(): void
    {
        ComponentResolver::register('Greeting', static function ($props) {
            return Component::create('h1', [], ['Hi ' . $props['name']]);
        });

        [$r, $container] = $this->newRoot();
        $r->render(Component::create('div', [], [
            Component::create('Greeting', ['name' => 'Ada'], []),
        ]));

        $this->assertSame('<div><h1>Hi Ada</h1></div>', $container->children[0]->toHtml());
    }

    public function testUncontrolledSubtreeIsNotDiffed(): void
    {
        [$r, $container] = $this->newRoot();
        $r->render(Component::create('div', [
            'contentEditable' => 'true',
            'dangerouslySetInnerHTML' => ['__html' => '<b>bold</b>'],
        ], [
            // These children must be ignored because dangerouslySetInnerHTML is set.
            Component::create('span', [], ['ignored']),
        ]));

        $node = $container->children[0];
        $this->assertSame('<div contentEditable="true"><b>bold</b></div>', $node->toHtml());
        $this->assertCount(0, $node->children);
    }
}
