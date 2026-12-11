<?php

declare(strict_types=1);

namespace Stejac\GuardedChatBundle\Tests\Support;

use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Stejac\GuardedChatBundle\GuardedChatBundle;
use Symfony\AI\Platform\Bridge\Generic\Factory;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * A minimal host app: FrameworkBundle, DoctrineBundle on in-memory SQLite, and the bundle wired to
 * {@see FakeGateway} through the generic Symfony AI platform. `$bundleConfig` is merged over the defaults.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed>                  $bundleConfig
     * @param \Closure(ContainerBuilder): void|null $containerHook extra service definitions for a test
     */
    public function __construct(
        private readonly array $bundleConfig = [],
        private readonly ?\Closure $containerHook = null,
        private readonly string $variant = 'default',
        private readonly ?string $databaseUrl = null,
    ) {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new TwigBundle();
        yield new GuardedChatBundle();
    }

    /**
     * Not the bundle root: a debug kernel writes `config/reference.php` into its project directory, and
     * that generated file has no place in the bundle's own `config/`.
     */
    public function getProjectDir(): string
    {
        return sys_get_temp_dir().'/guarded-chat-bundle-tests/project';
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/guarded-chat-bundle-tests/'.$this->variant.'-'.md5(serialize($this->bundleConfig).__DIR__.$this->databaseUrl).'/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir().'/guarded-chat-bundle-tests/log';
    }

    protected function build(ContainerBuilder $container): void
    {
        // Symfony 8.2 defines cache.rate_limiter in RateLimiterBundle as a child of cache.app, which
        // replaces the array pool configured below, so the counters would outlive a test and the
        // next one would start rate limited. Pin it to an array pool before CachePoolPass (32) runs.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if ($container->hasDefinition('cache.rate_limiter')) {
                    $container->setDefinition('cache.rate_limiter', (new ChildDefinition('cache.adapter.array'))->addTag('cache.pool'));
                }
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 64);

        // ORM 3.8 deprecates schema generation without the schema editor API. Set it on the ORM
        // configuration itself: DoctrineBundle offers the switch only from 3.4, which needs PHP 8.4.
        if (!self::installedBelow('doctrine/orm', '3.8')) {
            $container->addCompilerPass(new class implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    $container->getDefinition('doctrine.orm.default_configuration')->addMethodCall('setUseSchemaEditorApi', [true]);
                }
            });
        }

        // Tests read the bundle's services directly, so make every one of them public.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                // The in-memory limiter storage must survive the service reset between two requests,
                // otherwise a limit could never be exhausted inside one test.
                if ($container->hasDefinition('cache.rate_limiter')) {
                    $container->getDefinition('cache.rate_limiter')->clearTag('kernel.reset');
                }
                foreach (['twig', 'asset_mapper'] as $id) {
                    if ($container->hasDefinition($id) || $container->hasAlias($id)) {
                        $container->findDefinition($id)->setPublic(true);
                    }
                }
                foreach ($container->getDefinitions() as $id => $definition) {
                    if (str_starts_with((string) $definition->getClass(), 'Stejac\\GuardedChatBundle\\') || str_starts_with($id, 'guarded_chat.') || str_starts_with($id, 'limiter.guarded_chat')) {
                        $definition->setPublic(true);
                    }
                }
                foreach ($container->getAliases() as $id => $alias) {
                    if (str_starts_with($id, 'Stejac\\GuardedChatBundle\\') || str_starts_with($id, 'guarded_chat.')) {
                        $alias->setPublic(true);
                    }
                }
            }
        });
    }

    private function configureContainer(ContainerConfigurator $container, LoaderInterface $loader, ContainerBuilder $builder): void
    {
        $container->extension('framework', [
            'secret' => 'test-secret',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => true],
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'default_locale' => 'en',
            'translator' => ['enabled' => true],
            'messenger' => ['enabled' => true],
            'cache' => ['pools' => ['cache.rate_limiter' => ['adapter' => 'cache.adapter.array']]],
            // Symfony 7.4 deprecates leaving the constructor extractor unset; the bundle needs no property info.
            'property_info' => ['enabled' => false],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('doctrine', [
            // DBAL 4 reads JSONB columns back as JSON with the deprecated jsonb option; DBAL 5 maps them to JSONB.
            'dbal' => (null === $this->databaseUrl ? ['driver' => 'pdo_sqlite', 'memory' => true] : ['url' => $this->databaseUrl])
                + ['mapping_types' => ['jsonb' => 'jsonb']],
            'orm' => self::ormConfig(),
        ]);
        $container->extension('guarded_chat', array_replace([
            'platform' => 'test.platform',
            'model' => 'ok',
            'prompt' => ['default' => 'You are the assistant of an example shop.'],
            'actions' => ['contact' => ['marker' => '[[contact]]', 'instruction' => 'Output [[contact]] as the final token when the visitor should get in touch.']],
        ], $this->bundleConfig));

        $services = $container->services();
        $services->set('logger', \Psr\Log\NullLogger::class);
        $services->set('test.gateway_client', \Symfony\Component\HttpClient\MockHttpClient::class)->factory([FakeGateway::class, 'client']);
        $services->set('test.platform', \Symfony\AI\Platform\PlatformInterface::class)
            ->factory([Factory::class, 'createPlatform'])
            ->args(['http://gateway.test', 'test-key', service('test.gateway_client')])
            ->arg('$supportsEmbeddings', false)
            ->arg('$completionsPath', '/chat/completions');

        if (null !== $this->containerHook) {
            ($this->containerHook)($builder);
        }
    }

    /**
     * Opts into the default DoctrineBundle 2 deprecates leaving unset; DoctrineBundle 3 only
     * accepts it disabled and deprecates the switch.
     *
     * @return array<string, mixed>
     */
    private static function ormConfig(): array
    {
        return self::installedBelow('doctrine/doctrine-bundle', '3.0') ? ['controller_resolver' => ['auto_mapping' => false]] : [];
    }

    private static function installedBelow(string $package, string $version): bool
    {
        return version_compare((string) InstalledVersions::getVersion($package), $version, '<');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@GuardedChatBundle/config/routes.php')->prefix('/chat');
    }
}
