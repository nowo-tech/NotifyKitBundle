<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Infrastructure\Settings;

use Nowo\InstanceSettingsBundle\Section\AbstractSettingsSection;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfig;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitSettings;
use Nowo\NotifyKitBundle\Contract\TranslationDomain;
use Symfony\Component\Validator\Constraints\Range;

/**
 * The `notify_kit` Instance Settings section (0.7, REQ-RUNTIME-004): the runtime settings of {@see NotifyKitSettings}
 * that may come from the database. Registered only with `runtime_settings.source: instance_settings`. A field left
 * empty keeps the bundle configuration ({@see InstanceSettingsNotifyKitConfigProvider}). The constraints match the
 * clamp of {@see NotifyKitConfig}.
 */
final class NotifyKitRuntimeSettingsSection extends AbstractSettingsSection
{
    /**
     * `notify_kit`.
     */
    public function getName(): string
    {
        return NotifyKitSettings::SECTION;
    }

    /**
     * Title key.
     */
    public function getLabel(): string
    {
        return 'settings.notify_kit.label';
    }

    /**
     * `NowoNotifyKitBundle`.
     */
    public function getTranslationDomain(): string
    {
        return TranslationDomain::NAME;
    }

    /**
     * Intro key.
     */
    public function getIntro(): string
    {
        return 'settings.notify_kit.intro';
    }

    /**
     * UiKit icon.
     */
    public function getIcon(): string
    {
        return 'tabler:bell';
    }

    /**
     * Fields in form order.
     *
     * @return iterable<SettingField>
     */
    public function getFields(): iterable
    {
        yield SettingField::int(NotifyKitSettings::PAGE_SIZE, null, 'settings.notify_kit.page_size', constraints: [new Range(min: NotifyKitConfig::MIN_PAGE_SIZE, max: NotifyKitConfig::MAX_PAGE_SIZE)]);
        yield SettingField::int(NotifyKitSettings::MENU_LIMIT, null, 'settings.notify_kit.menu_limit', constraints: [new Range(min: NotifyKitConfig::MIN_MENU_LIMIT, max: NotifyKitConfig::MAX_MENU_LIMIT)]);
        yield SettingField::int(NotifyKitSettings::READ_DAYS, null, 'settings.notify_kit.read_days', constraints: [new Range(min: NotifyKitConfig::MIN_READ_DAYS, max: NotifyKitConfig::MAX_READ_DAYS)]);
    }
}
