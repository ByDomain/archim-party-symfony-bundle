<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle;

use ArchIM\Messaging\Outbox\OutboxConfig;
use ArchIM\Party\Capability\Capability;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;
use ArchIM\Party\Infrastructure\PersonalData\PartyPersonalDataKeys;
use ArchIM\Party\Infrastructure\ReadModel\AddressesProjection;
use ArchIM\Party\Infrastructure\ReadModel\PartiesProjection;
use ArchIM\Party\Infrastructure\ReadModel\RelationshipsProjection;
use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ArchIM\Party\PublishedLanguage\CapabilityId;
use ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\PartySymfonyBundle\App\AccessKnows;
use ArchIM\PartySymfonyBundle\App\CapabilityAddedMeanwhile;
use ArchIM\PartySymfonyBundle\App\PartyKernel;
use ArchIM\PartySymfonyBundle\App\Ping;
use ArchIM\SecuritySymfonyBundle\Ecotone\SecurityContext;
use ArchIM\Testing\JsonSchemaContract;
use ArchIM\Testing\Kernel\ExceptionHandlers;
use Doctrine\DBAL\Connection;
use Ecotone\Messaging\Support\ConcurrencyException;
use Ecotone\Modelling\CommandBus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[Group('integration')]
/**
 * An application installing Party's bundle, on PostgreSQL: its migrations and Ecotone's tables are created by the
 * console, and a command sent through Party's gateway is stored, projected and published in one transaction.
 */
final class PartyBundleIntegrationTest extends TestCase
{
    private ExceptionHandlers $exceptionHandlers;

    private static string $administrator = '';

    protected function setUp(): void
    {
        $this->exceptionHandlers = ExceptionHandlers::snapshot();
    }

    protected function tearDown(): void
    {
        $this->exceptionHandlers->restore();
    }

    #[Test]
    public function a_person_registered_through_the_kernel_is_stored_projected_and_published(): void
    {
        $kernel = new PartyKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
        $container = $kernel->getContainer()->get('test.service_container');
        /** @var Connection $connection */
        $connection = $container->get('doctrine.dbal.default_connection');
        $outbox = (int) $connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]);

        $person = PartyId::random();
        $container->get(PersonGateway::class)->register(new RegisterPerson($person, new PersonalData('Anna', 'Bundle'), new \DateTimeImmutable('2026-12-09T10:00:00+00:00')));

        self::assertNotFalse($connection->fetchOne('SELECT 1 FROM ' . PartiesProjection::PARTIES . ' WHERE party_id = ?', [(string) $person]), 'projected');
        self::assertNotFalse($connection->fetchOne('SELECT 1 FROM ' . PartyPersonalDataKeys::TABLE . ' WHERE party_id = ?', [(string) $person]), 'sealed with a key in Party\'s own table');
        self::assertSame($outbox + 1, (int) $connection->fetchOne('SELECT count(*) FROM enqueue WHERE queue = ?', [OutboxConfig::CHANNEL]));
    }

    /**
     * What `RegistrationController` relies on when two first registrations of one id run at once: the event store
     * refuses the second with a `ConcurrencyException`, and the party registered first can be read right after.
     */
    #[Test]
    public function a_second_registration_of_one_id_is_refused_by_the_event_store(): void
    {
        $kernel = new PartyKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
        $container = $kernel->getContainer()->get('test.service_container');
        $persons = $container->get(PersonGateway::class);
        $person = PartyId::random();
        $persons->register(new RegisterPerson($person, new PersonalData('Anna', 'First'), new \DateTimeImmutable('2026-12-09T10:00:00+00:00')));

        try {
            $persons->register(new RegisterPerson($person, new PersonalData('Anna', 'Second'), new \DateTimeImmutable('2026-12-09T10:00:01+00:00')));
            self::fail('The second registration was not refused');
        } catch (ConcurrencyException) {
        }

        self::assertSame('First', $container->get(PartyQueriesGateway::class)->party($person)?->lastName);
    }

    /**
     * What every change of Party's API relies on: two requests changing one party's capabilities at once (other ids)
     * both load its capabilities, the event store refuses the one that stores second, and the API carries it out again,
     * on top of the other.
     */
    #[Test]
    public function a_change_refused_for_another_made_meanwhile_is_carried_out_again(): void
    {
        $kernel = new PartyKernel(services: [CapabilityDefiningPolicy::class => CapabilityAddedMeanwhile::class]);
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
        $party = PartyId::random();
        self::$administrator = AccessKnows::administrator($kernel);
        $kernel->getContainer()->get('test.service_container')->get(PersonGateway::class)
            ->register(new RegisterPerson($party, new PersonalData('Anna', 'Nowak'), new \DateTimeImmutable('2026-12-09T10:00:00+00:00')));
        [$first, $meanwhile] = [CapabilityId::random(), CapabilityId::random()];
        $other = new PartyKernel(); // another request, another process: its own connection and transaction
        $other->boot();
        CapabilityAddedMeanwhile::$meanwhile = static function () use ($other, $party, $meanwhile): void {
            self::assertSame(201, self::put($other, $party, $meanwhile, 'PL-SL')->getStatusCode());
        };

        $response = self::put($kernel, $party, $first, 'PL-MA');

        self::assertNull(CapabilityAddedMeanwhile::$meanwhile, 'the other addition did not happen meanwhile');
        self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
        $held = array_map(static fn(Capability $capability): string => (string) $capability->id, $kernel->getContainer()->get('test.service_container')->get(CapabilitiesGateway::class)->capabilitiesOf($party));
        self::assertEqualsCanonicalizing([(string) $first, (string) $meanwhile], $held);
    }

    private static function put(PartyKernel $kernel, PartyId $party, CapabilityId $capability, string $location): Response
    {
        $body = json_encode(['type' => 'SERVICE', 'scopes' => [['scopeType' => 'LOCATION', 'data' => ['locations' => [$location]]]]], \JSON_THROW_ON_ERROR);

        return $kernel->handle(Request::create(\sprintf('/party/v1/parties/%s/capabilities/%s', $party, $capability), 'PUT', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => self::$administrator], content: $body));
    }

    /** A step of every deploy: Party's catalogue in the kernel's outbox, forwarded to Access (ADR 0017). */
    #[Test]
    public function party_s_catalogue_goes_to_the_outbox_at_deploy(): void
    {
        $kernel = new PartyKernel();
        $kernel->boot();
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console($kernel, ['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
        /** @var Connection $connection */
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        $connection->executeStatement('DELETE FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);

        $this->console($kernel, ['command' => 'archim:security:publish-catalogues']);

        $stored = $connection->fetchFirstColumn('SELECT body FROM enqueue WHERE queue = ?', [SecurityContext::CATALOGUES]);
        self::assertCount(1, $stored);
        $catalogue = json_decode((string) $stored[0], true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($catalogue);
        JsonSchemaContract::assertMatches(__DIR__ . '/../../access-contract/schema/distributed/access.replace_permission_catalogue.json', $catalogue);
        self::assertSame('party', $catalogue['module']);
        self::assertSame(['party.view', 'party.register', 'party.change', 'party.personal_data'], array_column($catalogue['permissions'], 'permission'));
    }

    #[Test]
    public function the_migrations_create_party_s_tables_where_they_have_not_run(): void
    {
        $kernel = new PartyKernel();
        $kernel->boot();
        /** @var Connection $connection */
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $connection->executeStatement('DROP TABLE IF EXISTS ' . implode(', ', [PartyPersonalDataKeys::TABLE, PartiesProjection::PARTIES, PartiesProjection::NAMES, PartiesProjection::IDENTIFIERS, AddressesProjection::TABLE, RelationshipsProjection::TABLE]) . ' CASCADE');
        $connection->executeStatement("DELETE FROM doctrine_migration_versions WHERE version LIKE 'ArchIM%PartySymfonyBundle%'");

        // a later deployment: another process, so another kernel; Doctrine freezes a migration once it has run, and
        // never runs one twice in a process
        $this->console(new PartyKernel(), ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);

        foreach ([PartyPersonalDataKeys::TABLE, PartiesProjection::PARTIES, PartiesProjection::NAMES, PartiesProjection::IDENTIFIERS, AddressesProjection::TABLE, RelationshipsProjection::TABLE] as $table) {
            self::assertNotNull($connection->fetchOne('SELECT to_regclass(?)', [$table]), $table);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function tablesOfTheirOwnMigrations(): iterable
    {
        yield 'addresses' => [AddressesProjection::TABLE, 'Version20261210000000'];
        yield 'relationships' => [RelationshipsProjection::TABLE, 'Version20261211000000'];
    }

    /** A deployment that ran the first migration gets a table read by the HTTP API from a migration that follows. */
    #[Test]
    #[DataProvider('tablesOfTheirOwnMigrations')]
    public function a_table_comes_with_its_own_migration(string $table, string $version): void
    {
        $kernel = new PartyKernel();
        $kernel->boot();
        /** @var Connection $connection */
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        $this->console($kernel, ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $connection->executeStatement('DROP TABLE IF EXISTS ' . $table . ' CASCADE');
        $connection->executeStatement('DELETE FROM doctrine_migration_versions WHERE version LIKE ?', ['ArchIM%PartySymfonyBundle%' . $version]);

        $this->console(new PartyKernel(), ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);

        self::assertNotNull($connection->fetchOne('SELECT to_regclass(?)', [$table]));
    }

    #[Test]
    public function the_application_s_own_handlers_run_next_to_party_s(): void
    {
        // every command runs in a transaction on the kernel's connection, so even the application's own needs the database
        $kernel = new PartyKernel(['ecotone' => ['namespaces' => ['ArchIM\PartySymfonyBundle\App']]], [Ping::class => Ping::class]);
        $kernel->boot();
        $commandBus = $kernel->getContainer()->get('test.service_container')->get(CommandBus::class);

        self::assertInstanceOf(CommandBus::class, $commandBus);
        self::assertSame('pong Party', $commandBus->sendWithRouting(Ping::ROUTING_KEY, 'Party'));
    }

    /** @param array<string, mixed> $input */
    private function console(PartyKernel $kernel, array $input): void
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        self::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
