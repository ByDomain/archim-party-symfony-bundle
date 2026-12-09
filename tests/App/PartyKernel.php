<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\App;

use ArchIM\PartySymfonyBundle\ArchIMPartyBundle;
use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\Testing\Kernel\InstalledPackagesRoot;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle;
use Ecotone\SymfonyBundle\EcotoneSymfonyBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application installing Party's bundle: the kernel of the bundle's tests, on the database of the integration tests
 * (`DATABASE_DSN`). `$config` adds or overrides extension configuration, by extension name; `$services` are the
 * application's own services (id => class), and its own Ecotone handlers live in `ArchIM\PartySymfonyBundle\App`.
 */
final class PartyKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, array<string, mixed>> $config
     * @param array<string, class-string>         $services
     */
    public function __construct(private readonly array $config = [], private readonly array $services = [])
    {
        parent::__construct('test', false);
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
        yield new ArchIMRuntimeBundle();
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
        ], $this->config);
        foreach ($config as $extension => $values) {
            $container->extension($extension, $values);
        }
        $services = $container->services();
        foreach ($this->services as $id => $class) {
            $services->set($id, $class)->autowire();
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void {}

    /**
     * One directory per run and configuration: kernels configured differently do not share a container, and a run
     * never boots a container compiled from the code of an earlier one. The run's directory is removed when it ends.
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

        return $run . '/' . hash('xxh128', serialize([$this->config, $this->services]));
    }
}
