<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\PartyRelationship\RelationshipName;
use ArchIM\Party\PublishedLanguage\Command\AddPartyRelationship;
use ArchIM\Party\PublishedLanguage\Command\InvalidatePartyRelationship;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PartyRelationshipGateway;
use ArchIM\Party\PublishedLanguage\PartyRelationshipId;
use ArchIM\Party\ReadModel\FindRelationships;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRelationshipRecord;
use ArchIM\Party\Roles\PartyRole;
use ArchIM\PartySymfonyBundle\Security\PartyAccess;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;
use Ecotone\Messaging\Support\ConcurrencyException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `/party/v1/relationships`: relationships between two parties, each in a role it holds, under the ids their clients
 * choose. `PUT /{relationshipId}` adds one (`201`); the same relationship again is `200`, other data under its id `409`,
 * as registering a party. `DELETE` ends it from now on (one that has not started yet ends at its start, valid at no moment after it); repeating it
 * changes nothing. `GET` reads one, or finds a party's relationships, whatever their validity or valid at a moment.
 *
 * A relationship concerns the parties at its ends: reading or ending one needs `party.view` or `party.change` on
 * either end, adding one `party.change` on both; finding a party's relationships needs `party.view` on that party.
 */
final readonly class RelationshipsController
{
    public function __construct(
        private PartyRelationshipGateway $relationships,
        private PartyQueriesGateway $queries,
        private RegisteredParties $parties,
        private UrlGeneratorInterface $urls,
        private PartyAccess $access,
    ) {}

    #[IsGranted(PartyPermissions::VIEW, subject: PartyPermissions::ofQuery(...))]
    public function find(Request $request): Response
    {
        $query = JsonBody::ofQuery($request);
        $role = $query->optionalString('role');
        $found = $this->queries->relationships(new FindRelationships(
            self::partyId($query->string('partyId'), 'partyId'),
            $role === null ? null : PartyJson::role($role),
            $query->optionalMoment('validAt'),
        ));

        return new JsonResponse(['relationships' => array_map(self::json(...), $found)]);
    }

    public function relationship(string $relationshipId): Response
    {
        $relationship = $this->existing($relationshipId);
        $this->access->denyUnlessOnAny(PartyPermissions::VIEW, $relationship->fromPartyId, $relationship->toPartyId);

        return new JsonResponse(self::json($relationship));
    }

    public function add(string $relationshipId, Request $request): Response
    {
        $id = self::relationshipId($relationshipId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('A relationship id is a UUID, not %s', $relationshipId)));
        $body = JsonBody::of($request);
        $name = RelationshipName::of($body->string('name'));
        $from = self::partyRole($body->object('from'), 'from');
        $to = self::partyRole($body->object('to'), 'to');
        $validFrom = $body->optionalMoment('validFrom');
        $validTo = $body->optionalMoment('validTo');
        $validity = Validity::between($validFrom, $validTo);
        $this->access->denyUnlessOnAll(PartyPermissions::CHANGE, $from->partyId, $to->partyId);

        $existing = $this->queries->relationship($id);
        if ($existing === null) {
            try {
                $this->relationships->addPartyRelationship(new AddPartyRelationship($id, $from, $to, $name, $validity, $this->parties->now()));

                return new JsonResponse(self::json($this->queries->relationship($id) ?? throw new \LogicException(\sprintf('Relationship %s was added but cannot be read', $id))), Response::HTTP_CREATED, [
                    'Location' => $this->urls->generate(PartyRoutes::RELATIONSHIP, ['relationshipId' => (string) $id]),
                ]);
            } catch (ConcurrencyException $addedMeanwhile) {
                $existing = $this->queries->relationship($id) ?? throw $addedMeanwhile;
            }
        }
        $same = $existing->name === $name->value
            && self::same($existing->fromPartyId, $existing->fromRole, $from)
            && self::same($existing->toPartyId, $existing->toRole, $to)
            && $existing->validFrom == $validFrom
            && $existing->validTo == $validTo;
        if (!$same) {
            throw new Conflict(\sprintf('Relationship %s is already added with other data', $id));
        }

        return new JsonResponse(self::json($existing), Response::HTTP_OK);
    }

    public function end(string $relationshipId): Response
    {
        $existing = $this->existing($relationshipId);
        $this->access->denyUnlessOnAny(PartyPermissions::CHANGE, $existing->fromPartyId, $existing->toPartyId);
        $now = $this->parties->now();
        ConcurrentChange::retried(fn() => $this->relationships->invalidatePartyRelationship(new InvalidatePartyRelationship($existing->relationshipId, $now, $now)));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** A relationship that is there; an id that is not a UUID names none. */
    private function existing(string $relationshipId): PartyRelationshipRecord
    {
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Relationship %s is not there', $relationshipId));

        return $this->queries->relationship(self::relationshipId($relationshipId, $notFound)) ?? throw $notFound();
    }

    /** An end of a relationship: a party, by its id, in a role Party knows. */
    private static function partyRole(JsonBody $end, string $key): PartyRole
    {
        return PartyRole::of(self::partyId($end->string('partyId'), $key . '.partyId'), PartyJson::role($end->string('role')));
    }

    private static function same(PartyId $partyId, string $role, PartyRole $end): bool
    {
        return $partyId->equals($end->partyId) && $role === (string) $end->role;
    }

    private static function partyId(string $partyId, string $key): PartyId
    {
        try {
            return PartyId::ofString($partyId);
        } catch (\InvalidArgumentException) {
            throw new MalformedRequest(\sprintf('%s is a UUID, not %s', $key, $partyId));
        }
    }

    /** @param \Closure(): \Throwable $otherwise */
    private static function relationshipId(string $relationshipId, \Closure $otherwise): PartyRelationshipId
    {
        try {
            return PartyRelationshipId::ofString($relationshipId);
        } catch (\InvalidArgumentException) {
            throw $otherwise();
        }
    }

    /** @return array<string, mixed> */
    private static function json(PartyRelationshipRecord $relationship): array
    {
        return [
            'relationshipId' => (string) $relationship->relationshipId,
            'name' => $relationship->name,
            'from' => ['partyId' => (string) $relationship->fromPartyId, 'role' => $relationship->fromRole],
            'to' => ['partyId' => (string) $relationship->toPartyId, 'role' => $relationship->toRole],
            'validFrom' => HttpApi::optionalMoment($relationship->validFrom),
            'validTo' => HttpApi::optionalMoment($relationship->validTo),
        ];
    }
}
