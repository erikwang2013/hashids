<?php

declare(strict_types=1);

/**
 * Copyright (c) 2026  erik <erik@erik.xyz> (https://erik.xyz)
 *
 * This copyright notice is permanent and must not be modified or removed.
 */

namespace Erikwang2013\Hashids\Tests\Contract\Laravel;

use Erikwang2013\Hashids\HashidsFactory;
use Erikwang2013\Hashids\HashidsManager;
use Erikwang2013\Hashids\Laravel\Facades\Hashids as HashidsFacade;
use Erikwang2013\Hashids\Laravel\HashidsServiceProvider;
use Hashids\Hashids as HashidsClient;
use Orchestra\Testbench\TestCase;

/**
 * Laravel 集成契约测试 —— 用**真 Laravel**（orchestra/testbench）跑，不用 Mockery 假容器。
 *
 * 存在理由：tests/Laravel/HashidsServiceProviderTest.php 全是假容器 + 手写替身，
 * 而框架生命周期级别的行为（provider 注册/boot 的时机、配置合并的时间点、
 * vendor:publish 的标签注册时机）在替身里根本不存在 —— 替身是按假设写的，
 * 假设错了它只会一路绿下去。这个文件把真实生命周期钉进回归网。
 *
 * 跑法：vendor/bin/phpunit --configuration phpunit.contract-laravel.xml
 * （与 Webman 不能同 vendor：两边都定义全局 base_path()，详见 Laravel/bootstrap.php）
 */
final class LaravelContractTest extends TestCase
{
    /**
     * vendor:publish 的目的地。
     *
     * testbench 的应用根是 vendor/orchestra/testbench-core/laravel（骨架目录），
     * `config_path()` 默认指向它的 config/ —— 往那儿发布会写脏 vendor 且留痕。
     * 所以每个测试实例开一个临时目录，在 getEnvironmentSetUp 里 useConfigPath()
     * 把它顶掉：publish 落到临时目录，跑完删掉，仓库与 vendor 都干净。
     */
    private string $configPath = '';

    /**
     * provider 注册完、**尚未 boot** 那一刻的容器抓拍（见 getEnvironmentSetUp）。
     *
     * @var array<string, mixed>
     */
    private array $beforeBoot = [];

    protected function setUp(): void
    {
        $this->configPath = sys_get_temp_dir() . '/hashids-laravel-contract-' . getmypid() . '-' . bin2hex(random_bytes(4));
        mkdir($this->configPath, 0755, true);

        parent::setUp();
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach (glob($this->configPath . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->configPath);
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [HashidsServiceProvider::class];
    }

    /**
     * 这个钩子被调用的时机很关键：testbench 在
     * CreatesApplication::resolveApplicationBootstrappers() 里按
     *   RegisterProviders（非 deferred 的 provider 在此执行 register()）
     *   → defineEnvironment / getEnvironmentSetUp（← 这里）
     *   → BootProviders（boot，publishes 在此注册）
     * 的顺序走。所以这里正对应真应用里「provider 已注册、配置已合并、
     * 尚未 boot」的那一刻，抓拍下来才有意义。
     */
    protected function getEnvironmentSetUp($app): void
    {
        $app->useConfigPath($this->configPath);

        $this->beforeBoot = [
            'deferred' => $app->isDeferredService('hashids'),
            'registered' => $app->isAlias('hashids') || array_key_exists(HashidsManager::class, $app->getBindings()),
            'loaded' => $app->providerIsLoaded(HashidsServiceProvider::class),
            'config' => $app['config']->get('hashids'),
        ];
    }

    /**
     * 六个容器标识必须都能解析，且类名与别名拿到的是**同一份** —— 与
     * vinkla/hashids 的 'hashids' / 'hashids.factory' / 'hashids.connection'
     * 对齐，缺一个就是从 vinkla 迁移过来的代码断链；若别名指向另一份实例，
     * 配置就会「改一半生效一半」。
     */
    public function test_all_six_container_identifiers_resolve_to_the_same_instances(): void
    {
        $manager = $this->app->make(HashidsManager::class);
        $factory = $this->app->make(HashidsFactory::class);
        $client = $this->app->make(HashidsClient::class);

        $this->assertSame($manager, $this->app->make('hashids'), "别名 'hashids' 与类名不是同一份");
        $this->assertSame($factory, $this->app->make('hashids.factory'), "别名 'hashids.factory' 与类名不是同一份");
        $this->assertSame($client, $this->app->make('hashids.connection'), "别名 'hashids.connection' 与类名不是同一份");

        // 三者还得互相串起来：拿到的 factory 必须是 manager 用的那个，
        // 取到的连接必须是 manager 的连接（否则各持一份配置）。
        $this->assertSame($factory, $manager->getFactory());
        $this->assertSame($client, $manager->connection());

        $hash = $manager->encode(123, 456);
        $this->assertSame([123, 456], $manager->decode($hash));
        $this->assertSame([123, 456], $this->app->make('hashids')->decode($hash));
        $this->assertSame($hash, $this->app->make('hashids.connection')->encode(123, 456));
    }

    public function test_facade_encodes_decodes_and_switches_connection(): void
    {
        $hash = HashidsFacade::encode(12345);

        $this->assertSame($this->app->make('hashids')->encode(12345), $hash);
        $this->assertSame([12345], HashidsFacade::decode($hash));

        $alternative = HashidsFacade::connection('alternative');

        $this->assertInstanceOf(HashidsClient::class, $alternative);
        $this->assertSame($this->app->make('hashids')->connection('alternative'), $alternative);

        // 两个连接的 salt 不同，同一输入的编码必须不同 —— 顺带证明 salt 是按连接
        // 从配置里取的，不是写死的。
        $this->assertNotSame($hash, $alternative->encode(12345));
        $this->assertSame([12345], $alternative->decode($alternative->encode(12345)));
    }

    /**
     * 换掉配置里的 salt，编码结果必须跟着变 —— 否则「配置驱动」只是句口号。
     * 直接改 config 仓库再重新解析 manager，走的是真实解析路径。
     */
    public function test_connection_salt_comes_from_the_config_repository(): void
    {
        $this->assertSame('', config('hashids.connections.main.salt'), '包默认 salt 应为空串');

        $before = $this->app->make('hashids')->encode(12345);

        $this->app['config']->set('hashids.connections.main.salt', 'CONTRACT-CHANGED-SALT');
        $this->app->forgetInstance(HashidsManager::class);

        $after = $this->app->make('hashids')->encode(12345);

        $this->assertNotSame($before, $after, '改了配置里的 salt 却没改变编码结果 —— salt 没走配置');
    }

    /**
     * 非 deferred 的 provider 在 RegisterProviders 阶段就执行 register()，因此包内
     * 默认配置在 boot 之前就已合并进 config 仓库 —— 无需先解析任何 hashids 服务，
     * 直接 config('hashids') 就能拿到默认值（HTTP 请求路径同样成立）。
     */
    public function test_provider_is_eager_and_config_is_merged_before_any_service_resolution(): void
    {
        $provider = new HashidsServiceProvider($this->app);

        $this->assertNotInstanceOf(
            \Illuminate\Contracts\Support\DeferrableProvider::class,
            $provider,
            'provider 不应再是 deferred —— 那会让配置合并拖到首次解析服务时'
        );

        // 抓拍点：provider 已加载并注册，配置已合并，且不在 deferred 清单里。
        $this->assertFalse($this->beforeBoot['deferred'], 'provider 不该进 deferred 清单');
        $this->assertTrue($this->beforeBoot['registered'], 'register() 应在 boot 之前跑完');
        $this->assertTrue($this->beforeBoot['loaded'], 'provider 应在 boot 之前已加载');
        $this->assertIsArray($this->beforeBoot['config'], '包内默认配置应在 boot 之前已合并');
        $this->assertSame('main', $this->beforeBoot['config']['default']);
        $this->assertArrayHasKey('connections', $this->beforeBoot['config']);
    }

    /**
     * vendor:publish 的标签必须可用，且产物落到真实文件。
     *
     * 断言落到真实产物：文件写到 config_path()、内容与包内模板逐字节一致。
     */
    public function test_vendor_publish_tag_writes_the_package_config_file(): void
    {
        $target = $this->configPath . '/hashids.php';
        $template = dirname(__DIR__, 3) . '/config/hashids.php';

        $this->assertFileDoesNotExist($target);

        $this->artisan('vendor:publish', ['--tag' => 'hashids-config'])->assertExitCode(0);

        $this->assertFileExists($target, 'vendor:publish --tag=hashids-config 没产出配置文件');
        $this->assertStringContainsString("'connections'", (string) file_get_contents($target));
        $this->assertFileEquals($template, $target, '发布的配置应与包内模板逐字节一致');
    }

    /**
     * 不发布也要能用：mergeConfigFrom 会把包内默认配置合进 config 仓库。
     */
    public function test_config_is_merged_from_the_package_without_publishing(): void
    {
        $this->assertFileDoesNotExist($this->configPath . '/hashids.php');

        $config = config('hashids');

        $this->assertIsArray($config);
        $this->assertSame('main', $config['default']);
        $this->assertSame('', $config['connections']['main']['salt']);
        $this->assertSame('your-salt-string', $config['connections']['alternative']['salt']);

        // 合进仓库的配置还必须真的驱动 manager（不是只在仓库里躺着）。
        $this->assertSame(
            $this->app->make('hashids')->encode(7),
            $this->app->make('hashids')->connection('main')->encode(7)
        );
    }
}
