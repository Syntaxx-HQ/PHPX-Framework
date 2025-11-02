<?php
namespace Syntaxx\PHPX\Framework\Fiber;

/**
 * Fiber Root - Root of the fiber tree
 *
 * Manages double buffering:
 * - current: Tree currently displayed
 * - finishedWork: Tree being built (work-in-progress)
 *
 * After reconciliation completes, we atomically swap current <-> finishedWork
 */
class FiberRoot {
    public object $containerElement;       // VRZNO DOM element (root container)
    public ?FiberNode $current = null;     // Current committed tree
    public ?FiberNode $finishedWork = null; // Completed work-in-progress tree

    // Expiration tracking
    public int $pendingExpirationTime = 0;
    public int $finishedExpirationTime = 0;

    // Callback tracking
    public ?callable $onCommit = null;     // Called after commit

    // Performance tracking
    public float $lastCommitTime = 0.0;
    public int $commitCount = 0;

    public function __construct(object $containerElement) {
        $this->containerElement = $containerElement;

        // Create initial root fiber
        $this->current = new FiberNode('ROOT', null, null);
        $this->current->stateNode = $containerElement;
    }

    /**
     * Schedule an update with expiration time
     */
    public function scheduleUpdate(int $expirationTime): void {
        if ($expirationTime > $this->pendingExpirationTime) {
            $this->pendingExpirationTime = $expirationTime;
        }
    }

    /**
     * Mark work as finished
     */
    public function finishWork(FiberNode $finishedWork, int $expirationTime): void {
        $this->finishedWork = $finishedWork;
        $this->finishedExpirationTime = $expirationTime;
    }

    /**
     * Commit finished work (swap trees)
     */
    public function commit(): void {
        if ($this->finishedWork === null) {
            return;
        }

        // Swap current <-> finishedWork (double buffering)
        $this->current = $this->finishedWork;
        $this->finishedWork = null;

        // Track commit
        $this->lastCommitTime = microtime(true);
        $this->commitCount++;

        // Call commit callback if set
        if ($this->onCommit) {
            call_user_func($this->onCommit);
        }
    }

    /**
     * Check if there's pending work
     */
    public function hasPendingWork(): bool {
        return $this->pendingExpirationTime > 0;
    }

    /**
     * Reset pending expiration time
     */
    public function resetPendingTime(): void {
        $this->pendingExpirationTime = 0;
    }

    /**
     * Get time since last commit (in milliseconds)
     */
    public function getTimeSinceLastCommit(): float {
        return (microtime(true) - $this->lastCommitTime) * 1000;
    }
}
