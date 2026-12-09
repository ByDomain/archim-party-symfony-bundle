<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyName;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRecord;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use Ecotone\Messaging\Scheduling\DatePoint;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Messaging\Support\ConcurrencyException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What the scenarios cannot reach through the API: two first registrations of one id at once, where the one the event
 * store refuses is answered as a repeat of the other (the refusal itself is proven on PostgreSQL in
 * `PartyBundleIntegrationTest`), and an organization holding a name of another use than `general`.
 */
final class RegistrationControllerTest extends TestCase
{
    #[Test]
    public function a_registration_refused_for_one_carried_out_meanwhile_is_answered_as_a_repeat(): void
    {
        $party = PartyId::random();

        $response = $this->registeredMeanwhile(self::ewaNowak($party))->register((string) $party, self::registration('Ewa', 'Nowak'));

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->headers->has('Location'));
        self::assertSame((string) $party, json_decode((string) $response->getContent(), true)['partyId']);
    }

    #[Test]
    public function a_registration_refused_for_another_carried_out_meanwhile_is_a_conflict(): void
    {
        $party = PartyId::random();

        $this->expectException(Conflict::class);
        $this->registeredMeanwhile(self::ewaNowak($party))->register((string) $party, self::registration('Ewa', 'Kowalska'));
    }

    #[Test]
    public function an_organization_is_the_same_only_under_its_general_name(): void
    {
        $party = PartyId::random();
        $legalFormOnly = new PartyRecord($party, PartyKind::ORGANIZATION, null, null, [new PartyName('Nowak i Synowie sp. j.', 'legalForm')], [], [], new \DateTimeImmutable('2026-12-01T10:00:00+00:00'));
        $queries = $this->createStub(PartyQueriesGateway::class);
        $queries->method('party')->willReturn($legalFormOnly);
        $controller = new RegistrationController($this->createStub(PersonGateway::class), $this->createStub(OrganizationGateway::class), $queries, new RegisteredParties($queries, $this->createStub(EcotoneClockInterface::class)), $this->createStub(UrlGeneratorInterface::class));

        $this->expectException(Conflict::class);
        $controller->register((string) $party, Request::create('/', 'PUT', content: '{"kind": "organization", "name": "Nowak i Synowie sp. j."}'));
    }

    /** The party is not there when the controller looks, and is when it looks again after the event store refused. */
    private function registeredMeanwhile(PartyRecord $meanwhile): RegistrationController
    {
        $persons = $this->createMock(PersonGateway::class);
        $persons->expects(self::once())->method('register')->willThrowException(new ConcurrencyException('Concurrent modification'));
        $queries = $this->createStub(PartyQueriesGateway::class);
        $queries->method('party')->willReturnOnConsecutiveCalls(null, $meanwhile);
        $clock = $this->createStub(EcotoneClockInterface::class);
        $clock->method('now')->willReturn(new DatePoint('2026-12-01T10:00:00+00:00'));

        return new RegistrationController(
            $persons,
            $this->createStub(OrganizationGateway::class),
            $queries,
            new RegisteredParties($queries, $clock),
            $this->createStub(UrlGeneratorInterface::class),
        );
    }

    private static function ewaNowak(PartyId $party): PartyRecord
    {
        return new PartyRecord($party, PartyKind::PERSON, 'Ewa', 'Nowak', [new PartyName('Ewa Nowak', PartyName::PERSON_USE)], [], [], new \DateTimeImmutable('2026-12-01T10:00:00+00:00'));
    }

    private static function registration(string $firstName, string $lastName): Request
    {
        return Request::create('/', 'PUT', content: json_encode(['kind' => 'person', 'firstName' => $firstName, 'lastName' => $lastName], \JSON_THROW_ON_ERROR));
    }
}
