<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Behat;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Party\Addresses;
use ArchIM\Party\Capabilities;
use ArchIM\Party\Party;
use ArchIM\Party\PartyRelationship;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\PartySymfonyBundle\App\AccessKnows;
use ArchIM\PartySymfonyBundle\App\PartyKernel;
use ArchIM\Testing\Behat\Assert;
use ArchIM\Testing\Token\TestIssuer;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use League\OpenAPIValidation\PSR7\Exception\ValidationFailed;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\PathFinder;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Factory\Psr17Factory;
use Symfony\Bridge\PsrHttpMessage\Factory\PsrHttpFactory;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Party's HTTP API through the kernel, without a server. Every response is checked against Party's OpenAPI
 * definition, and so is every request Party accepted (a `2xx`): a request the definition does not describe may be
 * refused, never carried out. A party registered by a scenario is named in it by its name in braces, `{Ewa Nowak}`,
 * which stands for its id in paths, bodies and expected answers.
 *
 * Every request carries an access token of the test issuer: by default the administrator's, an account Access told
 * Party of holding every permission of Party everywhere (`AccessKnows`); a scenario names another caller, or none.
 */
final class PartyApiContext implements Context
{
    private static bool $databaseExists = false;

    private ?Response $response = null;

    /** The `Authorization` header of the requests; none sends none. */
    private ?string $authorization = null;

    /** @var array<string, int> subject => the roles made for it so far */
    private array $roles = [];

    /** @var array<string, string> name => party id */
    private array $parties = [];

    public function __construct(
        private readonly KernelInterface $kernel,
        private readonly Connection $connection,
    ) {}

    /** Every scenario starts on an empty database with Party's tables and the kernel's Ecotone tables. */
    #[BeforeScenario]
    public function emptyDatabase(): void
    {
        $this->createDatabase();
        $this->connection->executeStatement('DROP SCHEMA public CASCADE');
        $this->connection->executeStatement('CREATE SCHEMA public');
        $this->console(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true]);
        $this->console(['command' => 'ecotone:migration:database:setup', '--initialize' => true]);
        $this->authorization = AccessKnows::administrator($this->kernel);
    }

    #[Given('I send requests without an access token')]
    public function withoutAToken(): void
    {
        $this->authorization = null;
    }

    #[Given('I send requests with a forged access token')]
    public function withAForgedToken(): void
    {
        $this->authorization = 'Bearer ' . new TestIssuer(new NativeClock())->forgedAccessToken(AccessKnows::ADMINISTRATOR, PartyKernel::AUDIENCE);
    }

    /** The caller of the next requests, whatever Access told Party of it. */
    #[Given('I am :subject')]
    public function iAm(string $subject): void
    {
        $this->authorization = AccessKnows::bearer($subject);
    }

    #[Given(':subject is an active account')]
    public function anActiveAccount(string $subject): void
    {
        AccessKnows::account($this->kernel, $subject);
    }

    #[Given(':subject is an account awaiting activation')]
    public function anAccountAwaitingActivation(string $subject): void
    {
        AccessKnows::account($this->kernel, $subject, 'awaiting_activation');
    }

    #[Given(':subject is suspended')]
    public function suspended(string $subject): void
    {
        AccessKnows::suspended($this->kernel, $subject);
    }

    /** A role of its own, holding the permissions (comma separated), granted everywhere. */
    #[Given(':subject holds :permissions everywhere')]
    public function holdsEverywhere(string $subject, string $permissions): void
    {
        AccessKnows::grant($this->kernel, $subject, $this->roleHolding($subject, $permissions));
    }

    /** A role of its own, holding the permissions (comma separated), granted on one party. */
    #[Given(':subject holds :permissions on :party')]
    public function holdsOn(string $subject, string $permissions, string $party): void
    {
        Assert::assertArrayHasKey($party, $this->parties, \sprintf('The scenario registered no party named %s', $party));
        AccessKnows::grant($this->kernel, $subject, $this->roleHolding($subject, $permissions), $this->parties[$party]);
    }

    #[Given('the person :name is registered')]
    public function aPersonIsRegistered(string $name): void
    {
        [$firstName, $lastName] = explode(' ', $name, 2);
        $this->register($name, ['kind' => 'person', 'firstName' => $firstName, 'lastName' => $lastName]);
    }

    #[Given('the person :name is registered with:')]
    public function aPersonIsRegisteredWith(string $name, PyStringNode $body): void
    {
        $this->register($name, ['kind' => 'person', ...self::json($this->withParties($body->getRaw()))]);
    }

    #[Given('the organization :name is registered')]
    public function anOrganizationIsRegistered(string $name): void
    {
        $this->register($name, ['kind' => 'organization', 'name' => $name]);
    }

    #[Given('the organization :name is registered with:')]
    public function anOrganizationIsRegisteredWith(string $name, PyStringNode $body): void
    {
        $this->register($name, ['kind' => 'organization', ...self::json($this->withParties($body->getRaw()))]);
    }

    #[When('I send a :method request to :path')]
    public function sendWithoutBody(string $method, string $path): void
    {
        $this->send($method, $path);
    }

    #[When('I send a :method request to :path with body:')]
    public function send(string $method, string $path, ?PyStringNode $body = null): void
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($this->authorization !== null) {
            $server['HTTP_AUTHORIZATION'] = $this->authorization;
        }
        $request = Request::create($this->withParties($path), $method, server: $server, content: $body === null ? null : $this->withParties($body->getRaw()));
        $this->response = $this->kernel->handle($request);
        $this->checkAgainstDefinition($request, $this->response);
    }

    /** A party the scenario names gets its id when it is first mentioned: `{name}` in a path or a body stands for it. */
    #[When('I register :name with:')]
    public function registerAParty(string $name, PyStringNode $body): void
    {
        $this->name($name);
        $this->send('PUT', \sprintf('/party/v1/parties/{%s}', $name), $body);
    }

    #[Then('the response status is :status')]
    public function theStatusIs(int $status): void
    {
        Assert::assertSame($status, $this->response()->getStatusCode(), (string) $this->response()->getContent());
    }

    #[Then('the access token is refused as invalid')]
    public function refusedAsInvalid(): void
    {
        $this->theResponseIsAProblemWithoutDetail(401, 'about:blank');
        $this->theHeaderIs('WWW-Authenticate', 'Bearer error="invalid_token"');
    }

    #[Then('the response header :header is :value')]
    public function theHeaderIs(string $header, string $value): void
    {
        Assert::assertSame($this->withParties($value), $this->response()->headers->get($header));
    }

    /** The whole body, as JSON: objects compared whatever the order of their members, lists in their order. */
    #[Then('the response has no :header header')]
    public function theHeaderIsNotThere(string $header): void
    {
        Assert::assertFalse($this->response()->headers->has($header), $header);
    }

    #[Then('the response body is:')]
    public function theBodyIs(PyStringNode $expected): void
    {
        Assert::assertEquals(self::json($this->withParties($expected->getRaw())), $this->body(), (string) $this->response()->getContent());
    }

    #[Then('the response is a :status :type problem')]
    public function theResponseIsAProblemWithoutDetail(int $status, string $type): void
    {
        $this->theStatusIs($status);
        Assert::assertSame('application/problem+json', $this->response()->headers->get('Content-Type'));
        $problem = $this->body();
        Assert::assertSame($type === 'about:blank' ? $type : 'https://archim.bydomain/problem/' . $type, $problem['type'] ?? null);
        Assert::assertSame($status, $problem['status'] ?? null);
    }

    #[Then('the response is a :status :type problem saying :detail')]
    public function theResponseIsAProblem(int $status, string $type, string $detail): void
    {
        $this->theStatusIs($status);
        Assert::assertSame('application/problem+json', $this->response()->headers->get('Content-Type'));
        $problem = $this->body();
        Assert::assertSame('https://archim.bydomain/problem/' . $type, $problem['type'] ?? null);
        Assert::assertSame($status, $problem['status'] ?? null);
        Assert::assertSame($this->withParties($detail), $problem['detail'] ?? null);
    }

    /** The `names` of the party answered, as JSON, whatever their order. */
    #[Then("the party's names are:")]
    public function thePartysNamesAre(PyStringNode $expected): void
    {
        $this->theStatusIs(200);
        Assert::assertEqualsCanonicalizing(self::json('{"names": ' . $expected->getRaw() . '}')['names'], $this->body()['names']);
    }

    /** What Party recorded for the party: its events in the `party` stream. */
    #[Then('Party recorded :count events for :name')]
    public function partyRecorded(int $count, string $name): void
    {
        Assert::assertSame($count, $this->recorded(Party::STREAM, $name));
    }

    /** What Party recorded of the party's addresses: their events in the `addresses` stream. */
    #[Then('Party recorded :count address events for :name')]
    public function addressesRecorded(int $count, string $name): void
    {
        Assert::assertSame($count, $this->recorded(Addresses::STREAM, $name));
    }

    /** An e-mail, a GLN and two geo addresses, one valid only from 2027 (`addresses.feature`). */
    #[Given('the party :name has the addresses of the first scenario')]
    public function theFirstScenariosAddresses(string $name): void
    {
        $addresses = [
            '0b8e3c1e-1111-4a6b-9c1d-000000000001' => ['type' => 'GEO', 'useTypes' => ['BILLING', 'MAILING'], 'details' => ['name' => 'Nowak i Synowie', 'street' => 'Długa', 'building' => '1', 'flat' => '2', 'city' => 'Kraków', 'zip' => '31-147', 'country' => 'PL']],
            '0b8e3c1e-1111-4a6b-9c1d-000000000002' => ['type' => 'GEO', 'useTypes' => ['SHIPPING'], 'details' => ['name' => 'Magazyn', 'street' => 'Krótka', 'building' => '7', 'city' => 'Wieliczka', 'zip' => '32-020', 'country' => 'PL'], 'validFrom' => '2027-01-01T00:00:00+01:00'],
            '0b8e3c1e-1111-4a6b-9c1d-000000000003' => ['type' => 'EMAIL', 'useTypes' => ['CONTACT'], 'details' => ['email' => 'biuro@example.com']],
            '0b8e3c1e-1111-4a6b-9c1d-000000000004' => ['type' => 'GLN', 'details' => ['gln' => '5901234123457']],
        ];
        foreach ($addresses as $id => $address) {
            $this->send('PUT', \sprintf('/party/v1/parties/{%s}/addresses/%s', $name, $id), new PyStringNode([json_encode($address, \JSON_THROW_ON_ERROR)], 0));
            $this->theStatusIs(204);
        }
    }

    /** The ids of the addresses listed, in their order. */
    #[Then('the addresses found are :ids')]
    public function theAddressesFoundAre(string $ids): void
    {
        $this->theStatusIs(200);
        $found = array_map(static fn(array $address): string => (string) $address['addressId'], $this->body()['addresses']);
        Assert::assertSame($ids === 'none' ? [] : explode(', ', $ids), $found);
    }

    /** What Party recorded of the party's capabilities: their events in the `capabilities` stream. */
    #[Then('Party recorded :count capability events for :name')]
    public function capabilitiesRecorded(int $count, string $name): void
    {
        Assert::assertSame($count, $this->recorded(Capabilities::STREAM, $name));
    }

    /** The ids of the capabilities listed, in their order. */
    #[Then('the capabilities found are :ids')]
    public function theCapabilitiesFoundAre(string $ids): void
    {
        $this->theStatusIs(200);
        $found = array_map(static fn(array $capability): string => (string) $capability['capabilityId'], $this->body()['capabilities']);
        Assert::assertSame($ids === 'none' ? [] : explode(', ', $ids), $found);
    }

    /** What Party recorded of a relationship: its events in the `party_relationship` stream. */
    #[Then('Party recorded :count events for the relationship :id')]
    public function relationshipRecorded(int $count, string $id): void
    {
        Assert::assertSame($count, $this->recordedFor(PartyRelationship::STREAM, $id));
    }

    /** The ids of the relationships found, in their order. */
    #[Then('the relationships found are :ids')]
    public function theRelationshipsFoundAre(string $ids): void
    {
        $this->theStatusIs(200);
        $found = array_map(static fn(array $relationship): string => (string) $relationship['relationshipId'], $this->body()['relationships']);
        Assert::assertSame($ids === 'none' ? [] : explode(', ', $ids), $found);
    }

    #[Then('the parties found are :names')]
    public function thePartiesFoundAre(string $names): void
    {
        $this->theStatusIs(200);
        $found = array_map(static fn(array $party): string => (string) $party['name'], $this->body()['parties']);
        Assert::assertSame($names === 'none' ? [] : explode(', ', $names), $found);
    }

    private function recorded(string $stream, string $name): int
    {
        return $this->recordedFor($stream, $this->withParties('{' . $name . '}'));
    }

    private function recordedFor(string $stream, string $aggregateId): int
    {
        $table = $this->connection->fetchOne('SELECT stream_name FROM event_streams WHERE real_stream_name = ?', [$stream]);
        Assert::assertIsString($table);

        return (int) $this->connection->fetchOne(\sprintf('SELECT count(*) FROM %s WHERE metadata->>\'_aggregate_id\' = ?', self::identifier($table)), [$aggregateId]);
    }

    /** @param array<string, mixed> $body */
    private function register(string $name, array $body): void
    {
        $this->registerAParty($name, new PyStringNode([json_encode($body, \JSON_THROW_ON_ERROR)], 0));
        $this->theStatusIs(201);
    }

    private function roleHolding(string $subject, string $permissions): string
    {
        $role = \sprintf('role-%d-of-%s', $this->roles[$subject] = ($this->roles[$subject] ?? 0) + 1, $subject);
        AccessKnows::role($this->kernel, $role, array_map(trim(...), explode(',', $permissions)));

        return $role;
    }

    /** The id of the party the scenario calls so, chosen the first time it is named. */
    private function name(string $name): void
    {
        $this->parties[$name] ??= (string) PartyId::random();
    }

    /** `{name}` of a party the scenario registered stands for its id. */
    private function withParties(string $text): string
    {
        return preg_replace_callback('/\{([^{}"]+)\}/', function (array $match): string {
            Assert::assertArrayHasKey($match[1], $this->parties, \sprintf('The scenario registered no party named %s', $match[1]));

            return $this->parties[$match[1]];
        }, $text) ?? $text;
    }

    private function response(): Response
    {
        return $this->response ?? throw new \LogicException('No request was sent');
    }

    /** @return array<string, mixed> */
    private function body(): array
    {
        return self::json((string) $this->response()->getContent());
    }

    /** A PostgreSQL identifier, quoted as every DBAL 4 release can (`quoteSingleIdentifier()` came only with 4.3). */
    private static function identifier(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }

    /** @return array<string, mixed> */
    private static function json(string $json): array
    {
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        Assert::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function checkAgainstDefinition(Request $request, Response $response): void
    {
        $validator = new ValidatorBuilder()->fromYamlFile((string) realpath(PartyContract::OPENAPI));
        $psr = new PsrHttpFactory(new Psr17Factory(), new Psr17Factory(), new Psr17Factory(), new Psr17Factory());
        $psrRequest = $psr->createRequest($request);
        try {
            $operation = $response->isSuccessful()
                ? $validator->getServerRequestValidator()->validate($psrRequest)
                : $this->operation($validator->getServerRequestValidator()->getSchema(), $request, $response);
            if ($operation !== null) {
                $validator->getResponseValidator()->validate($operation, $psr->createResponse($response));
            }
        } catch (ValidationFailed $failure) {
            $reasons = [];
            for ($error = $failure; $error !== null; $error = $error->getPrevious()) {
                $reasons[] = $error->getMessage();
            }
            Assert::fail(\sprintf("%s %s does not follow Party's OpenAPI definition:\n%s\n%s", $request->getMethod(), $request->getRequestUri(), implode("\n", $reasons), (string) $response->getContent()));
        }
    }

    /** `null` for a request to no operation of the definition, which can only be answered `404` or `405`. */
    private function operation(\cebe\openapi\spec\OpenApi $definition, Request $request, Response $response): ?OperationAddress
    {
        $operations = new PathFinder($definition, $request->getPathInfo(), $request->getMethod())->search();
        if ($operations === [] && \in_array($response->getStatusCode(), [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], true)) {
            return null;
        }
        Assert::assertCount(1, $operations, \sprintf("%s %s is not in Party's OpenAPI definition", $request->getMethod(), $request->getPathInfo()));

        return $operations[0];
    }

    private function createDatabase(): void
    {
        if (self::$databaseExists) {
            return;
        }
        $params = $this->connection->getParams();
        $server = DriverManager::getConnection(['dbname' => 'postgres'] + $params);
        $database = (string) ($params['dbname'] ?? BehatKernel::DATABASE);
        if ($server->fetchOne('SELECT 1 FROM pg_database WHERE datname = ?', [$database]) === false) {
            $server->executeStatement('CREATE DATABASE ' . self::identifier($database));
        }
        $server->close();
        self::$databaseExists = true;
    }

    /** @param array<string, mixed> $input */
    private function console(array $input): void
    {
        $application = new Application($this->kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        Assert::assertSame(0, $application->run(new ArrayInput($input), $output), $output->fetch());
    }
}
