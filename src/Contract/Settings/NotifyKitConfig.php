<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Contract\Settings;

use function is_int;
use function max;
use function min;

/**
 * Effective runtime settings of the bundle (0.7, REQ-RUNTIME-004). Immutable; validates every value it gets, so a
 * provider is never trusted. A value that is not an integer means "no override" (null).
 *
 * - `pageSize`: an override of `inbox.page_size`, clamped to 1..200 (the bounds of the configuration).
 * - `menuLimit`: an override of `inbox.menu_limit`, clamped to 1..100.
 * - `readDays`: a stored age of the read rows retention deletes, clamped to 1..3650. It is only ever a floor, see
 *   {@see self::effectiveReadDays()}: it can keep read rows longer than the configuration, never delete them sooner.
 */
final readonly class NotifyKitConfig
{
    public const MIN_PAGE_SIZE = 1;

    public const MAX_PAGE_SIZE = 200;

    public const MIN_MENU_LIMIT = 1;

    public const MAX_MENU_LIMIT = 100;

    public const MIN_READ_DAYS = 1;

    public const MAX_READ_DAYS = 3650;

    /** Rows of an inbox page; null = no override. */
    public ?int $pageSize;

    /** Rows of the bell panel; null = no override. */
    public ?int $menuLimit;

    /** Days read rows are kept at least; null = no override. */
    public ?int $readDays;

    /**
     * @param mixed $pageSize `page_size`
     * @param mixed $menuLimit `menu_limit`
     * @param mixed $readDays `read_days`
     */
    public function __construct(mixed $pageSize = null, mixed $menuLimit = null, mixed $readDays = null)
    {
        $this->pageSize  = is_int($pageSize) ? max(self::MIN_PAGE_SIZE, min(self::MAX_PAGE_SIZE, $pageSize)) : null;
        $this->menuLimit = is_int($menuLimit) ? max(self::MIN_MENU_LIMIT, min(self::MAX_MENU_LIMIT, $menuLimit)) : null;
        $this->readDays  = is_int($readDays) ? max(self::MIN_READ_DAYS, min(self::MAX_READ_DAYS, $readDays)) : null;
    }

    /**
     * Inbox page size: the stored one, else the configured one.
     */
    public function effectivePageSize(int $configured): int
    {
        return $this->pageSize ?? $configured;
    }

    /**
     * Bell panel length: the stored one, else the configured one.
     */
    public function effectiveMenuLimit(int $configured): int
    {
        return $this->menuLimit ?? $configured;
    }

    /**
     * Age of the read rows retention deletes: `max(stored, configured)`. A stored value can only lengthen it.
     */
    public function effectiveReadDays(int $configured): int
    {
        return $this->readDays === null ? $configured : max($configured, $this->readDays);
    }
}
