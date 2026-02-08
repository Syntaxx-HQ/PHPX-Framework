<?php

namespace Syntaxx\PHPX\Framework\Tests;

use PHPUnit\Framework\TestCase;
use Syntaxx\PHPX\Framework\Component;
use Syntaxx\PHPX\Framework\Hooks\HookManager;
use Syntaxx\PHPX\Framework\Hooks\HydrationState;
use Syntaxx\PHPX\Framework\Reconciler\ComponentResolver;
use Syntaxx\PHPX\Framework\Reconciler\FakeDomBackend;
use Syntaxx\PHPX\Framework\Reconciler\FakeNode;
use Syntaxx\PHPX\Framework\Reconciler\Reconciler;

/**
 * Hydration adoption against an in-memory "server DOM": the client must bind to
 * the existing nodes (not recreate them), never move adopted nodes, repair text
 * divergence, self-heal genuine mismatches, and behave normally afterwards.
 */
final class HydrationTest extends TestCase
{
    protected function setUp(): void
    {
        ComponentResolver::reset();
        HookManager::resetForTests();
        HydrationState::reset();
    }

    /** Render $vnode normally to produce a "server DOM" (FakeNode tree). */
    private function serverDom($vnode): FakeNode
    {
        $container = new FakeNode('#c');
        (new Reconciler(new FakeDomBackend(), $container))->render($vnode);
        return $container;
    }

    private function createLog(FakeDomBackend $b): array
    {
        return array_values(array_filter($b->log, static fn ($l) => strncmp($l, 'create:', 7) === 0));
    }

    private function moveLog(FakeDomBackend $b): array
    {
        return array_values(array_filter($b->log, static fn ($l) => $l === 'append' || $l === 'insertBefore'));
    }

    public function testAdoptionReusesNodesWithoutCreatingOrMoving(): void
    {
        $vnode = Component::create('div', ['id' => 'root'], [
            Component::create('span', [], ['hi']),
            Component::create('button', ['onClick' => static fn () => null], ['Go']),
        ]);

        $container = $this->serverDom($vnode);
        $div = $container->children[0];
        $span = $div->children[0];
        $spanText = $span->children[0];
        $button = $div->children[1];
        $beforeHtml = $div->toHtml();

        $backend = new FakeDomBackend();
        $hyd = new Reconciler($backend, $container);
        $hyd->hydrate($vnode);

        // No element created, nothing appended/moved — pure adoption.
        $this->assertSame([], $this->createLog($backend));
        $this->assertSame([], $this->moveLog($backend));
        // Same node objects survive (adopted, not recreated).
        $this->assertSame($div, $container->children[0]);
        $this->assertSame($span, $div->children[0]);
        $this->assertSame($spanText, $span->children[0]);
        $this->assertSame($button, $div->children[1]);
        $this->assertSame($beforeHtml, $div->toHtml());
    }

    public function testTextDivergenceIsRepairedOnAdoptedNode(): void
    {
        $serverVnode = Component::create('p', [], ['old']);
        $container = $this->serverDom($serverVnode);
        $p = $container->children[0];
        $textNode = $p->children[0];

        $clientVnode = Component::create('p', [], ['new']);
        $backend = new FakeDomBackend();
        (new Reconciler($backend, $container))->hydrate($clientVnode);

        $this->assertSame([], $this->createLog($backend));   // adopted, not recreated
        $this->assertSame($p, $container->children[0]);
        $this->assertSame($textNode, $p->children[0]);        // same text node
        $this->assertSame('new', $textNode->text);            // repaired
        $this->assertContains('setText:new', $backend->log);
    }

    public function testSelfHealCreatesMissingNode(): void
    {
        $serverVnode = Component::create('div', [], [Component::create('span', [], ['a'])]);
        $container = $this->serverDom($serverVnode);
        $div = $container->children[0];
        $span = $div->children[0];

        // Client renders an extra <em> the server didn't emit.
        $clientVnode = Component::create('div', [], [
            Component::create('span', [], ['a']),
            Component::create('em', [], ['b']),
        ]);
        $backend = new FakeDomBackend();
        (new Reconciler($backend, $container))->hydrate($clientVnode);

        $this->assertSame($span, $div->children[0]);                 // span adopted
        $this->assertContains('create:em', $backend->log);           // em self-healed
        $this->assertSame('<div><span>a</span><em>b</em></div>', $div->toHtml());
    }

    public function testPostHydrateRenderIsNormalSurgicalUpdate(): void
    {
        $vnode = Component::create('div', [], ['count: 0']);
        $container = $this->serverDom($vnode);
        $div = $container->children[0];
        $text = $div->children[0];

        $backend = new FakeDomBackend();
        $hyd = new Reconciler($backend, $container);
        $hyd->hydrate($vnode);

        $backend->log = [];
        $hyd->render(Component::create('div', [], ['count: 1']));

        $this->assertSame($div, $container->children[0]);  // node preserved
        $this->assertSame($text, $div->children[0]);
        $this->assertSame('count: 1', $text->text);
        $this->assertSame([], $this->createLog($backend));  // no recreation
        $this->assertContains('setText:count: 1', $backend->log);
    }

    public function testHydrationSeedsUseStateFromServerState(): void
    {
        ComponentResolver::register('Counter', static function () {
            [$count] = HookManager::useState(0, 'count');
            return Component::create('span', [], [(string) $count]);
        });

        // Server rendered with seed 5.
        HydrationState::seed(['count' => 5]);
        $container = $this->serverDom(Component::create('Counter', [], []));
        $span = $container->children[0];
        $this->assertSame('5', $span->children[0]->text);

        // Client hydrates with the same seed -> adopts, no repair, no create.
        HookManager::resetForTests();
        HydrationState::seed(['count' => 5]);
        $backend = new FakeDomBackend();
        (new Reconciler($backend, $container))->hydrate(Component::create('Counter', [], []));

        $this->assertSame([], $this->createLog($backend));
        $this->assertSame($span, $container->children[0]);
        $this->assertNotContains('setText:5', $backend->log); // text already correct
    }
}
