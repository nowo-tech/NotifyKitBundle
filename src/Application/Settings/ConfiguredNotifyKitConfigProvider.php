<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Application\Settings;

use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfig;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfigProviderInterface;

/**
 * {@see NotifyKitConfigProviderInterface} that overrides nothing: every setting comes from the bundle configuration
 * (and the `%env()%` values in it), the 0.6 behaviour. The default unless the host opts in to
 * `runtime_settings.source: instance_settings` or aliases the port to its own provider.
 *
 * Immutable and stateless: worker-safe.
 */
final readonly class ConfiguredNotifyKitConfigProvider implements NotifyKitConfigProviderInterface
{
    private NotifyKitConfig $config;

    /**
     * Builds the empty override once.
     */
    public function __construct()
    {
        $this->config = new NotifyKitConfig();
    }

    /**
     * No override.
     */
    public function current(): NotifyKitConfig
    {
        return $this->config;
    }
}
