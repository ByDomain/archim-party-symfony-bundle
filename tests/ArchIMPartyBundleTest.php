<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle;

use ArchIM\Messaging\Republication\RepublishableHistories;
use ArchIM\Party\Address\AddressDefiningPolicy\AddressDefiningPolicy;
use ArchIM\Party\Address\AddressDefiningPolicy\AlwaysAllowAddressDefiningPolicy;
use ArchIM\Party\Address\AddressDefiningPolicy\NoDuplicateAddressesPolicy;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\AlwaysAllowCapabilityDefiningPolicy;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ArchIM\Party\Infrastructure\PublicEvent\PartyHistory;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\AlwaysAllowPartyRelationshipDefiningPolicy;
use ArchIM\Party\PartyRelationship\PartyRelationshipDefiningPolicy\PartyRelationshipDefiningPolicy;
use ArchIM\PartySymfonyBundle\App\PartyKernel;
use ArchIM\PartySymfonyBundle\App\Ping;
use ArchIM\PersonalData\DbalPersonalDataKeys;
use ArchIM\PersonalData\PersonalDataKeys;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use Ecotone\Modelling\CommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

/** Party's bundle in a kernel, without a database: what the container holds and what Ecotone was configured with. */
final class ArchIMPartyBundleTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
    }

    protected function tearDown(): void
    {
        $this->exceptionHandlers->restore();
    }

    /** @return iterable<string, array{string, class-string}> */
    public static function ports(): iterable
    {
        yield 'address policy' => [AddressDefiningPolicy::class, NoDuplicateAddressesPolicy::class];
        yield 'capability policy' => [CapabilityDefiningPolicy::class, AlwaysAllowCapabilityDefiningPolicy::class];
        yield 'relationship policy' => [PartyRelationshipDefiningPolicy::class, AlwaysAllowPartyRelationshipDefiningPolicy::class];
        yield 'personal data keys' => [PartyPersonalDataKeys::SERVICE, DbalPersonalDataKeys::class];
    }

    #[Test]
    #[DataProvider('ports')]
    public function a_port_has_party_s_default_unless_the_application_names_its_own(string $id, string $default): void
    {
        self::assertSame($default, self::container(new PartyKernel())->get($id)::class);
    }

    #[Test]
    public function the_application_names_its_own_implementation_of_a_port(): void
    {
        $kernel = new PartyKernel(
            ['archim_party' => ['ports' => [AddressDefiningPolicy::class => 'app.address_policy']]],
            ['app.address_policy' => AlwaysAllowAddressDefiningPolicy::class],
        );

        self::assertInstanceOf(AlwaysAllowAddressDefiningPolicy::class, self::container($kernel)->get(AddressDefiningPolicy::class));
    }

    #[Test]
    public function a_port_party_does_not_have_is_refused(): void
    {
        $this->expectExceptionMessage(\sprintf(
            'archim_party.ports: Party has no port %s; its ports are %s, %s, %s, %s',
            PersonalDataKeys::class,
            AddressDefiningPolicy::class,
            CapabilityDefiningPolicy::class,
            PartyRelationshipDefiningPolicy::class,
            PartyPersonalDataKeys::SERVICE,
        ));

        new PartyKernel(['archim_party' => ['ports' => [PersonalDataKeys::class => 'app.keys']]])->boot();
    }

    #[Test]
    public function party_s_keys_of_personal_data_are_its_own_service_not_the_kernel_s(): void
    {
        $container = self::container(new PartyKernel());

        self::assertTrue($container->has(PartyPersonalDataKeys::SERVICE));
        self::assertFalse($container->has(PersonalDataKeys::class), 'another module in the kernel keeps its own keys');
    }

    #[Test]
    public function the_kernel_re_publishes_party_s_history(): void
    {
        $histories = self::container(new PartyKernel())->get(RepublishableHistories::class);

        self::assertInstanceOf(RepublishableHistories::class, $histories);
        self::assertSame(PartyHistory::republishable()->publicNames, $histories->publicNames());
    }

    #[Test]
    public function ecotone_runs_party_s_channels_and_consumes_at_the_kernel_s_service_name(): void
    {
        $kernel = new PartyKernel(['archim_runtime' => ['service_name' => 'master_data']]);
        $kernel->boot();
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        self::assertSame(0, $application->run(new ArrayInput(['command' => 'ecotone:list']), $output));
        $consumers = $output->fetch();
        self::assertStringContainsString('party.replies', $consumers);
        self::assertStringContainsString('master_data', $consumers);
    }

    #[Test]
    public function the_application_s_own_handlers_run_next_to_party_s(): void
    {
        $commandBus = self::container(new PartyKernel(['ecotone' => ['namespaces' => ['ArchIM\PartySymfonyBundle\App']]], [Ping::class => Ping::class]))->get(CommandBus::class);

        self::assertInstanceOf(CommandBus::class, $commandBus);
        self::assertSame('pong Party', $commandBus->sendWithRouting(Ping::ROUTING_KEY, 'Party'));
    }

    private static function container(PartyKernel $kernel): ContainerInterface
    {
        $kernel->boot();
        $container = $kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }
}
