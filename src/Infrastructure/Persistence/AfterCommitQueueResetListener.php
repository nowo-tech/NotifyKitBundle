<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Infrastructure\Persistence;

use LogicException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;

/**
 * Request and message boundary of the {@see AfterCommitQueue} (`kernel.finish_request` of the main request,
 * `kernel.terminate`, `console.terminate`, Messenger `WorkerMessageHandledEvent` / `WorkerMessageFailedEvent`), so
 * worker mode without the services resetter never carries held work or an open transaction into the next request:
 *
 * 1. the bundle's connection still inside a transaction at the boundary (audit ZJM-2: a host that never committed, or
 *    a connection left at a stale nesting level) is logged as a warning and closed: the server rolls the transaction
 *    back and DBAL is back at nesting level 0;
 * 2. the ready work runs and whatever is still held is dropped ({@see AfterCommitQueue::reset()}).
 *
 * @internal
 */
final readonly class AfterCommitQueueResetListener
{
    /**
     * @param NotifyKitTransactions|null $transactions resolves the bundle's connection (null: no connection check)
     */
    public function __construct(
        private AfterCommitQueue $queue,
        private ?NotifyKitTransactions $transactions = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * `kernel.finish_request`: main request only (a sub-request may finish inside the main request's transaction).
     */
    public function onFinishRequest(FinishRequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->onBoundary();
        }
    }

    /**
     * `kernel.terminate`, `console.terminate` and the Messenger worker events.
     */
    public function onBoundary(): void
    {
        $this->closeOpenTransaction();
        $this->queue->reset();
    }

    /**
     * Closes the bundle's connection when it is still inside a transaction (worker mode: the next request would
     * otherwise inherit it).
     */
    private function closeOpenTransaction(): void
    {
        if (!$this->transactions instanceof NotifyKitTransactions) {
            return;
        }
        try {
            $connection = $this->transactions->connection();
        } catch (LogicException) {
            return;
        }
        if (!$connection->isTransactionActive()) {
            return;
        }
        ($this->logger ?? new NullLogger())->warning('nowo_notify_kit: the bundle connection is still at transaction nesting level {level} at the end of the request; closing it (the open transaction is rolled back).', ['level' => $connection->getTransactionNestingLevel()]);
        $connection->close();
    }
}
