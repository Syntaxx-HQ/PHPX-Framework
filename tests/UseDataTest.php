<?php

namespace Syntaxx\PHPX\Framework\Tests;

use PHPUnit\Framework\TestCase;
use Syntaxx\PHPX\Framework\Component;
use Syntaxx\PHPX\Framework\Hooks\DataRegistry;
use Syntaxx\PHPX\Framework\Hooks\HookManager;
use Syntaxx\PHPX\Framework\Hooks\HydrationState;
use Syntaxx\PHPX\Framework\Reconciler\ComponentResolver;
use Syntaxx\PHPX\Framework\Reconciler\FakeDomBackend;
use Syntaxx\PHPX\Framework\Reconciler\FakeNode;
use Syntaxx\PHPX\Framework\Reconciler\Reconciler;
use Syntaxx\PHPX\Framework\ServerRenderer;

/**
 * useData(): server fetches once + records into the seed blob; the client reads
 * the seed without refetching, and only fetches for keys the server never
 * provided (the client-navigation case).
 */
final class UseDataTest extends TestCase
{
    protected function setUp(): void
    {
        ComponentResolver::reset();
        HookManager::resetForTests();
        HydrationState::reset();
        DataRegistry::reset();
    }

    private function registerComp(callable $fetcher): void
    {
        ComponentResolver::register('D', static function () use ($fetcher) {
            [$data, $loading] = HookManager::useData('k', $fetcher);
            return Component::create('span', [], [$loading ? 'loading' : (string) $data]);
        });
    }

    public function testServerFetchesAndRecordsIntoState(): void
    {
        $this->registerComp(static fn () => 'SVR');
        $res = ServerRenderer::render(Component::create('D', [], []));

        $this->assertSame('SVR', $res['state']['k']);
        $this->assertSame('<span>SVR</span>', $res['html']);
    }

    public function testClientUsesSeedWithoutRefetching(): void
    {
        HydrationState::seed(['k' => 'SEED']);
        $calls = 0;
        $this->registerComp(static function () use (&$calls) {
            $calls++;
            return 'fetched';
        });

        $container = new FakeNode('#c');
        (new Reconciler(new FakeDomBackend(), $container))->render(Component::create('D', [], []));

        $this->assertSame('SEED', $container->children[0]->children[0]->text);
        $this->assertSame(0, $calls, 'fetcher must not run when the server seeded the value');
    }

    public function testClientResolvesAThenableFetcher(): void
    {
        // A fetcher may return a promise (e.g. window.fetch()); useData resolves
        // it via ->then. FakePromise resolves synchronously for the test.
        $promise = new class('async-value') {
            private $value;
            public function __construct($value)
            {
                $this->value = $value;
            }
            public function then(callable $onResolve, ?callable $onReject = null)
            {
                $onResolve($this->value);
                return $this;
            }
        };
        $this->registerComp(static fn () => $promise);

        $container = new FakeNode('#c');
        (new Reconciler(new FakeDomBackend(), $container))->render(Component::create('D', [], []));

        $this->assertSame('async-value', $container->children[0]->children[0]->text);
        $this->assertSame('async-value', HydrationState::get('k'));
    }

    public function testClientFetchesWhenNotSeeded(): void
    {
        $calls = 0;
        $this->registerComp(static function () use (&$calls) {
            $calls++;
            return 'fetched';
        });

        $container = new FakeNode('#c');
        // Effects flush synchronously inside render(), so the fetch + re-render
        // complete before render() returns.
        (new Reconciler(new FakeDomBackend(), $container))->render(Component::create('D', [], []));

        $this->assertSame('fetched', $container->children[0]->children[0]->text);
        $this->assertSame(1, $calls, 'fetcher runs exactly once for an unseeded key');
        // The fetched value is cached for subsequent reads.
        $this->assertSame('fetched', HydrationState::get('k'));
    }
}
