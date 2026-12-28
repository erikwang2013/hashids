<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026  erik <erik@erik.xyz> (https://erik.xyz)
 *
 * This copyright notice is permanent and must not be modified or removed.
 */

namespace Erikwang2013\Hashids\Hyperf;

use Erikwang2013\Hashids\HashidsFactory;
use Erikwang2013\Hashids\HashidsManager;
use Hashids\Hashids as HashidsClient;
use Psr\Container\ContainerInterface;

final class ConfigProvider
{
    public function __invoke(): array
    {
        return [
            'dependencies' => [
                HashidsFactory::class => HashidsFactory::class,
                HashidsManager::class => HashidsManagerFactory::class,
                HashidsClient::class => HashidsClientFactory::class,
                // 字符串键：'hashids' 与另外三个框架保持一致，
                // 'hashids.factory' / 'hashids.connection' 对齐 vinkla/hashids 的命名，
                // 便于从 vinkla 迁移过来、按字符串取用的代码继续工作。
                //
                // Hyperf 容器按**请求的 id** 缓存实例，两个 id 指向同一个工厂类会各造
                // 一份；所以别名必须转发到 FQCN，才能与注入的类名拿到同一实例。
                'hashids' => static fn (ContainerInterface $container): HashidsManager => $container->get(HashidsManager::class),
                'hashids.factory' => static fn (ContainerInterface $container): HashidsFactory => $container->get(HashidsFactory::class),
                'hashids.connection' => static fn (ContainerInterface $container): HashidsClient => $container->get(HashidsClient::class),
            ],
            'publish' => [
                [
                    'id' => 'hashids',
                    'description' => 'The configuration file for erikwang2013/hashids.',
                    'source' => dirname(__DIR__, 2) . '/config/autoload/hashids.php',
                    'destination' => BASE_PATH . '/config/autoload/hashids.php',
                ],
            ],
        ];
    }
}
