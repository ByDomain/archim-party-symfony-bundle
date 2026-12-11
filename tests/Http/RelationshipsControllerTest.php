<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PartyRelationshipGateway;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRelationshipRecord;
use ArchIM\PartySymfonyBundle\Security\PartyAccess;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use Ecotone\Messaging\Scheduling\DatePoint;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Ecotone\Messaging\Support\ConcurrencyException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * What the scenarios cannot reach through the API: two first additions of one id at once, where the one the event
 * store refuses (as it refuses a second registration of a party, `PartyBundleIntegrationTest`) is answered as a repeat
 * of the other, or as a conflict with it.
 */
final class RelationshipsControllerTest extends TestCase
{
    #[Test]
    public function an_addition_refused_for_the_same_one_carried_out_meanwhile_is_answered_as_a_repeat(): void
    {
        [$id, $from, $to] = [PartyRelationshipId::random(), PartyId::random(), PartyId::random()];

        $response = $this->addedMeanwhile(self::relationship($id, $from, $to, 'subsidiary of'))->add((string) $id, self::addition($from, $to, 'subsidiary of'));

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->headers->has('Location'));
        self::assertSame((string) $id, json_decode((string) $response->getContent(), true)['relationshipId']);
    }

    #[Test]
    public function an_addition_refused_for_another_carried_out_meanwhile_is_a_conflict(): void
    {
        [$id, $from, $to] = [PartyRelationshipId::random(), PartyId::random(), PartyId::random()];

        $this->expectException(Conflict::class);
        $this->addedMeanwhile(self::relationship($id, $from, $to, 'subsidiary of'))->add((string) $id, self::addition($from, $to, 'branch of'));
    }

    /** The relationship is not there when the controller looks, and is when it looks again after the event store refused. */
    private function addedMeanwhile(PartyRelationshipRecord $meanwhile): RelationshipsController
    {
        $relationships = $this->createMock(PartyRelationshipGateway::class);
        $relationships->expects(self::once())->method('addPartyRelationship')->willThrowException(new ConcurrencyException('Concurrent modification'));
        $queries = $this->createStub(PartyQueriesGateway::class);
        $queries->method('relationship')->willReturnOnConsecutiveCalls(null, $meanwhile);
        $clock = $this->createStub(EcotoneClockInterface::class);
        $clock->method('now')->willReturn(new DatePoint('2026-12-01T10:00:00+00:00'));

        $authorization = $this->createStub(AuthorizationCheckerInterface::class);
        $authorization->method('isGranted')->willReturn(true);

        return new RelationshipsController($relationships, $queries, new RegisteredParties($queries, $clock), $this->createStub(UrlGeneratorInterface::class), new PartyAccess($authorization));
    }

    private static function relationship(PartyRelationshipId $id, PartyId $from, PartyId $to, string $name): PartyRelationshipRecord
    {
        return new PartyRelationshipRecord($id, $name, $from, 'subsidiary', $to, 'head-office', null, null, new \DateTimeImmutable('2026-12-01T10:00:00+00:00'));
    }

    private static function addition(PartyId $from, PartyId $to, string $name): Request
    {
        return Request::create('/', 'PUT', content: json_encode([
            'name' => $name,
            'from' => ['partyId' => (string) $from, 'role' => 'subsidiary'],
            'to' => ['partyId' => (string) $to, 'role' => 'head-office'],
        ], \JSON_THROW_ON_ERROR));
    }
}
