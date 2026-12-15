<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Infrastructure\Settings;

use Nowo\InstanceSettingsBundle\Settings\InstanceSettingsInterface;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfig;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfigProviderInterface;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitSettings;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * {@see NotifyKitConfigProviderInterface} over the `notify_kit` Instance Settings section
 * ({@see NotifyKitRuntimeSettingsSection}); a field left empty, or holding a value {@see NotifyKitConfig} cannot use,
 * means "no override": the bundle configuration applies. Selected with `runtime_settings.source: instance_settings`.
 *
 * Only the runtime keys of {@see NotifyKitSettings::runtimeKeys()} are read: an env-only setting is never taken from
 * the database.
 *
 * Reads the store on every call and keeps nothing (Instance Settings memoizes per request and clears its memo when a
 * section is saved), so a saved value applies to the next call, in FPM and in worker mode. A store that cannot be read
 * never breaks a page or a retention run: the bundle configuration applies and a warning without any value is logged.
 */
final readonly class InstanceSettingsNotifyKitConfigProvider implements NotifyKitConfigProviderInterface
{
    /**
     * @param InstanceSettingsInterface $settings Instance Settings (the `notify_kit` section)
     * @param LoggerInterface|null $logger warnings without any stored value
     */
    public function __construct(
        private InstanceSettingsInterface $settings,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Stored values over the bundle configuration.
     */
    public function current(): NotifyKitConfig
    {
        try {
            return new NotifyKitConfig(
                $this->settings->getInt(NotifyKitSettings::SECTION . '.' . NotifyKitSettings::PAGE_SIZE),
                $this->settings->getInt(NotifyKitSettings::SECTION . '.' . NotifyKitSettings::MENU_LIMIT),
                $this->settings->getInt(NotifyKitSettings::SECTION . '.' . NotifyKitSettings::READ_DAYS),
            );
        } catch (Throwable $e) {
            // The exception class only: a store error message is not needed and could quote a value.
            $this->logger?->warning('Notify Kit settings could not be read from the instance settings ({exception_class}); using the bundle configuration.', ['exception_class' => $e::class]);

            return new NotifyKitConfig();
        }
    }
}
