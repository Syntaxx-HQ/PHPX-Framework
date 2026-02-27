<?php

namespace Syntaxx\PHPX\Framework\Tests;

use PHPUnit\Framework\TestCase;
use Syntaxx\PHPX\Framework\Reconciler\VrznoBackend;

/** on* props map to DOM event names, including special cases like dblclick. */
final class EventNameTest extends TestCase
{
    public function testStandardEventsLowercase(): void
    {
        $this->assertSame('click', VrznoBackend::eventName('onClick'));
        $this->assertSame('input', VrznoBackend::eventName('onInput'));
        $this->assertSame('change', VrznoBackend::eventName('onChange'));
        $this->assertSame('keydown', VrznoBackend::eventName('onKeyDown'));
        $this->assertSame('mousedown', VrznoBackend::eventName('onMouseDown'));
    }

    public function testDoubleClickMapsToDblclick(): void
    {
        // The real DOM event is "dblclick", not "doubleclick".
        $this->assertSame('dblclick', VrznoBackend::eventName('onDoubleClick'));
    }
}
