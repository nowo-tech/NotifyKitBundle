<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Contract\Settings;

/**
 * Source of the runtime settings of the bundle (0.7, REQ-RUNTIME-004): the inbox page size, the bell menu length and the
 * age of the read rows retention deletes. The full list, env-only settings included, is {@see NotifyKitSettings::SETTINGS}.
 *
 * The inbox controller and the retention service ask the port on every use, never once when the container is built,
 * so a value changed in the database applies to the next request or retention run without a cache clear or a worker
 * restart. The returned {@see NotifyKitConfig} validates every value itself: an implementation is never trusted.
 *
 * Default implementations: `Application\Settings\ConfiguredNotifyKitConfigProvider` (no override: the bundle
 * configuration, the 0.6 behaviour) and, when the host sets `runtime_settings.source: instance_settings`,
 * `Infrastructure\Settings\InstanceSettingsNotifyKitConfigProvider` (the `notify_kit` Instance Settings section). A
 * host serves the settings from its own store by aliasing this interface to its service. An implementation must be
 * worker-safe: do not memoize across requests, or reset the memo with `kernel.reset`.
 */
interface NotifyKitConfigProviderInterface
{
    /**
     * Effective settings for a use happening now.
     */
    public function current(): NotifyKitConfig;
}
