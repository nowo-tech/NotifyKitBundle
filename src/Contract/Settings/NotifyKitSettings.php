<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Contract\Settings;

/**
 * Declared settings of the bundle (0.7, REQ-RUNTIME-004 rule 5), the same list as the table in
 * docs/CONFIGURATION.md: every leaf of the `nowo_notify_kit` configuration tree (a test keeps the two in step).
 *
 * - `source: port`: runtime settings served by {@see NotifyKitConfigProviderInterface}; they may come from the database
 *   (`env_only` false). `key` is the Instance Settings field name (section {@see self::SECTION}); `config` is the
 *   configuration path whose value applies when no override is stored. `read_days` is a floor: the effective
 *   age of the read rows retention deletes is `max(stored, configured)`.
 * - `source: config`: env-only settings (`env_only` true), read from the bundle configuration when the container is
 *   built and never from the database. `why` is the REQ-RUNTIME-004 rule 6 class of the exclusion.
 *
 * `config` is the `nowo_notify_kit` configuration path (`*` is a type, category or other map key; list and map nodes
 * are one setting). The bundle owns no secret. The channel settings (mail, push, Slack) are reserved and not read yet.
 */
final class NotifyKitSettings
{
    /** Instance Settings section name of the runtime settings (key prefix `notify_kit.`). */
    public const SECTION = 'notify_kit';

    public const PAGE_SIZE = 'page_size';

    public const MENU_LIMIT = 'menu_limit';

    public const READ_DAYS = 'read_days';

    /** {@see self::SETTINGS} `source` of the settings served by {@see NotifyKitConfigProviderInterface}. */
    public const SOURCE_PORT = 'port';

    /** {@see self::SETTINGS} `source` of the env-only settings. */
    public const SOURCE_CONFIG = 'config';

    /** Plain display or business value: DB-capable. */
    public const WHY_DISPLAY = 'display';

    /** Compile-time wiring: whether a service, listener, route, mapping or class exists, or which one. */
    public const WHY_WIRING = 'wiring';

    /** Security control (who may see, open or administer notifications). */
    public const WHY_SECURITY = 'security';

    /** Privacy control. */
    public const WHY_PRIVACY = 'privacy';

    /** Resource limit, timeout or throttle. */
    public const WHY_LIMIT = 'limit';

    /** Retention or cap that deletes data, not served by the port. */
    public const WHY_RETENTION = 'retention';

    /** Declared for a later stage, not read by any code yet. */
    public const WHY_RESERVED = 'reserved';

    /** Root key needed before the database. */
    public const WHY_SECRET = 'secret';

    /** UI value kept env-only for now (owner question). */
    public const WHY_UI = 'ui';

    /**
     * Every setting: type, default, secret, env_only, source, configuration path and the class of the setting.
     *
     * @var array<string, array{type: string, default: array<mixed>|bool|float|int|string|null, secret: bool, env_only: bool, source: string, config: string, why: string}>
     */
    public const SETTINGS = [
        // Runtime settings (REQ-RUNTIME-004): from the bundle configuration or, when the host opts in, the database.
        'page_size'  => ['type' => 'int', 'default' => 25, 'secret' => false, 'env_only' => false, 'source' => self::SOURCE_PORT, 'config' => 'inbox.page_size', 'why' => self::WHY_DISPLAY],
        'menu_limit' => ['type' => 'int', 'default' => 15, 'secret' => false, 'env_only' => false, 'source' => self::SOURCE_PORT, 'config' => 'inbox.menu_limit', 'why' => self::WHY_DISPLAY],
        'read_days'  => ['type' => 'int', 'default' => 90, 'secret' => false, 'env_only' => false, 'source' => self::SOURCE_PORT, 'config' => 'retention.read_days', 'why' => self::WHY_DISPLAY],

        // Env-only (rule 6): read when the container is built, never from the database.
        'enabled'                                     => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'enabled', 'why' => self::WHY_WIRING],
        'doctrine.entity_manager'                     => ['type' => 'string', 'default' => 'default', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.entity_manager', 'why' => self::WHY_WIRING],
        'doctrine.table_prefix'                       => ['type' => 'string', 'default' => 'nowo_', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.table_prefix', 'why' => self::WHY_WIRING],
        'doctrine.auto_mapping'                       => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.auto_mapping', 'why' => self::WHY_WIRING],
        'doctrine.close_open_transaction_at_boundary' => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.close_open_transaction_at_boundary', 'why' => self::WHY_WIRING],
        'doctrine.mapping'                            => ['type' => 'enum', 'default' => 'xml', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.mapping', 'why' => self::WHY_WIRING],
        'doctrine.transaction_runner'                 => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'doctrine.transaction_runner', 'why' => self::WHY_WIRING],
        'recipient.type'                              => ['type' => 'string', 'default' => 'user', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'recipient.type', 'why' => self::WHY_WIRING],
        'recipient.class'                             => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'recipient.class', 'why' => self::WHY_WIRING],
        'recipient.id_field'                          => ['type' => 'string', 'default' => 'id', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'recipient.id_field', 'why' => self::WHY_WIRING],
        'recipient.resolver'                          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'recipient.resolver', 'why' => self::WHY_WIRING],
        'recipient.directory'                         => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'recipient.directory', 'why' => self::WHY_WIRING],
        'access.checker'                              => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'access.checker', 'why' => self::WHY_SECURITY],
        'access.default_permission'                   => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'access.default_permission', 'why' => self::WHY_SECURITY],
        'types.*.category'                            => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.category', 'why' => self::WHY_WIRING],
        'types.*.icon'                                => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.icon', 'why' => self::WHY_WIRING],
        'types.*.title_key'                           => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.title_key', 'why' => self::WHY_WIRING],
        'types.*.title_domain'                        => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.title_domain', 'why' => self::WHY_WIRING],
        'types.*.permission'                          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.permission', 'why' => self::WHY_SECURITY],
        'types.*.channels'                            => ['type' => 'map', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.channels', 'why' => self::WHY_WIRING],
        'types.*.in_app_optional'                     => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.in_app_optional', 'why' => self::WHY_WIRING],
        'types.*.locked_channels'                     => ['type' => 'list', 'default' => [], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.locked_channels', 'why' => self::WHY_WIRING],
        'types.*.urgency'                             => ['type' => 'enum', 'default' => 'normal', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.urgency', 'why' => self::WHY_WIRING],
        'types.*.coalesce'                            => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.coalesce', 'why' => self::WHY_WIRING],
        'types.*.in_matrix'                           => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'types.*.in_matrix', 'why' => self::WHY_WIRING],
        'categories.*.label'                          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'categories.*.label', 'why' => self::WHY_WIRING],
        'categories.*.group'                          => ['type' => 'string', 'default' => 'general', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'categories.*.group', 'why' => self::WHY_WIRING],
        'categories.*.order'                          => ['type' => 'int', 'default' => 0, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'categories.*.order', 'why' => self::WHY_WIRING],
        'channels.in_app.enabled'                     => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.in_app.enabled', 'why' => self::WHY_RESERVED],
        'channels.mail.enabled'                       => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.mail.enabled', 'why' => self::WHY_RESERVED],
        'channels.mail.from'                          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.mail.from', 'why' => self::WHY_RESERVED],
        'channels.mail.template'                      => ['type' => 'string', 'default' => '@NowoNotifyKit/email/notification.html.twig', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.mail.template', 'why' => self::WHY_RESERVED],
        'channels.push.enabled'                       => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.push.enabled', 'why' => self::WHY_RESERVED],
        'channels.push.ttl'                           => ['type' => 'int', 'default' => 3600, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.push.ttl', 'why' => self::WHY_RESERVED],
        'channels.slack.enabled'                      => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'channels.slack.enabled', 'why' => self::WHY_RESERVED],
        'delivery.in_app'                             => ['type' => 'enum', 'default' => 'sync', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'delivery.in_app', 'why' => self::WHY_RESERVED],
        'delivery.channels'                           => ['type' => 'enum', 'default' => 'async', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'delivery.channels', 'why' => self::WHY_RESERVED],
        'delivery.transport_hint'                     => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'delivery.transport_hint', 'why' => self::WHY_RESERVED],
        'inbox.repeat_window_seconds'                 => ['type' => 'int', 'default' => 600, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'inbox.repeat_window_seconds', 'why' => self::WHY_LIMIT],
        'realtime.mode'                               => ['type' => 'enum', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'realtime.mode', 'why' => self::WHY_WIRING],
        'realtime.poll_seconds'                       => ['type' => 'int', 'default' => 60, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'realtime.poll_seconds', 'why' => self::WHY_LIMIT],
        'realtime.subscriber_cookie'                  => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'realtime.subscriber_cookie', 'why' => self::WHY_WIRING],
        'realtime.publisher'                          => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'realtime.publisher', 'why' => self::WHY_WIRING],
        'preferences.scopes'                          => ['type' => 'map', 'default' => ['all', 'involved'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'preferences.scopes', 'why' => self::WHY_WIRING],
        'preferences.contexts.provider'               => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'preferences.contexts.provider', 'why' => self::WHY_WIRING],
        'preferences.contexts.label'                  => ['type' => 'string', 'default' => 'notify.context.project', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'preferences.contexts.label', 'why' => self::WHY_WIRING],
        'quiet_hours.default_timezone'                => ['type' => 'string', 'default' => 'UTC', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'quiet_hours.default_timezone', 'why' => self::WHY_RESERVED],
        'quiet_hours.allow_urgent_bypass'             => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'quiet_hours.allow_urgent_bypass', 'why' => self::WHY_RESERVED],
        'digest.modes'                                => ['type' => 'map', 'default' => ['off', 'hourly', 'daily'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'digest.modes', 'why' => self::WHY_RESERVED],
        'digest.default_hour'                         => ['type' => 'int', 'default' => 8, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'digest.default_hour', 'why' => self::WHY_RESERVED],
        'fan_out.max_recipients'                      => ['type' => 'int', 'default' => 1000, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'fan_out.max_recipients', 'why' => self::WHY_LIMIT],
        'fan_out.chunk'                               => ['type' => 'int', 'default' => 200, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'fan_out.chunk', 'why' => self::WHY_RESERVED],
        'limits.cache_pool'                           => ['type' => 'string', 'default' => 'cache.rate_limiter', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'limits.cache_pool', 'why' => self::WHY_RESERVED],
        'limits.per_recipient_channel.limit'          => ['type' => 'int', 'default' => 30, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'limits.per_recipient_channel.limit', 'why' => self::WHY_RESERVED],
        'limits.per_recipient_channel.interval'       => ['type' => 'string', 'default' => '10 minutes', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'limits.per_recipient_channel.interval', 'why' => self::WHY_RESERVED],
        'limits.ui_writes.limit'                      => ['type' => 'int', 'default' => 120, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'limits.ui_writes.limit', 'why' => self::WHY_RESERVED],
        'limits.ui_writes.interval'                   => ['type' => 'string', 'default' => '1 minute', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'limits.ui_writes.interval', 'why' => self::WHY_RESERVED],
        'retention.keep_per_recipient'                => ['type' => 'int', 'default' => 500, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'retention.keep_per_recipient', 'why' => self::WHY_RETENTION],
        'retention.delivery_log_days'                 => ['type' => 'int', 'default' => 30, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'retention.delivery_log_days', 'why' => self::WHY_RESERVED],
        'retention.batch_size'                        => ['type' => 'int', 'default' => 500, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'retention.batch_size', 'why' => self::WHY_RETENTION],
        'links.base_url'                              => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'links.base_url', 'why' => self::WHY_RESERVED],
        'schedule.enabled'                            => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'schedule.enabled', 'why' => self::WHY_RESERVED],
        'schedule.digests'                            => ['type' => 'string', 'default' => '*/15 * * * *', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'schedule.digests', 'why' => self::WHY_RESERVED],
        'schedule.retention'                          => ['type' => 'string', 'default' => '15 4 * * *', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'schedule.retention', 'why' => self::WHY_RESERVED],
        'messenger.max_seconds'                       => ['type' => 'int', 'default' => 50, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'messenger.max_seconds', 'why' => self::WHY_LIMIT],
        'bridges.user_kit'                            => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.user_kit', 'why' => self::WHY_WIRING],
        'bridges.chat_kit'                            => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.chat_kit', 'why' => self::WHY_WIRING],
        'bridges.api_token'                           => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.api_token', 'why' => self::WHY_WIRING],
        'bridges.audit_kit'                           => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.audit_kit', 'why' => self::WHY_WIRING],
        'bridges.mail_kit'                            => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.mail_kit', 'why' => self::WHY_WIRING],
        'bridges.pwa'                                 => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.pwa', 'why' => self::WHY_WIRING],
        'bridges.slack_kit'                           => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.slack_kit', 'why' => self::WHY_WIRING],
        'bridges.brand'                               => ['type' => 'string', 'default' => 'auto', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'bridges.brand', 'why' => self::WHY_WIRING],
        'web_ui.enabled'                              => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.enabled', 'why' => self::WHY_WIRING],
        'web_ui.path_prefix'                          => ['type' => 'string', 'default' => '/notifications', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.path_prefix', 'why' => self::WHY_WIRING],
        'web_ui.preferences_path'                     => ['type' => 'string', 'default' => '/account/notifications', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.preferences_path', 'why' => self::WHY_WIRING],
        'web_ui.layout_template'                      => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.layout_template', 'why' => self::WHY_UI],
        'web_ui.templates.bell'                       => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.bell', 'why' => self::WHY_UI],
        'web_ui.templates.menu'                       => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.menu', 'why' => self::WHY_UI],
        'web_ui.templates.inbox'                      => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.inbox', 'why' => self::WHY_UI],
        'web_ui.templates.preferences'                => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.preferences', 'why' => self::WHY_UI],
        'web_ui.templates.email'                      => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.templates.email', 'why' => self::WHY_UI],
        'web_ui.security.access_roles'                => ['type' => 'list', 'default' => ['ROLE_USER'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.security.access_roles', 'why' => self::WHY_SECURITY],
        'web_ui.security.access_checker'              => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.security.access_checker', 'why' => self::WHY_SECURITY],
        'web_ui.security.preferences_roles'           => ['type' => 'mixed', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.security.preferences_roles', 'why' => self::WHY_SECURITY],
        'web_ui.security.preferences_access_checker'  => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'web_ui.security.preferences_access_checker', 'why' => self::WHY_SECURITY],
        'admin_ui.enabled'                            => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'admin_ui.enabled', 'why' => self::WHY_WIRING],
        'admin_ui.path_prefix'                        => ['type' => 'string', 'default' => '/admin/notifications', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'admin_ui.path_prefix', 'why' => self::WHY_WIRING],
        'admin_ui.security.access_roles'              => ['type' => 'list', 'default' => ['ROLE_ADMIN'], 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'admin_ui.security.access_roles', 'why' => self::WHY_SECURITY],
        'admin_ui.security.access_checker'            => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'admin_ui.security.access_checker', 'why' => self::WHY_SECURITY],
        'admin_ui.security.allow_unauthenticated'     => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'admin_ui.security.allow_unauthenticated', 'why' => self::WHY_SECURITY],
        'api.enabled'                                 => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'api.enabled', 'why' => self::WHY_WIRING],
        'api.prefix'                                  => ['type' => 'string', 'default' => '/api', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'api.prefix', 'why' => self::WHY_WIRING],
        'settings_provider'                           => ['type' => 'string', 'default' => null, 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'settings_provider', 'why' => self::WHY_WIRING],
        'runtime_settings.source'                     => ['type' => 'enum', 'default' => 'config', 'secret' => false, 'env_only' => true, 'source' => self::SOURCE_CONFIG, 'config' => 'runtime_settings.source', 'why' => self::WHY_WIRING],
    ];

    /**
     * Every declared setting.
     *
     * @return array<string, array{type: string, default: array<mixed>|bool|float|int|string|null, secret: bool, env_only: bool, source: string, config: string, why: string}>
     */
    public static function settings(): array
    {
        return self::SETTINGS;
    }

    /**
     * Keys (Instance Settings field names) of the settings the port serves.
     *
     * @return list<string>
     */
    public static function runtimeKeys(): array
    {
        $keys = [];
        foreach (self::SETTINGS as $key => $setting) {
            if ($setting['source'] === self::SOURCE_PORT) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
