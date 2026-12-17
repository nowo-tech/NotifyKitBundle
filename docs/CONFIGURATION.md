# Configuration

Root key: `nowo_notify_kit`. The tree is **strict** (REQ-SF-006): unknown keys and invalid values are refused at
container build, and the message names the path and the allowed values. Every key of contract §7 is accepted from S0;
the column *Used from* says which slice reads it. Nothing is registered while `enabled` is false.

## Table of contents

- [Full reference](#full-reference)
  - [Keys read in S1](#keys-read-in-s1)
  - [Keys read in S2](#keys-read-in-s2)
  - [Keys read in S3](#keys-read-in-s3)
- [Runtime settings (REQ-RUNTIME-004)](#runtime-settings-req-runtime-004)
  - [Served by the port (may come from the database)](#served-by-the-port-may-come-from-the-database)
  - [Every setting](#every-setting)
- [Container parameters](#container-parameters)
- [Validation rules](#validation-rules)

## Full reference

```yaml
nowo_notify_kit:
    enabled: false
    doctrine: { entity_manager: default, table_prefix: 'nowo_', auto_mapping: true, close_open_transaction_at_boundary: false, mapping: xml, transaction_runner: null }
    recipient: { type: user, class: null, id_field: id, resolver: null, directory: null }
    access: { checker: null, default_permission: null }   # the container refuses a type with a permission and no checker (Q-O6)
    types:                                                # merged with tagged TypeProviderInterface services and bridges
        # invitation_accepted: { category: account, icon: 'tabler:mail-check', permission: null, channels: { in_app: true, mail: false } }
        # Other keys: title_key (null), title_domain (null = messages), in_app_optional (false, Q-O2), locked_channels ([]), urgency (low|normal|high),
        #             coalesce (true), in_matrix (true)
    categories:
        # account: { label: 'notify.category.account', group: general, order: 10 }
    channels:
        in_app: { enabled: true }
        mail:   { enabled: auto, from: null, template: '@NowoNotifyKit/email/notification.html.twig' }
        push:   { enabled: auto, ttl: 3600 }
        slack:  { enabled: auto }
    delivery: { in_app: sync, channels: async, transport_hint: null }  # async falls back to sync without Messenger (Q-O3)
    inbox: { repeat_window_seconds: 600, menu_limit: 15, page_size: 25 }
    realtime: { mode: auto, poll_seconds: 60, subscriber_cookie: true, publisher: null }  # auto = mercure if installed, else poll; off
    preferences: { scopes: [all, involved], contexts: { provider: null, label: 'notify.context.project' } }
    quiet_hours: { default_timezone: UTC, allow_urgent_bypass: true }
    digest: { modes: [off, hourly, daily], default_hour: 8 }
    fan_out: { max_recipients: 1000, chunk: 200 }
    limits:
        cache_pool: cache.rate_limiter
        per_recipient_channel: { limit: 30, interval: '10 minutes' }
        ui_writes: { limit: 120, interval: '1 minute' }
    retention: { read_days: 90, keep_per_recipient: 500, delivery_log_days: 30, batch_size: 500 }   # Q-O8
    links: { base_url: null }                     # null = router default_uri
    schedule: { enabled: false, digests: '*/15 * * * *', retention: '15 4 * * *' }
    messenger: { max_seconds: 50 }
    bridges: { user_kit: auto, chat_kit: auto, api_token: auto, audit_kit: auto, mail_kit: auto, pwa: auto, slack_kit: auto, brand: auto }
    web_ui:
        enabled: false
        path_prefix: '/notifications'             # inbox page, bell JSON
        preferences_path: '/account/notifications'
        layout_template: null
        templates: { bell: null, menu: null, inbox: null, preferences: null, email: null }
        security:
            access_roles: ['ROLE_USER']
            access_checker: null
            preferences_roles: null                 # S3; null = access_roles
            preferences_access_checker: null        # S3; PreferencesAccessCheckerInterface service
    admin_ui:
        enabled: false
        path_prefix: '/admin/notifications'
        security: { access_roles: ['ROLE_ADMIN'], access_checker: null, allow_unauthenticated: false }
    api: { enabled: false, prefix: '/api' }       # <prefix>/notifications/v1 (Q-O7), container parameter %nowo_notify_kit.api_prefix%
    settings_provider: null
```

| Key | Used from |
| --- | --- |
| `enabled`, `doctrine`, `recipient` (`type`, `class`, `id_field`, `resolver`), `access` (write time), `types`, `categories`, `inbox.repeat_window_seconds`, `fan_out.max_recipients`, `retention` (`read_days`, `keep_per_recipient`, `batch_size`), `messenger` | S1 |
| `recipient.directory`, `access` (read time), `inbox.menu_limit` / `page_size`, `realtime`, `web_ui`, `admin_ui` | S2 |
| `preferences`, `web_ui.preferences_path`, `web_ui.templates.preferences`, `web_ui.security.preferences_*`, `bridges.audit_kit` | S3 |
| `channels`, `delivery`, `quiet_hours`, `digest`, `fan_out.chunk`, `limits`, `links`, `schedule`, `retention.delivery_log_days` | S4 |
| `bridges`, `settings_provider` | S5 |
| `api` | S6 |

### Keys read in S1

| Key | Effect |
| --- | --- |
| `doctrine.entity_manager` | The entity manager (or DBAL connection) whose connection holds the tables; standard hosts get the mapping prepended there |
| `doctrine.table_prefix` | Prefix of the tables and their index names (default `nowo_`) |
| `doctrine.auto_mapping` | `false` for DDD hosts that register the XML mapping themselves |
| `doctrine.close_open_transaction_at_boundary` | default `false`: the bundle's connection still inside a transaction at the end of a request / command / message is logged and left alone (tests wrapping the kernel in a transaction, a commit in `kernel.terminate`); `true` closes it, rolling the transaction back (FrankenPHP worker-mode hosts that never span a request with a transaction). See the delivery model in [USAGE.md](USAGE.md) |
| `doctrine.mapping` | `xml` (plain domain classes, default) or `attribute` (twin record classes, same schema) |
| `doctrine.transaction_runner` | A `Nowo\TransactionContract\TransactionRunnerInterface` service for the bundle writes (e.g. a retrying adapter); it must work on the bundle connection and flush no EntityManager. `null` = one attempt per write (`nowo-tech/transaction-doctrine`) |
| `recipient.class` / `id_field` / `type` | The default Doctrine `RecipientResolverInterface` (none is registered without `class` or `resolver`) |
| `recipient.resolver` | Your `RecipientResolverInterface` service |
| `access.checker` / `default_permission` | Your `RecipientAccessCheckerInterface` service; the permission of unknown types with a context |
| `types` / `categories` | The registry (merged with tagged `TypeProviderInterface` services) |
| `inbox.repeat_window_seconds` | Coalescing window (0 = never coalesce) |
| `fan_out.max_recipients` | Most recipients per request |
| `retention.*`, `messenger.max_seconds` | `nowo:notify-kit:prune` and `PruneNotificationsMessage` |

### Keys read in S2

| Key | Effect |
| --- | --- |
| `recipient.directory` | Your `RecipientDirectoryInterface` service (display names of actors); `null` = the user object through the recipient resolver (`__toString()`, `getEmail()`, `getLocale()`) |
| `access.checker` / `default_permission` (read time) | The same checker filters the inbox at read time: asked once per permission with every context of the person's rows |
| `types.<key>.title_domain` | Translation domain of the type's `title_key` (default `messages`) |
| `inbox.menu_limit` / `page_size` | Rows in the bell menu / per inbox page |
| `realtime.mode` | `auto` (Mercure when a hub service exists, else `poll`), `mercure` (refuses to build without a hub), `poll`, `off` |
| `realtime.poll_seconds` | Poll interval of the bell (paused while the tab is hidden) |
| `realtime.subscriber_cookie` | `true`: the bell sets the Mercure subscriber cookie for the person's own topic. `false`: no cookie; your JWT must hold `RealtimeTopics::subscribeClaimFor()` ([USAGE](USAGE.md#the-mercure-subscriber-cookie)) |
| `realtime.publisher` | Your `RealtimePublisherInterface` service (used as is; effective mode `host`) |
| `preferences.contexts.provider` | Your `ContextProviderInterface` service (context labels on the rows; S3: the per-context switches and overrides) |
| `web_ui.enabled` / `path_prefix` / `layout_template` / `templates.{bell,menu,inbox}` | The inbox page, bell endpoints and templates; needs `recipient.class` or `recipient.resolver`, Twig, forms, CSRF and SecurityBundle |
| `web_ui.security.access_roles` / `access_checker` | REQ-UI-002: one of the roles (`[]` = any logged-in person), or your `InboxAccessCheckerInterface` service |
| `admin_ui.enabled` / `path_prefix` / `security.*` | The operator page: `access_roles` (`ROLE_ADMIN`), `access_checker` (`OperatorAccessCheckerInterface`), `allow_unauthenticated` (demo only: also lets the page run without SecurityBundle) |

### Keys read in S3

| Key | Effect |
| --- | --- |
| `types.<key>.channels` / `locked_channels` / `in_app_optional` / `in_matrix` | The matrix: its columns are `in_app` plus every channel a registered type names; a category's cell is on by default when one of its types is; a cell is locked (always on, no checkbox) when every type of the category locks that channel. `in_app` is locked unless `in_app_optional: true` (Q-O2); `in_matrix: false` keeps a type's category off the page |
| `preferences.scopes` | `[all, involved]` shows a scope select per category; `[all]` hides it (a save with `involved` is refused) |
| `preferences.contexts.provider` | Your `ContextProviderInterface` service: `contextsFor()` is the list of contexts a person may switch off or override (**only these**: any other context is refused, 404 on the page) |
| `web_ui.preferences_path` | Path of the preferences page and its endpoints (default `/account/notifications`) |
| `web_ui.templates.preferences` | Your page template (extend `@!NowoNotifyKitBundle/preferences/index.html.twig`) |
| `web_ui.security.preferences_roles` | Roles that open the preferences page; `null` (default) = `access_roles`; `[]` = any logged-in person |
| `web_ui.security.preferences_access_checker` | Your `PreferencesAccessCheckerInterface` service (REQ-UI-002) |
| `bridges.audit_kit` | `auto` (default): record `notify.preferences_changed` and `notify.retention_run` in AuditKit's action log when it is on **and** `nowo_audit_kit.action_log.flush_mode` is `isolated` (otherwise off, with a container log line: the bundle never flushes your entity manager); `true`: refuse to build without it or in another flush mode; `false`: never |
| `fan_out.max_recipients` | Also caps `NotificationRequest::$involved` (audit QL-I3) |

## Runtime settings (REQ-RUNTIME-004)

Since 0.7 the inbox page size, the bell panel length and the age of the read rows retention deletes are served by one
port, `Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfigProviderInterface::current(): NotifyKitConfig`.
`InboxController` and `Retention` ask it on every use, never when the container is built, so a value saved in the
database applies to the next request or retention run without a cache clear or a worker restart (FrankenPHP worker
mode, no kernel reset). `NotifyKitConfig` validates every value: a provider is never trusted. The same list is exposed
in code as `NotifyKitSettings::SETTINGS` / `settings()`, and `NotifyKitSettings::runtimeKeys()` lists the keys the port
serves; a test keeps the table below in step with the configuration tree (every key is listed).

`runtime_settings.source` (env-only, default `config`) selects the default provider: `config` overrides nothing (the
0.6 behaviour), `instance_settings` serves the `notify_kit` section of `nowo-tech/instance-settings-bundle` (`^1.25`).
The build fails when `instance_settings` is chosen and that bundle is absent. A host can also alias the port to its own
provider. `settings_provider` stays reserved and unused.

**Classification (REQ-RUNTIME-004 rule 6).** Only a plain display or business value is DB-capable. Everything else is
env-only, read when the container is built and never from the database: security controls, limits, caps that delete
data, compile-time wiring, UI classes and templates, and the settings of the stages that are not shipped yet.

### Served by the port (may come from the database)

| Key | Type and range | Default | Secret | Env-only | An invalid value |
| --- | --- | --- | --- | --- | --- |
| `page_size` (configuration `inbox.page_size`) | int, 1..200 | the configuration (`25`) | no | no | clamped; a stored non-integer means no override |
| `menu_limit` (configuration `inbox.menu_limit`) | int, 1..100 | the configuration (`15`) | no | no | clamped; a stored non-integer means no override |
| `read_days` (configuration `retention.read_days`) | int, 1..3650 days | the configuration (`90`) | no | no | clamped; a stored non-integer means no override |

`read_days` is a floor: the effective age is `max(stored, retention.read_days)`. It can keep read rows longer, never
delete them sooner. `retention.delivery_log_days` is declared but no code reads it yet, so it is not served.

### Every setting

`Class`: *display* (DB-capable), *wiring*, *security*, *limit*, *retention*, *reserved* or *ui*. `Env-only` = read when
the container is built, never from the database. The bundle owns no secret and makes no outbound request.

| Key | Type | Default | Secret | Env-only | Class and why |
| --- | --- | --- | --- | --- | --- |
| `inbox.page_size` | int | `25` | no | **no** | display / business value (DB-capable) |
| `inbox.menu_limit` | int | `15` | no | **no** | display / business value (DB-capable) |
| `retention.read_days` | int | `90` | no | **no** | display / business value (DB-capable) |
| `enabled` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.entity_manager` | string | `default` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.table_prefix` | string | `nowo_` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.auto_mapping` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.close_open_transaction_at_boundary` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.mapping` | enum | `xml` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `doctrine.transaction_runner` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `recipient.type` | string | `user` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `recipient.class` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `recipient.id_field` | string | `id` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `recipient.resolver` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `recipient.directory` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `access.checker` | string | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `access.default_permission` | string | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `types.*.category` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.icon` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.title_key` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.title_domain` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.permission` | string | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `types.*.channels` | map | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.in_app_optional` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.locked_channels` | list | `[]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.urgency` | enum | `normal` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.coalesce` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `types.*.in_matrix` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `categories.*.label` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `categories.*.group` | string | `general` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `categories.*.order` | int | `0` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `channels.in_app.enabled` | bool | `true` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `channels.mail.enabled` | string | `auto` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `channels.mail.from` | string | - | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `channels.mail.template` | string | `@NowoNotifyKit/email/notification.html.twig` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `channels.push.enabled` | string | `auto` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `channels.push.ttl` | int | `3600` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `channels.slack.enabled` | string | `auto` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `delivery.in_app` | enum | `sync` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `delivery.channels` | enum | `async` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `delivery.transport_hint` | string | - | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `inbox.repeat_window_seconds` | int | `600` | no | yes | resource limit / timeout / throttle |
| `realtime.mode` | enum | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `realtime.poll_seconds` | int | `60` | no | yes | resource limit / timeout / throttle |
| `realtime.subscriber_cookie` | bool | `true` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `realtime.publisher` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `preferences.scopes` | map | `["all", "involved"]` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `preferences.contexts.provider` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `preferences.contexts.label` | string | `notify.context.project` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `quiet_hours.default_timezone` | string | `UTC` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `quiet_hours.allow_urgent_bypass` | bool | `true` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `digest.modes` | map | `["off", "hourly", "daily"]` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `digest.default_hour` | int | `8` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `fan_out.max_recipients` | int | `1000` | no | yes | resource limit / timeout / throttle |
| `fan_out.chunk` | int | `200` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `limits.cache_pool` | string | `cache.rate_limiter` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `limits.per_recipient_channel.limit` | int | `30` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `limits.per_recipient_channel.interval` | string | `10 minutes` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `limits.ui_writes.limit` | int | `120` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `limits.ui_writes.interval` | string | `1 minute` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `retention.keep_per_recipient` | int | `500` | no | yes | retention or cap: it deletes data, so only the read-row age is served by the port (a floor) |
| `retention.delivery_log_days` | int | `30` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `retention.batch_size` | int | `500` | no | yes | retention or cap: it deletes data, so only the read-row age is served by the port (a floor) |
| `links.base_url` | string | - | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `schedule.enabled` | bool | `false` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `schedule.digests` | string | `*/15 * * * *` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `schedule.retention` | string | `15 4 * * *` | no | yes | reserved: declared for a later stage and not read by any code yet; env-only until it ships (owner question) |
| `messenger.max_seconds` | int | `50` | no | yes | resource limit / timeout / throttle |
| `bridges.user_kit` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `bridges.chat_kit` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `bridges.api_token` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `bridges.audit_kit` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `bridges.mail_kit` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `bridges.pwa` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `bridges.slack_kit` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `bridges.brand` | string | `auto` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `web_ui.enabled` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `web_ui.path_prefix` | string | `/notifications` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `web_ui.preferences_path` | string | `/account/notifications` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `web_ui.layout_template` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.bell` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.menu` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.inbox` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.preferences` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.templates.email` | string | - | no | yes | UI value kept env-only for now (owner question) |
| `web_ui.security.access_roles` | list | `["ROLE_USER"]` | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `web_ui.security.access_checker` | string | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `web_ui.security.preferences_roles` | mixed | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `web_ui.security.preferences_access_checker` | string | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `admin_ui.enabled` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `admin_ui.path_prefix` | string | `/admin/notifications` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `admin_ui.security.access_roles` | list | `["ROLE_ADMIN"]` | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `admin_ui.security.access_checker` | string | - | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `admin_ui.security.allow_unauthenticated` | bool | `false` | no | yes | security control (it decides who is signed in, locked out or kept, who may see data, or deletes data) |
| `api.enabled` | bool | `false` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `api.prefix` | string | `/api` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `settings_provider` | string | - | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |
| `runtime_settings.source` | enum | `config` | no | yes | compile-time wiring: whether a service, listener, route, mapping or class exists, or which one |

## Container parameters

| Parameter | Value |
| --- | --- |
| `nowo_notify_kit.enabled` | `enabled` |
| `nowo_notify_kit.api_prefix` | `api.prefix` |
| `nowo_notify_kit.table_prefix` | `doctrine.table_prefix` |
| `nowo_notify_kit.config` | the processed tree |
| `nowo_notify_kit.realtime_mode` | the effective realtime mode: `mercure`, `host`, `poll` or `off` (enabled bundle) |
| `nowo_notify_kit.realtime_requested` | `realtime.mode` as configured (enabled bundle) |

## Validation rules

- Deny by default (Q-O6): a type with a `permission`, or `access.default_permission`, needs `access.checker` (types
  from tagged providers are checked when the registry is built).
- Type keys: `^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)*$` (e.g. `issue.assigned`); category keys and `recipient.type`:
  `^[a-z][a-z0-9_]{0,31}$`; a type needs a `category`.
- `quiet_hours.default_timezone`: a PHP time zone identifier; `digest.default_hour`: 0 to 23.
- `links.base_url`: null or an absolute `http(s)://` URL without a trailing slash.
- Tri-state switches (`channels.*.enabled`, `bridges.*`): `true`, `false` or `"auto"`.
- Paths: absolute, no trailing slash. Rate-limit intervals: `<n> second|minute|hour|day[s]`. Schedules: five-field cron.
