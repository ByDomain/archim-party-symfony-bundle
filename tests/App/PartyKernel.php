<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\App;

use ArchIM\PartySymfonyBundle\ArchIMPartyBundle;
use ArchIM\PartySymfonyBundle\Http\PartyRoutes;
use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle;
use ArchIM\SecuritySymfonyBundle\Http\ApiFirewall;
use ArchIM\SecuritySymfonyBundle\User\Users;
use ArchIM\Testing\Kernel\InstalledPackagesRoot;
use ArchIM\Testing\Token\TestIssuer;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Ecotone\SymfonyBundle\EcotoneSymfonyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application installing Party's bundle: the kernel of the bundle's tests, on the database of the integration tests
 * (`DATABASE_DSN`). `$config` adds or overrides extension configuration, by extension name; `$services` are the
 * application's own services (id => class, autowired and autoconfigured), and its own Ecotone handlers live in
 * `ArchIM\PartySymfonyBundle\App`. Its routes are the runtime's and Party's, imported as an application does.
 */
class PartyKernel extends Kernel
{
    use MicroKernelTrait;

    /** Every kernel compiles its own container, so that the coverage of a bundle's wiring is each test's own. */
    /** The audience of Party's access tokens. */
    public const string AUDIENCE = 'archim-party';

    private readonly string $instance;

    /**
     * @param array<string, array<string, mixed>> $config
     * @param array<string, class-string>         $services
     */
    public function __construct(private readonly array $config = [], private readonly array $services = [])
    {
        parent::__construct('test', false);
        $this->instance = bin2hex(random_bytes(8));
    }

    public static function databaseDsn(): string
    {
        $dsn = getenv('DATABASE_DSN');

        return \is_string($dsn) && $dsn !== '' ? $dsn : 'pgsql://archim:archim@localhost:55432/archim_test';
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        yield new DoctrineMigrationsBundle();
        yield new EcotoneSymfonyBundle();
        yield new SecurityBundle();
        yield new ArchIMRuntimeBundle();
        yield new ArchIMSecurityBundle();
        yield new ArchIMPartyBundle();
    }

    public function getProjectDir(): string
    {
        return InstalledPackagesRoot::in(\dirname(__DIR__, 4) . '/vendor', $this->root(), [__NAMESPACE__ . '\\' => [__DIR__]]);
    }

    public function getCacheDir(): string
    {
        return $this->root() . '/cache';
    }

    public function getLogDir(): string
    {
        return $this->root() . '/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $config = array_replace_recursive([
            'framework' => ['test' => true, 'secret' => 'test', 'http_method_override' => false],
            'doctrine' => ['dbal' => ['url' => self::databaseDsn(), 'server_version' => '18']],
            'doctrine_migrations' => [],
            'ecotone' => ['loadSrcNamespaces' => false, 'failFast' => false],
            'archim_runtime' => ['service_name' => 'party', 'amqp_dsn' => 'amqp://archim:archim@localhost:55672'],
            'archim_party' => [],
            'security' => [
                'providers' => ['archim' => ['id' => Users::class]],
                'firewalls' => ['api' => [
                    'pattern' => '^' . PartyRoutes::PREFIX . '/',
                    'stateless' => true,
                    'provider' => 'archim',
                    'entry_point' => ApiFirewall::class,
                    'access_denied_handler' => ApiFirewall::class,
                    'access_token' => [
                        'token_handler' => ['oidc' => [
                            'audience' => self::AUDIENCE,
                            'issuers' => [TestIssuer::DEFAULT_ISSUER],
                            'algorithms' => ['RS256'],
                            'keyset' => json_encode(new TestIssuer(new NativeClock())->keySet(), \JSON_THROW_ON_ERROR),
                        ]],
                        'failure_handler' => ApiFirewall::class,
                    ],
                ]],
                'access_decision_manager' => ['strategy' => 'unanimous'],
                'access_control' => [['path' => '^' . PartyRoutes::PREFIX . '/', 'roles' => 'IS_AUTHENTICATED']],
            ],
        ], $this->config);
        foreach ($config as $extension => $values) {
            $container->extension($extension, $values);
        }
        $services = $container->services();
        // The clock the token's claims are checked against. FrameworkBundle 7.4 drops its own when symfony/clock is
        // installed for development only, as here, where security-bundle (which requires it) is a dev dependency;
        // an application requiring security-bundle has it.
        $services->set('clock', NativeClock::class);
        foreach ($this->services as $id => $class) {
            $services->set($id, $class)->autowire()->autoconfigure();
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@ArchIMRuntimeBundle/config/routes.php');
        $routes->import('@ArchIMPartyBundle/config/routes.php');
    }

    /**
     * One directory per run and kernel: no kernel boots a container compiled for another configuration or from the code
     * of an earlier run, and the coverage of the bundles' wiring is attributed to every test that boots a kernel, as
     * mutation testing needs. The run's directory is removed when it ends.
     */
    private function root(): string
    {
        static $run = null;
        if ($run === null) {
            $run = sys_get_temp_dir() . '/archim-party-symfony-bundle/' . getmypid() . '-' . bin2hex(random_bytes(4));
            register_shutdown_function(static function () use ($run): void {
                $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($run, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
                foreach (is_dir($run) ? $files : [] as $file) {
                    $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                }
                is_dir($run) && rmdir($run);
            });
        }

        return $run . '/' . $this->instance;
    }
}
