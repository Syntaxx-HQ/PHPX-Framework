<?php

namespace Syntaxx\PHPX\Framework\Tests;

use PHPUnit\Framework\TestCase;
use Syntaxx\PHPX\Framework\Component;
use Syntaxx\PHPX\Framework\Hooks\DataRegistry;
use Syntaxx\PHPX\Framework\Hooks\HookManager;
use Syntaxx\PHPX\Framework\Hooks\HydrationState;
use Syntaxx\PHPX\Framework\Hooks\SuspenseCache;
use Syntaxx\PHPX\Framework\Reconciler\ComponentResolver;
use Syntaxx\PHPX\Framework\Reconciler\FakeDomBackend;
use Syntaxx\PHPX\Framework\Reconciler\FakeNode;
use Syntaxx\PHPX\Framework\Reconciler\Reconciler;
use Syntaxx\PHPX\Framework\ServerRenderer;

/** A promise whose settlement the test controls; fires callbacks in order. */
final class ControllablePromise
{
    private array $onResolve = [];
    private bool $settled = false;
    private $value;

    public function then($onResolve, $onReject = null)
    {
        if ($this->settled) {
            $onResolve($this->value);
        } else {
            $this->onResolve[] = $onResolve;
        }
        return $this;
    }

    public function resolve($value): void
    {
        $this->settled = true;
        $this->value = $value;
        foreach ($this->onResolve as $cb) {
            $cb($value);
        }
        $this->onResolve = [];
    }
}

/**
 * <Suspense fallback>: a descendant that suspends on an in-flight fetch shows
 * the boundary's fallback (not its own loading state), and the real content
 * appears once the data settles.
 */
final class SuspenseTest extends TestCase
{
    protected function setUp(): void
    {
        ComponentResolver::reset();
        HookManager::resetForTests();
        HydrationState::reset();
        DataRegistry::reset();
        SuspenseCache::reset();
    }

    private function registerFacts(callable $fetcher): void
    {
        ComponentResolver::register('Facts', static function () use ($fetcher) {
            $data = HookManager::useSuspenseData('k', $fetcher);
            return Component::create('span', ['data-testid' => 'facts'], [(string) $data]);
        });
    }

    private function tree(): Component
    {
        return Component::create('Suspense', [
            'fallback' => Component::create('span', ['data-testid' => 'fb'], ['LOADING']),
        ], [
            Component::create('Facts', [], []),
        ]);
    }

    public function testShowsFallbackWhilePendingThenContentOnResolve(): void
    {
        $promise = new ControllablePromise();
        $this->registerFacts(static fn () => $promise);

        $container = new FakeNode('#c');
        (new Reconciler(new FakeDomBackend(), $container))->render($this->tree());

        // The boundary wraps its content/fallback in a stable element; while the
        // data is in flight, the fallback is inside it.
        $wrapper = $container->children[0];
        $this->assertSame('fb', $wrapper->children[0]->props['data-testid']);
        $this->assertSame('LOADING', $wrapper->children[0]->children[0]->text);

        // Settle: the boundary retries and shows the real content.
        $promise->resolve('DATA');
        $this->assertSame('facts', $container->children[0]->children[0]->props['data-testid']);
        $this->assertSame('DATA', $container->children[0]->children[0]->children[0]->text);
    }

    public function testSyncDataNeverShowsFallback(): void
    {
        $this->registerFacts(static fn () => 'SYNC');

        $container = new FakeNode('#c');
        (new Reconciler(new FakeDomBackend(), $container))->render($this->tree());

        $this->assertSame('facts', $container->children[0]->children[0]->props['data-testid']);
        $this->assertSame('SYNC', $container->children[0]->children[0]->children[0]->text);
    }

    public function testStreamingYieldsShellThenBoundaryThenState(): void
    {
        $this->registerFacts(static fn () => 'SVRDATA');

        $chunks = iterator_to_array(\Syntaxx\PHPX\Framework\StreamRenderer::stream($this->tree()), false);

        // Shell: the boundary placeholder + fallback, but NOT the content yet.
        $shell = $chunks[0];
        $this->assertSame('shell', $shell['type']);
        $this->assertStringContainsString('data-pxs="0"', $shell['html']);
        $this->assertStringContainsString('LOADING', $shell['html']);
        $this->assertStringNotContainsString('SVRDATA', $shell['html']);

        // Boundary 0: the real content, streamed as a later chunk.
        $boundary = $chunks[1];
        $this->assertSame('boundary', $boundary['type']);
        $this->assertSame(0, $boundary['id']);
        $this->assertStringContainsString('SVRDATA', $boundary['html']);

        // Close: the data fetched while streaming is in the seed state.
        $close = $chunks[count($chunks) - 1];
        $this->assertSame('close', $close['type']);
        $this->assertSame('SVRDATA', $close['state']['k']);
    }

    public function testServerRendersContentNotFallback(): void
    {
        $this->registerFacts(static fn () => 'SVR');

        $res = ServerRenderer::render($this->tree());
        $this->assertStringContainsString('SVR', $res['html']);
        $this->assertStringNotContainsString('LOADING', $res['html']);
        $this->assertSame('SVR', $res['state']['k']);
    }
}
