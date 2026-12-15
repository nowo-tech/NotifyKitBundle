<?php

declare(strict_types=1);

namespace Nowo\NotifyKitBundle\Tests\Unit\Settings;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Nowo\InstanceSettingsBundle\NowoInstanceSettingsBundle;
use Nowo\InstanceSettingsBundle\Section\SettingField;
use Nowo\NotifyKitBundle\Application\Default\NoContextProvider;
use Nowo\NotifyKitBundle\Application\Default\ResolverRecipientDirectory;
use Nowo\NotifyKitBundle\Application\Retention\Retention;
use Nowo\NotifyKitBundle\Application\Settings\ConfiguredNotifyKitConfigProvider;
use Nowo\NotifyKitBundle\Application\TypeRegistry;
use Nowo\NotifyKitBundle\Contract\InboxInterface;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfig;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitConfigProviderInterface;
use Nowo\NotifyKitBundle\Contract\Settings\NotifyKitSettings;
use Nowo\NotifyKitBundle\DependencyInjection\Configuration;
use Nowo\NotifyKitBundle\DependencyInjection\NowoNotifyKitExtension;
use Nowo\NotifyKitBundle\Infrastructure\Persistence\AfterCommitQueue;
use Nowo\NotifyKitBundle\Infrastructure\Persistence\DbalNotificationStore;
use Nowo\NotifyKitBundle\Infrastructure\Persistence\NotifyKitTransactions;
use Nowo\NotifyKitBundle\Infrastructure\Settings\InstanceSettingsNotifyKitConfigProvider;
use Nowo\NotifyKitBundle\Infrastructure\Settings\NotifyKitRuntimeSettingsSection;
use Nowo\NotifyKitBundle\Presentation\Controller\InboxController;
use Nowo\NotifyKitBundle\Presentation\Http\CurrentRecipient;
use Nowo\NotifyKitBundle\Presentation\Security\RoleAccessChecker;
use Nowo\NotifyKitBundle\Presentation\Title\NotificationTitles;
use Nowo\NotifyKitBundle\Presentation\View\RelativeTime;
use Nowo\NotifyKitBundle\Tests\Fixtures\MemoryLogger;
use Nowo\NotifyKitBundle\Tests\Fixtures\MutableNotifyKitConfigProvider;
use Nowo\NotifyKitBundle\Tests\Fixtures\RecordingInstanceSettings;
use Nowo\NotifyKitBundle\Tests\Fixtures\Sqlite;
use Nowo\NotifyKitBundle\Tests\Fixtures\SteppingClock;
use Nowo\NotifyKitBundle\Tests\Fixtures\Web\WebRecipientResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Config\Definition\ArrayNode;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\NodeInterface;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Config\Definition\PrototypedArrayNode;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\Constraints\Range;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

use function array_filter;
use function array_keys;
use function array_map;
use function array_pop;
use function array_values;
use function iterator_to_array;
use function json_encode;
use function sort;
use function sprintf;

use const JSON_THROW_ON_ERROR;

/**
 * REQ-RUNTIME-004 (0.7): the settings port, its value object, the declared settings, the Instance Settings provider and
 * section, and the two consumers (inbox page sizes, read-row retention).
 */
#[CoversClass(NotifyKitConfig::class)]
#[CoversClass(ConfiguredNotifyKitConfigProvider::class)]
#[CoversClass(InstanceSettingsNotifyKitConfigProvider::class)]
#[CoversClass(NotifyKitRuntimeSettingsSection::class)]
#[CoversClass(NotifyKitSettings::class)]
#[CoversClass(NowoNotifyKitExtension::class)]
#[CoversClass(Retention::class)]
#[CoversClass(InboxController::class)]
final class RuntimeSettingsTest extends TestCase
{
    public function testNoOverrideByDefault(): void
    {
        $config = (new ConfiguredNotifyKitConfigProvider())->current();
        self::assertNull($config->pageSize);
        self::assertNull($config->menuLimit);
        self::assertNull($config->readDays);
        self::assertSame([25, 15, 90], [$config->effectivePageSize(25), $config->effectiveMenuLimit(15), $config->effectiveReadDays(90)]);
    }

    public function testEveryValueIsValidated(): void
    {
        self::assertSame(60, (new NotifyKitConfig(60))->pageSize);
        self::assertSame(NotifyKitConfig::MIN_PAGE_SIZE, (new NotifyKitConfig(0))->pageSize);
        self::assertSame(NotifyKitConfig::MAX_PAGE_SIZE, (new NotifyKitConfig(10_000))->pageSize);
        self::assertSame(NotifyKitConfig::MIN_MENU_LIMIT, (new NotifyKitConfig(null, -1))->menuLimit);
        self::assertSame(NotifyKitConfig::MAX_MENU_LIMIT, (new NotifyKitConfig(null, 1000))->menuLimit);
        self::assertSame(NotifyKitConfig::MIN_READ_DAYS, (new NotifyKitConfig(null, null, 0))->readDays);
        self::assertSame(NotifyKitConfig::MAX_READ_DAYS, (new NotifyKitConfig(null, null, 99_999))->readDays);
        foreach (['60', 60.5, true, [], null, ''] as $notAnInteger) {
            $config = new NotifyKitConfig($notAnInteger, $notAnInteger, $notAnInteger);
            self::assertSame([null, null, null], [$config->pageSize, $config->menuLimit, $config->readDays]);
        }
    }

    public function testStoredReadDaysIsOnlyAFloor(): void
    {
        self::assertSame(200, (new NotifyKitConfig(null, null, 200))->effectiveReadDays(90));
        self::assertSame(90, (new NotifyKitConfig(null, null, 7))->effectiveReadDays(90));
        self::assertSame([10, 5], [(new NotifyKitConfig(10, 5))->effectivePageSize(25), (new NotifyKitConfig(10, 5))->effectiveMenuLimit(15)]);
    }

    public function testInstanceSettingsProviderReadsTheStoreOnEveryCall(): void
    {
        $settings = new RecordingInstanceSettings();
        $provider = new InstanceSettingsNotifyKitConfigProvider($settings);

        self::assertNull($provider->current()->pageSize, 'an empty field means no override');

        $settings->values = ['notify_kit.page_size' => 90, 'notify_kit.menu_limit' => 7, 'notify_kit.read_days' => 120];
        $config           = $provider->current();
        self::assertSame([90, 7, 120], [$config->pageSize, $config->menuLimit, $config->readDays]);

        $settings->values = ['notify_kit.page_size' => 99_999_999, 'notify_kit.read_days' => 'long'];
        self::assertSame(NotifyKitConfig::MAX_PAGE_SIZE, $provider->current()->pageSize);
        self::assertNull($provider->current()->readDays);
    }

    public function testOnlyRuntimeKeysAreRead(): void
    {
        $settings = new RecordingInstanceSettings(['notify_kit.retention.keep_per_recipient' => 1, 'notify_kit.web_ui.security.access_roles' => 'x']);
        (new InstanceSettingsNotifyKitConfigProvider($settings))->current();

        self::assertSame(array_map(static fn (string $key): string => 'notify_kit.' . $key, NotifyKitSettings::runtimeKeys()), $settings->keys);
        self::assertSame([], $settings->secretKeys);
    }

    public function testAStoreThatCannotBeReadFallsBackAndLogsTheClassOnly(): void
    {
        $logger   = new MemoryLogger();
        $settings = new RecordingInstanceSettings([], new RuntimeException('detail that must not leak'));

        self::assertNull((new InstanceSettingsNotifyKitConfigProvider($settings, $logger))->current()->pageSize);
        self::assertSame(['exception_class' => RuntimeException::class], $logger->records[0][2]);
        self::assertStringNotContainsString('must not leak', json_encode($logger->records, JSON_THROW_ON_ERROR));

        // No logger: still falls back.
        self::assertNull((new InstanceSettingsNotifyKitConfigProvider($settings))->current()->readDays);
    }

    public function testDeclaredSettingsAndRuntimeKeys(): void
    {
        self::assertSame(NotifyKitSettings::SETTINGS, NotifyKitSettings::settings());
        self::assertSame(['page_size', 'menu_limit', 'read_days'], NotifyKitSettings::runtimeKeys());
        self::assertSame([], $this->keysWhere('secret', true));
        self::assertSame(['page_size', 'menu_limit', 'read_days'], $this->keysWhere('env_only', false));

        // Rule 6: security controls, limits, caps and wiring stay env-only.
        $envOnly = $this->keysWhere('env_only', true);
        foreach (['access.checker', 'web_ui.security.access_roles', 'admin_ui.security.allow_unauthenticated', 'retention.keep_per_recipient', 'retention.batch_size', 'retention.delivery_log_days', 'fan_out.max_recipients', 'messenger.max_seconds', 'runtime_settings.source'] as $key) {
            self::assertContains($key, $envOnly);
        }
    }

    public function testDeclaredSettingsAreEveryConfigurationKey(): void
    {
        $tree     = (new Configuration())->getConfigTreeBuilder()->buildTree();
        $leaves   = $this->leaves($tree);
        $declared = array_map(static fn (array $setting): string => $setting['config'], array_values(NotifyKitSettings::SETTINGS));

        sort($leaves);
        sort($declared);
        self::assertSame($leaves, $declared, 'docs/CONFIGURATION.md and NotifyKitSettings::SETTINGS list every configuration key');
    }

    public function testSectionDeclaresTheRuntimeFieldsOnly(): void
    {
        $section = new NotifyKitRuntimeSettingsSection();
        self::assertSame('notify_kit', $section->getName());
        self::assertSame('NowoNotifyKitBundle', $section->getTranslationDomain());
        self::assertSame('settings.notify_kit.label', $section->getLabel());
        self::assertSame('settings.notify_kit.intro', $section->getIntro());
        self::assertSame('tabler:bell', $section->getIcon());

        $fields = iterator_to_array($section->getFields(), false);
        self::assertSame(NotifyKitSettings::runtimeKeys(), array_map(static fn (SettingField $field): string => $field->name, $fields));
        $ranges = array_map(static fn (SettingField $field): Range => array_values(array_filter($field->constraints, static fn (mixed $constraint): bool => $constraint instanceof Range))[0], $fields);
        self::assertSame([NotifyKitConfig::MIN_PAGE_SIZE, NotifyKitConfig::MAX_PAGE_SIZE], [$ranges[0]->min, $ranges[0]->max]);
        self::assertSame([NotifyKitConfig::MIN_MENU_LIMIT, NotifyKitConfig::MAX_MENU_LIMIT], [$ranges[1]->min, $ranges[1]->max]);
        self::assertSame([NotifyKitConfig::MIN_READ_DAYS, NotifyKitConfig::MAX_READ_DAYS], [$ranges[2]->min, $ranges[2]->max]);
    }

    public function testExtensionDefaultsToTheConfiguredProvider(): void
    {
        $container = $this->loaded([]);

        self::assertSame(ConfiguredNotifyKitConfigProvider::class, (string) $container->getAlias(NotifyKitConfigProviderInterface::class));
        self::assertTrue($container->getAlias(NotifyKitConfigProviderInterface::class)->isPublic());
        self::assertFalse($container->hasDefinition(NotifyKitRuntimeSettingsSection::class));
        self::assertFalse($container->hasDefinition(InstanceSettingsNotifyKitConfigProvider::class));

        $argument = $container->getDefinition(Retention::class)->getArgument('$settings');
        self::assertInstanceOf(Reference::class, $argument);
        self::assertSame(NotifyKitConfigProviderInterface::class, (string) $argument);
    }

    public function testExtensionRegistersTheInstanceSettingsProviderAndSectionOnOptIn(): void
    {
        $container = $this->loaded(['runtime_settings' => ['source' => 'instance_settings']]);

        self::assertSame(InstanceSettingsNotifyKitConfigProvider::class, (string) $container->getAlias(NotifyKitConfigProviderInterface::class));
        self::assertTrue($container->getDefinition(NotifyKitRuntimeSettingsSection::class)->hasTag(NowoInstanceSettingsBundle::SECTION_TAG));
        self::assertTrue($container->hasDefinition(ConfiguredNotifyKitConfigProvider::class));
    }

    public function testOptInWithoutInstanceSettingsFailsTheBuild(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('nowo-tech/instance-settings-bundle is not installed');
        (new NowoNotifyKitExtension('App\\Missing\\InstanceSettingsInterface'))
            ->load([['enabled' => true, 'recipient' => ['resolver' => 'app.resolver'], 'runtime_settings' => ['source' => 'instance_settings']]], new ContainerBuilder());
    }

    public function testUnknownSourceIsRefused(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        (new Processor())->processConfiguration(new Configuration(), [['runtime_settings' => ['source' => 'database']]]);
    }

    public function testTheInboxAsksThePortOnEveryRequestWithoutARebuild(): void
    {
        $provider = new MutableNotifyKitConfigProvider();
        $limits   = [];
        $inbox    = $this->createStub(InboxInterface::class);
        $inbox->method('page')->willReturnCallback(static function ($recipient, $filter, $after, int $limit) use (&$limits): never {
            $limits[] = $limit;

            throw new RuntimeException('stop');
        });
        $controller = $this->controller($inbox, $provider);

        foreach ([new NotifyKitConfig(), new NotifyKitConfig(7, 3), new NotifyKitConfig(5000, 5000)] as $config) {
            $provider->config = $config;
            foreach (['index', 'menu'] as $action) {
                try {
                    $controller->{$action}(Request::create('/notifications'));
                } catch (RuntimeException) {
                    // the stubbed page() stops the request after recording its limit
                }
            }
        }

        // index (page_size 25) then menu (menu_limit 15); a stored value replaces them; stored values are clamped.
        self::assertSame([25, 15, 7, 3, 200, 100], $limits);
    }

    public function testRetentionAsksThePortOnEveryRunAndAStoredAgeOnlyLengthensIt(): void
    {
        $connection = Sqlite::connection();
        $provider   = new MutableNotifyKitConfigProvider();
        $retention  = $this->retention($connection, $provider);
        // A row read 318 days before the run: deleted by the configured 90 days, kept by a stored 400.
        $this->insertReadRow($connection, 1);
        $provider->config = new NotifyKitConfig(null, null, 400);
        self::assertSame(0, $retention->run()->read);
        self::assertSame(1, $this->rows($connection));

        // A shorter stored age never deletes sooner than the configuration: 7 days is ignored, 90 applies.
        $provider->config = new NotifyKitConfig(null, null, 7);
        $this->insertReadRow($connection, 2);
        self::assertSame(2, $retention->run()->read);
        self::assertSame(0, $this->rows($connection));
    }

    /**
     * @return list<string>
     */
    private function keysWhere(string $flag, bool $value): array
    {
        return array_keys(array_filter(NotifyKitSettings::settings(), static fn (array $setting): bool => $setting[$flag] === $value));
    }

    /**
     * @return list<string>
     */
    private function leaves(NodeInterface $root): array
    {
        $leaves = [];
        $stack  = [[$root, '']];
        while ($stack !== []) {
            [$node, $path] = array_pop($stack);
            if ($node instanceof PrototypedArrayNode && $node->getPrototype() instanceof ArrayNode) {
                $stack[] = [$node->getPrototype(), $path . '.*'];
            } elseif ($node instanceof ArrayNode && !$node instanceof PrototypedArrayNode) {
                foreach ($node->getChildren() as $name => $child) {
                    $stack[] = [$child, $path === '' ? $name : $path . '.' . $name];
                }
            } else {
                $leaves[] = $path;
            }
        }

        return $leaves;
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loaded(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new NowoNotifyKitExtension())->load([['enabled' => true, 'recipient' => ['resolver' => 'app.resolver']] + $config], $container);

        return $container;
    }

    private function controller(InboxInterface $inbox, NotifyKitConfigProviderInterface $settings): InboxController
    {
        $translator = new Translator('en');
        $types      = TypeRegistry::create([], [], [], false, null);
        $user       = new InMemoryUser('alice', null, ['ROLE_USER']);
        $tokens     = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $csrf = $this->createStub(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->willReturn(true);
        // The filter form is not under test: an unsubmitted stub keeps the request on its way to the inbox page call.
        $filters = $this->createStub(FormInterface::class);
        $filters->method('isSubmitted')->willReturn(false);
        $forms = $this->createStub(FormFactoryInterface::class);
        $forms->method('createNamed')->willReturn($filters);

        return new InboxController(
            $inbox,
            $types,
            new CurrentRecipient($tokens, new WebRecipientResolver()),
            new RoleAccessChecker(null, []),
            new NotificationTitles($translator, $types, new ResolverRecipientDirectory(), new NoContextProvider()),
            new RelativeTime($translator),
            $forms,
            new Environment(new ArrayLoader()),
            $this->createStub(UrlGeneratorInterface::class),
            $csrf,
            null,
            15,
            25,
            null,
            null,
            null,
            $settings,
        );
    }

    private function retention(Connection $connection, NotifyKitConfigProviderInterface $settings): Retention
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerNames')->willReturn([]);
        $registry->method('getConnectionNames')->willReturn(['default' => 'doctrine.dbal.default_connection']);
        $registry->method('getConnection')->willReturn($connection);
        $transactions = new NotifyKitTransactions($registry, new AfterCommitQueue());

        return new Retention(new DbalNotificationStore($transactions), $transactions, 90, 500, 500, 50, new SteppingClock('2026-11-15 10:00:00', 0), $settings);
    }

    private function insertReadRow(Connection $connection, int $n): void
    {
        $connection->executeStatement(sprintf("INSERT INTO nowo_notify_notification VALUES ('01933b1c-5d2e-7a3b-8c4d-%012d', 'user', 'a', 't', 'c', NULL, NULL, NULL, NULL, 'x%d', '/x', '[]', 1, '2026-01-01 00:00:00', '2026-01-01 00:00:00', '2026-01-01 00:00:00')", $n, $n));
    }

    private function rows(Connection $connection): int
    {
        return (int) $connection->fetchOne('SELECT COUNT(*) FROM nowo_notify_notification');
    }
}
