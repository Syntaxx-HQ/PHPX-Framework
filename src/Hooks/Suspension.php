<?php

namespace Syntaxx\PHPX\Framework\Hooks;

/**
 * Thrown by useSuspenseData() when the data for a key is still in flight. The
 * reconciler catches it at the nearest <Suspense> boundary, renders the
 * fallback, and re-renders when $promise settles. Carries the in-flight promise
 * (a thenable) and the data key.
 */
final class Suspension extends \Exception
{
    /** @var mixed a thenable that settles when the data is ready */
    public $promise;
    public string $key;

    public function __construct($promise, string $key)
    {
        parent::__construct('suspended: ' . $key);
        $this->promise = $promise;
        $this->key = $key;
    }
}
