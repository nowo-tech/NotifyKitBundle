<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Tests\Unit\Infrastructure;

use Closure;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\DriverManager;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\NotifyKitBundle\Infrastructure\Persistence\AfterCommitConnection;
use Nowo\NotifyKitBundle\Infrastructure\Persistence\AfterCommitQueue;
use Nowo\NotifyKitBundle\Infrastructure\Persistence\AfterCommitQueueResetListener;
use Nowo\NotifyKitBundle\Infrastructure\Persistence\NotifyKitTransactions;
use Nowo\NotifyKitBundle\Tests\Fixtures\MemoryLogger;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The after-commit queue (audit QL-M1 / QL-M2): held per connection and level, ready after the outermost commit and
 * run only at a safe point, dropped on rollback and on a rollback to a savepoint that contains it.
 */
final class AfterCommitQueueTest extends TestCase
{
    /** @var list<string> */
    private array $ran = [];

    public function testHeldWorkBecomesReadyOnCommitAndRunsOnlyWhenDrained(): void
    {
        $queue = new AfterCommitQueue();
        $a     = new stdClass();
        $b     = new stdClass();
        $queue->hold($a, 1, $this->work('a1'));
        $queue->hold($a, 2, $this->work('a2'));
        $queue->hold($b, 1, $this->work('b'));
        self::assertSame(3, $queue->heldCount());

        $queue->rolledBack($b);
        $queue->committed($a);
        $queue->committed($b);
        self::assertSame([], $this->ran, 'nothing runs inside the commit');
        self::assertSame([0, 2], [$queue->heldCount(), $queue->readyCount()]);

        $queue->drain();
        self::assertSame(['a1', 'a2'], $this->ran);
        self::assertSame(0, $queue->readyCount());
    }

    public function testSavepointsDropOrMoveTheWorkTheyContain(): void
    {
        $queue = new AfterCommitQueue();
        $c     = new stdClass();
        $queue->hold($c, 1, $this->work('outer'));
        $queue->hold($c, 2, $this->work('released'));
        $queue->savepointReleased($c, 2);     // level 2 joins level 1
        $queue->hold($c, 2, $this->work('rolled back'));
        $queue->hold($c, 3, $this->work('deeper'));
        $queue->savepointRolledBack($c, 2);   // a new savepoint 2 is rolled back
        $queue->savepointRolledBack(new stdClass(), 2);
        $queue->committed($c);
        $queue->drain();

        self::assertSame(['outer', 'released'], $this->ran);

        $queue->hold($c, 2, $this->work('alone'));
        $queue->savepointRolledBack($c, 2);
        self::assertSame(0, $queue->heldCount());
    }

    public function testTheDriverConnectionReportsCommitsRollbacksAndSavepoints(): void
    {
        $native = new stdClass();
        $driver = $this->createStub(DriverConnection::class);
        $driver->method('getNativeConnection')->willReturn($native);
        $driver->method('exec')->willReturn(0);
        $queue      = new AfterCommitQueue();
        $connection = new AfterCommitConnection($driver, $queue);

        $queue->hold($native, 2, $this->work('nested'));
        $connection->exec('RELEASE SAVEPOINT DOCTRINE_2');
        $queue->hold($native, 2, $this->work('dropped'));
        $connection->exec('ROLLBACK TO SAVEPOINT DOCTRINE2_SAVEPOINT_2');
        $connection->exec('SELECT 1');
        $connection->commit();
        $queue->drain();
        self::assertSame(['nested'], $this->ran);

        $queue->hold($native, 1, $this->work('rolled back'));
        $connection->rollBack();
        self::assertSame(0, $queue->heldCount());
    }

    public function testFailuresAndDroppedWorkAreLogged(): void
    {
        $logger = new MemoryLogger();
        $queue  = new AfterCommitQueue($logger);
        $queue->run(static function (): never {
            throw new RuntimeException('listener failure');
        });
        $connection = new stdClass();
        $queue->hold($connection, 1, $this->work('held'));
        $queue->reset();
        $queue->reset();

        self::assertCount(2, $logger->records);
        self::assertSame('error', $logger->records[0][0]);
        self::assertSame('warning', $logger->records[1][0]);
        self::assertSame(0, $queue->heldCount());

        (new AfterCommitQueue())->run(static function (): never {
            throw new RuntimeException('no logger');
        });
        (new AfterCommitQueue())->reset();
    }

    public function testTheListenerDrainsAndClearsAtTheMainRequestAndEveryBoundary(): void
    {
        $queue      = new AfterCommitQueue();
        $listener   = new AfterCommitQueueResetListener($queue);
        $kernel     = $this->createStub(HttpKernelInterface::class);
        $connection = new stdClass();

        $queue->hold($connection, 1, $this->work('held'));
        $queue->hold($connection, 1, $this->work('ready'));
        $queue->committed($connection);
        $queue->hold($connection, 1, $this->work('never committed'));
        $listener->onFinishRequest(new FinishRequestEvent($kernel, new Request(), HttpKernelInterface::SUB_REQUEST));
        self::assertSame([1, 2], [$queue->heldCount(), $queue->readyCount()], 'a sub-request may finish inside the main request transaction');
        $listener->onFinishRequest(new FinishRequestEvent($kernel, new Request(), HttpKernelInterface::MAIN_REQUEST));
        self::assertSame([0, 0], [$queue->heldCount(), $queue->readyCount()]);
        self::assertSame(['held', 'ready'], $this->ran);

        $queue->hold($connection, 1, $this->work('x'));
        $listener->onBoundary();
        self::assertSame(0, $queue->heldCount());
    }

    public function testAFailedDriverCommitDropsTheHeldWorkAndRethrows(): void
    {
        $native  = new stdClass();
        $failure = new RuntimeException('deferred constraint');
        $driver  = $this->createStub(DriverConnection::class);
        $driver->method('getNativeConnection')->willReturn($native);
        $driver->method('commit')->willThrowException($failure);
        $queue = new AfterCommitQueue();
        $queue->hold($native, 1, $this->work('phantom'));
        try {
            (new AfterCommitConnection($driver, $queue))->commit();
            self::fail('the commit failure is rethrown');
        } catch (RuntimeException $caught) {
            self::assertSame($failure, $caught);
        }
        self::assertSame([0, 0], [$queue->heldCount(), $queue->readyCount()]);
        $queue->committed($native);
        $queue->drain();
        self::assertSame([], $this->ran, 'a later commit never announces the failed transaction (audit ZJM-4)');

        $lost = $this->createStub(DriverConnection::class);
        $lost->method('getNativeConnection')->willReturn('not an object');
        $lost->method('commit')->willThrowException(new RuntimeException('lost'));
        $this->expectExceptionMessage('lost');
        (new AfterCommitConnection($lost, $queue))->commit();
    }

    public function testTheBoundaryClosesAConnectionLeftInsideATransaction(): void
    {
        $logger     = new MemoryLogger();
        $queue      = new AfterCommitQueue($logger);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener   = new AfterCommitQueueResetListener($queue, new NotifyKitTransactions($this->registry($connection), $queue), $logger, true);
        $connection->beginTransaction();
        $connection->beginTransaction();
        $native = $connection->getNativeConnection();
        self::assertIsObject($native);
        $queue->hold($native, 2, $this->work('never committed'));
        $queue->hold(new stdClass(), 1, $this->work('other'));
        $queue->committed(new stdClass());

        $listener->onBoundary();
        self::assertSame(0, $connection->getTransactionNestingLevel(), 'closed: back at level 0 (audit ZJM-2)');
        self::assertFalse($connection->isTransactionActive());
        self::assertSame([], $this->ran);
        self::assertSame('warning', $logger->records[0][0]);
        self::assertStringContainsString('still at transaction nesting level', $logger->records[0][1]);
        self::assertSame(2, $logger->records[0][2]['level']);
        self::assertSame(1, (int) $connection->fetchOne('SELECT 1'), 'the next unit gets a fresh connection');

        // Level 0: kept open, ready work runs.
        $other = new stdClass();
        $queue->hold($other, 1, $this->work('ready'));
        $queue->committed($other);
        $listener->onBoundary();
        self::assertSame(['ready'], $this->ran);
        self::assertTrue($connection->isConnected());
    }

    public function testByDefaultTheBoundaryOnlyWarnsAboutAnOpenTransaction(): void
    {
        $logger     = new MemoryLogger();
        $queue      = new AfterCommitQueue($logger);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener   = new AfterCommitQueueResetListener($queue, new NotifyKitTransactions($this->registry($connection), $queue), $logger);
        $connection->beginTransaction();
        $native = $connection->getNativeConnection();
        self::assertIsObject($native);
        $queue->hold($native, 1, $this->work('held'));

        $listener->onBoundary();
        self::assertSame(1, $connection->getTransactionNestingLevel(), 'not closed (audit ZJM N2)');
        self::assertSame('warning', $logger->records[0][0]);
        self::assertStringContainsString('waits for a later boundary', $logger->records[0][1]);
        self::assertSame(1, $queue->heldCount(), 'kept for the host commit');
        self::assertFalse($listener->drain());

        $connection->commit();
        $queue->committed($native);
        self::assertSame([], $this->ran);
        self::assertTrue($listener->drain());
        self::assertSame(['held'], $this->ran);
        self::assertTrue((new AfterCommitQueueResetListener($queue))->drain(), 'no connection to check');
    }

    public function testANestedDrainKeepsTheOrder(): void
    {
        $queue        = new AfterCommitQueue();
        $connection   = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $transactions = new NotifyKitTransactions($this->registry($connection), $queue);
        $native       = new stdClass();
        $queue->hold($native, 1, function () use ($transactions): void {
            $this->ran[] = 'alice:enabled';
            // A listener calling back into the bundle at level 0: its event goes behind the ready work.
            $transactions->run(static fn (): string => 'carol:created', function (string $event): void {
                $this->ran[] = $event;
            });
        });
        $queue->hold($native, 1, $this->work('bob:deleted'));
        $queue->committed($native);
        $queue->drain();
        self::assertSame(['alice:enabled', 'bob:deleted', 'carol:created'], $this->ran, 'FIFO, never re-entrant (audit ZJM N1)');

        $queue->defer($this->work('after'));
        $queue->drain();
        self::assertSame(['alice:enabled', 'bob:deleted', 'carol:created', 'after'], $this->ran, 'the guard is released');
    }

    public function testWhileTheQueueDrainsANestedDrainAndResetDoNothing(): void
    {
        $logger = new MemoryLogger();
        $queue  = new AfterCommitQueue($logger);
        $native = new stdClass();
        $queue->hold($native, 1, function () use ($queue): void {
            $this->ran[] = $queue->drain() ? 'nested drain ran' : 'nested drain returned false';
            $queue->reset();
        });
        $queue->hold($native, 1, $this->work('second'));
        $queue->committed($native);
        self::assertTrue($queue->drain());
        self::assertSame(['nested drain returned false', 'second'], $this->ran, 'nothing dropped while draining (audit ZJM R1)');
        self::assertSame([], $logger->records);
    }

    public function testKernelResetUsesTheLevelCheck(): void
    {
        $queue      = new AfterCommitQueue();
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $listener   = new AfterCommitQueueResetListener($queue, new NotifyKitTransactions($this->registry($connection), $queue));
        $native     = new stdClass();
        $queue->hold($native, 1, $this->work('committed'));
        $queue->committed($native);
        $connection->beginTransaction();
        $listener->reset();
        self::assertSame([], $this->ran, 'nothing runs inside a transaction (audit ZJM R1)');
        self::assertSame(1, $queue->readyCount(), 'committed work is kept');
        $connection->commit();
        $listener->reset();
        self::assertSame(['committed'], $this->ran);
        self::assertSame(0, $queue->readyCount());
    }

    public function testTheBoundaryWithoutAResolvableConnectionOnlyDrains(): void
    {
        $queue    = new AfterCommitQueue();
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerNames')->willReturn([]);
        $registry->method('getConnectionNames')->willReturn([]);
        $native = new stdClass();
        $queue->hold($native, 1, $this->work('ready'));
        $queue->committed($native);
        (new AfterCommitQueueResetListener($queue, new NotifyKitTransactions($registry, $queue)))->onBoundary();
        self::assertSame(['ready'], $this->ran);
    }

    private function registry(Connection $connection): ManagerRegistry
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerNames')->willReturn([]);
        $registry->method('getConnectionNames')->willReturn(['default' => 'connection.default']);
        $registry->method('getConnection')->willReturn($connection);

        return $registry;
    }

    /**
     * @return Closure(): void
     */
    private function work(string $name): Closure
    {
        return function () use ($name): void {
            $this->ran[] = $name;
        };
    }
}
