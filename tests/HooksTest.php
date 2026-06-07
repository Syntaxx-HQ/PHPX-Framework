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
 * Verifies hooks behave like React: per-instance state isolation (the bug fix),
 * setState-driven re-render, useEffect deps + cleanup, and useRef/useMemo
 * stability. Runs headless against the FakeDomBackend.
 */
final class HooksTest extends TestCase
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
        return [new Reconciler($backend, $container), $container];
    }

    public function testPerInstanceStateIsolation(): void
    {
        $setters = [];
        ComponentResolver::register('Counter', static function ($props) use (&$setters) {
            [$count, $setCount] = HookManager::useState($props['start']);
            $setters[$props['id']] = $setCount;
            return Component::create('span', ['data-id' => $props['id']], [(string) $count]);
        });

        [$r, $container] = $this->newRoot();
        $r->render(Component::create('div', [], [
            Component::create('Counter', ['id' => 'a', 'start' => 1], []),
            Component::create('Counter', ['id' => 'b', 'start' => 100], []),
        ]));

        $root = $container->children[0];
        $this->assertSame('1', $root->children[0]->children[0]->text);
        $this->assertSame('100', $root->children[1]->children[0]->text);

        // Update only instance 'a' — instance 'b' must be unaffected.
        ($setters['a'])(5);
        $this->assertSame('5', $root->children[0]->children[0]->text);
        $this->assertSame('100', $root->children[1]->children[0]->text);

        // Functional update on 'b'.
        ($setters['b'])(static fn ($n) => $n + 1);
        $this->assertSame('5', $root->children[0]->children[0]->text);
        $this->assertSame('101', $root->children[1]->children[0]->text);
    }

    public function testStateBailOutOnEqualValue(): void
    {
        $renders = 0;
        $setter = null;
        ComponentResolver::register('C', static function ($props) use (&$renders, &$setter) {
            $renders++;
            [$v, $set] = HookManager::useState(0);
            $setter = $set;
            return Component::create('span', [], [(string) $v]);
        });

        [$r] = $this->newRoot();
        $r->render(Component::create('C', [], []));
        $this->assertSame(1, $renders);

        ($setter)(0); // same value => no re-render
        $this->assertSame(1, $renders);

        ($setter)(1); // change => re-render
        $this->assertSame(2, $renders);
    }

    public function testUseEffectRunsOnMountDepsAndCleanup(): void
    {
        $log = [];
        $dep = 1;
        ComponentResolver::register('Eff', static function ($props) use (&$log) {
            HookManager::useEffect(static function () use (&$log, $props) {
                $log[] = 'run:' . $props['dep'];
                return static function () use (&$log, $props) {
                    $log[] = 'cleanup:' . $props['dep'];
                };
            }, [$props['dep']]);
            return Component::create('span', [], []);
        });

        [$r, $container] = $this->newRoot();

        $r->render(Component::create('Eff', ['dep' => 1], []));
        $this->assertSame(['run:1'], $log);

        // Same dep: effect should not re-run.
        $r->render(Component::create('Eff', ['dep' => 1], []));
        $this->assertSame(['run:1'], $log);

        // Changed dep: cleanup old, run new.
        $r->render(Component::create('Eff', ['dep' => 2], []));
        $this->assertSame(['run:1', 'cleanup:1', 'run:2'], $log);

        // Unmount: cleanup runs.
        $r->render(Component::create('div', [], []));
        $this->assertSame(['run:1', 'cleanup:1', 'run:2', 'cleanup:2'], $log);
    }

    public function testUseRefIsStableAcrossRenders(): void
    {
        $refs = [];
        $setter = null;
        ComponentResolver::register('R', static function ($props) use (&$refs, &$setter) {
            $ref = HookManager::useRef('init');
            [$v, $set] = HookManager::useState(0);
            $setter = $set;
            $refs[] = $ref;
            return Component::create('span', [], [(string) $v]);
        });

        [$r] = $this->newRoot();
        $r->render(Component::create('R', [], []));
        ($setter)(1);

        $this->assertCount(2, $refs);
        $this->assertSame($refs[0], $refs[1]); // same Ref instance
        $this->assertSame('init', $refs[1]->current);
    }

    public function testUseMemoRecomputesOnDepChange(): void
    {
        $calls = 0;
        $setter = null;
        $dep = 'x';
        ComponentResolver::register('M', static function ($props) use (&$calls, &$setter) {
            [$d, $set] = HookManager::useState('x');
            $setter = $set;
            $value = HookManager::useMemo(static function () use (&$calls, $d) {
                $calls++;
                return strtoupper($d);
            }, [$d]);
            return Component::create('span', [], [$value]);
        });

        [$r, $container] = $this->newRoot();
        $r->render(Component::create('M', [], []));
        $this->assertSame(1, $calls);
        $this->assertSame('X', $container->children[0]->children[0]->text);

        ($setter)('x'); // same state -> bail out, no re-render, no recompute
        $this->assertSame(1, $calls);

        ($setter)('y'); // dep changed -> recompute
        $this->assertSame(2, $calls);
        $this->assertSame('Y', $container->children[0]->children[0]->text);
    }
}
