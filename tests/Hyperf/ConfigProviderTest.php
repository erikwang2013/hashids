<?php

declare(strict_types=1);

namespace Erikwang2013\Hashids\Tests\Hyperf;

use Erikwang2013\Hashids\HashidsFactory;
use Erikwang2013\Hashids\HashidsManager;
use Erikwang2013\Hashids\Hyperf\ConfigProvider;
use Erikwang2013\Hashids\Hyperf\HashidsClientFactory;
use Erikwang2013\Hashids\Hyperf\HashidsManagerFactory;
use Hashids\Hashids as HashidsClient;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

if (!defined('BASE_PATH')) {
    define('BASE_PATH', sys_get_temp_dir() . '/hashids-hyperf-base');
}

final class ConfigProviderTest extends TestCase
{
    public function test_invoke_returns_dependencies_mapping(): void
    {
        $config = (new ConfigProvider())();

        self::assertIsArray($config);
        self::assertArrayHasKey('dependencies', $config);
        $dependencies = $config['dependencies'];

        self::assertSame([
            HashidsFactory::class,
            HashidsManager::class,
            HashidsClient::class,
            'hashids',
            'hashids.factory',
            'hashids.connection',
        ], array_keys($dependencies));

        self::assertSame(HashidsFactory::class, $dependencies[HashidsFactory::class]);
        self::assertSame(HashidsManagerFactory::class, $dependencies[HashidsManager::class]);
        self::assertSame(HashidsClientFactory::class, $dependencies[HashidsClient::class]);

        $factory = new HashidsFactory();
        $manager = new HashidsManager([], $factory);
        $client = new HashidsClient('salt');
        $container = new class ([
            HashidsManager::class => $manager,
            HashidsFactory::class => $factory,
            HashidsClient::class => $client,
        ]) implements ContainerInterface {
            /** @param array<string, mixed> $instances */
            public function __construct(private array $instances)
            {
            }

            public function get(string $id)
            {
                return $this->instances[$id];
            }

            public function has(string $id): bool
            {
                return isset($this->instances[$id]);
            }
        };

        self::assertSame($manager, $dependencies['hashids']($container));
        self::assertSame($factory, $dependencies['hashids.factory']($container));
        self::assertSame($client, $dependencies['hashids.connection']($container));
    }

    public function test_invoke_returns_publish_entry_for_config_file(): void
    {
        $config = (new ConfigProvider())();

        self::assertArrayHasKey('publish', $config);
        self::assertCount(1, $config['publish']);

        $publish = $config['publish'][0];
        self::assertSame('hashids', $publish['id']);
        self::assertIsString($publish['description']);
        self::assertFileExists($publish['source']);
        self::assertStringEndsWith('config/autoload/hashids.php', $publish['source']);
        self::assertSame(BASE_PATH . '/config/autoload/hashids.php', $publish['destination']);
    }
}
