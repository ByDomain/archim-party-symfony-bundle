<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\Capability\Capability;
use ArchIM\Party\Capability\CapabilityType;
use ArchIM\Party\Capability\OperatingScope\LocationScope;
use ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ArchIM\Party\PublishedLanguage\CapabilityId;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRecord;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\Validity;
use Ecotone\Messaging\Scheduling\DatePoint;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Messaging\Support\ConcurrencyException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * What the scenarios cannot reach through the API: two additions to one party's capabilities at once, where the one
 * the event store refuses because the party's capabilities changed meanwhile is carried out again on top of the other:
 * added, when the other was another capability; a repeat of it or a conflict, when it was the same id.
 */
final class CapabilitiesControllerTest extends TestCase
{
    #[Test]
    public function an_addition_refused_for_the_same_one_carried_out_meanwhile_is_answered_as_a_repeat(): void
    {
        [$party, $id] = [PartyId::random(), CapabilityId::random()];

        $response = $this->addedMeanwhile($party, self::capability($party, $id, 'PL-MA'))->add((string) $party, (string) $id, self::addition('PL-MA'));

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->headers->has('Location'));
        self::assertSame((string) $id, json_decode((string) $response->getContent(), true)['capabilityId']);
    }

    #[Test]
    public function an_addition_refused_for_another_capability_added_meanwhile_is_carried_out_again(): void
    {
        [$party, $id] = [PartyId::random(), CapabilityId::random()];
        $added = self::capability($party, $id, 'PL-MA');
        $capabilities = $this->createMock(CapabilitiesGateway::class);
        $capabilities->expects(self::exactly(2))->method('addCapability')->willReturnOnConsecutiveCalls(
            self::throwException(new ConcurrencyException('Concurrent modification')),
            null,
        );
        $other = self::capability($party, CapabilityId::random(), 'PL-SL');
        $capabilities->method('capabilitiesOf')->willReturnOnConsecutiveCalls([], [$other], [$other, $added]);

        $response = $this->controller($party, $capabilities)->add((string) $party, (string) $id, self::addition('PL-MA'));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame((string) $id, json_decode((string) $response->getContent(), true)['capabilityId']);
    }

    #[Test]
    public function an_addition_refused_for_another_carried_out_meanwhile_is_a_conflict(): void
    {
        [$party, $id] = [PartyId::random(), CapabilityId::random()];

        $this->expectException(Conflict::class);
        $this->addedMeanwhile($party, self::capability($party, $id, 'PL-MA'))->add((string) $party, (string) $id, self::addition('PL-SL'));
    }

    /** The capability is not there when the controller looks, and is when it looks again after the event store refused. */
    private function addedMeanwhile(PartyId $party, Capability $meanwhile): CapabilitiesController
    {
        $capabilities = $this->createMock(CapabilitiesGateway::class);
        $capabilities->expects(self::once())->method('addCapability')->willThrowException(new ConcurrencyException('Concurrent modification'));
        $capabilities->method('capabilitiesOf')->willReturnOnConsecutiveCalls([], [$meanwhile]);

        return $this->controller($party, $capabilities);
    }

    private function controller(PartyId $party, CapabilitiesGateway $capabilities): CapabilitiesController
    {
        $queries = $this->createStub(PartyQueriesGateway::class);
        $queries->method('party')->willReturn(new PartyRecord($party, PartyKind::ORGANIZATION, null, null, [], [], [], new \DateTimeImmutable('2026-12-01T10:00:00+00:00')));
        $clock = $this->createStub(EcotoneClockInterface::class);
        $clock->method('now')->willReturn(new DatePoint('2026-12-01T10:00:00+00:00'));

        return new CapabilitiesController($capabilities, new RegisteredParties($queries, $clock), $this->createStub(UrlGeneratorInterface::class));
    }

    private static function capability(PartyId $party, CapabilityId $id, string $location): Capability
    {
        return Capability::create($id, $party, CapabilityType::of('SERVICE'), [LocationScope::of($location)], Validity::always());
    }

    private static function addition(string $location): Request
    {
        return Request::create('/', 'PUT', content: json_encode(['type' => 'SERVICE', 'scopes' => [['scopeType' => 'LOCATION', 'data' => ['locations' => [$location]]]]], \JSON_THROW_ON_ERROR));
    }
}
