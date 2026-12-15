<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Tests\Fixtures;

use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfig;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfigProviderInterface;

/**
 * Host-style provider whose value changes while the container stays alive (REQ-RUNTIME-004 worker tests).
 */
final class MutableNotifyKitConfigProvider implements NotifyKitConfigProviderInterface
{
    public function __construct(
        public NotifyKitConfig $config = new NotifyKitConfig(),
    ) {
    }

    public function current(): NotifyKitConfig
    {
        return $this->config;
    }
}
