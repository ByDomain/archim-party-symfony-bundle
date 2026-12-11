<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle;

use ArchIM\Messaging\Republication\RepublishableHistory;
use ArchIM\Party\Infrastructure\PartyAssembly;
use ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ArchIM\PartySymfonyBundle\Http\AddressesController;
use ArchIM\PartySymfonyBundle\Http\CapabilitiesController;
use ArchIM\PartySymfonyBundle\Http\OrganizationNamesController;
use ArchIM\PartySymfonyBundle\Http\PartiesController;
use ArchIM\PartySymfonyBundle\Http\PartyRoutes;
use ArchIM\PartySymfonyBundle\Http\PersonalDataController;
use ArchIM\PartySymfonyBundle\Http\RegisteredIdentifiersController;
use ArchIM\PartySymfonyBundle\Http\RegisteredParties;
use ArchIM\PartySymfonyBundle\Http\RegistrationController;
use ArchIM\PartySymfonyBundle\Http\RelationshipsController;
use ArchIM\PartySymfonyBundle\Http\RolesController;
use ArchIM\PartySymfonyBundle\Security\PartyAccess;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\RuntimeSymfonyBundle\ArchIMRuntimeBundle;
use ArchIM\SecuritySymfonyBundle\ArchIMSecurityBundle;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;
use Assert\Assertion;
use Enqueue\Dbal\DbalConnectionFactory;
use Interop\Queue\ConnectionFactory;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Party in a Symfony kernel (ADR 0024), from its assembly (`PartyAssembly`): its classes as services, each port with
 * Party's default or the service the application names, its channels (`Ecotone\PartyContext`), its migrations, its
 * history to re-publish and its HTTP API, whose routes the application imports from
 * `@ArchIMPartyBundle/config/routes.php`. The kernel's connection, service name, Distributed Bus and the errors of the
 * API as `application/problem+json` come from `ArchIMRuntimeBundle`. Its API is authorised with `ArchIMSecurityBundle`
 * (ADR 0017): Party's permissions (`Security\PartyPermissions`, its catalogue, sent to Access at deploy) checked with
 * `#[IsGranted]`, everywhere or on one party; the application puts the `api` firewall over `/party/v1`.
 *
 * ```yaml
 * archim_party:
 *     ports:                         # service id of a port => the application's service implementing it
 *         ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy: App\Party\OneAddressPerType
 * ```
 */
final class ArchIMPartyBundle extends AbstractBundle
{
    protected string $extensionAlias = 'archim_party';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->arrayNode('ports')
                    ->normalizeKeys(false)
                    ->useAttributeAsKey('port')
                    ->scalarPrototype()->cannotBeEmpty()->end()
                ->end()
            ->end();
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        if (!$builder->hasExtension('archim_security')) {
            throw new \LogicException(\sprintf('%s authorises Party\'s API with the kernel\'s security: enable %s in the kernel', self::class, ArchIMSecurityBundle::class));
        }
        $builder->prependExtensionConfig('ecotone', ['namespaces' => [...new PartyAssembly()->namespaces(), 'ArchIM\PartySymfonyBundle\Ecotone']]);
        $builder->prependExtensionConfig('archim_runtime', ['api_prefixes' => [PartyRoutes::PREFIX]]);
        if ($builder->hasExtension('doctrine_migrations')) {
            $builder->prependExtensionConfig('doctrine_migrations', ['migrations_paths' => ['ArchIM\PartySymfonyBundle\Migrations' => __DIR__ . '/Migrations']]);
        }
    }

    /** @param array{ports: array<string, string>} $config */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $assembly = new PartyAssembly();
        $ports = $assembly->ports();
        $unknown = array_diff(array_keys($config['ports']), array_keys($ports));
        Assertion::true($unknown === [], \sprintf('archim_party.ports: Party has no port %s; its ports are %s', implode(', ', $unknown), implode(', ', array_keys($ports))));

        $services = $container->services();
        $services->defaults()
            ->autowire()
            ->bind(ConnectionFactory::class, new Reference(DbalConnectionFactory::class))
            ->bind(PersonalDataKeys::class, new Reference(PartyPersonalDataKeys::SERVICE));
        $services->load('ArchIM\Party\\', \dirname(new \ReflectionClass(PartyAssembly::class)->getFileName() ?: '', 2) . '/');

        $services->set(PartyAssembly::class);
        foreach ($ports as $id => $interface) {
            if (isset($config['ports'][$id])) {
                $services->alias($id, $config['ports'][$id]);
                continue;
            }
            $services->set($id, $interface)
                ->factory([new Reference(PartyAssembly::class), 'port'])
                ->args([$id, new Reference(DbalConnectionFactory::class)]);
        }
        $services->set('party.republishable_history', RepublishableHistory::class)
            ->factory([new Reference(PartyAssembly::class), 'republishableHistory'])
            ->tag(ArchIMRuntimeBundle::HISTORY_TAG);

        $services->set(RegisteredParties::class);
        $services->set(PartyPermissions::class)->tag(PermissionCatalogue::TAG);
        $services->set(PartyAccess::class);
        foreach ([RegistrationController::class, PartiesController::class, RolesController::class, RegisteredIdentifiersController::class, PersonalDataController::class, OrganizationNamesController::class, AddressesController::class, RelationshipsController::class, CapabilitiesController::class] as $controller) {
            $services->set($controller)->tag('controller.service_arguments');
        }
    }
}
