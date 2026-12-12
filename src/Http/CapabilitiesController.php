<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\Capability\Capability;
use ArchIM\Party\Capability\CapabilityType;
use ArchIM\Party\PublishedLanguage\CapabilitiesGateway;
use ArchIM\Party\PublishedLanguage\CapabilityId;
use ArchIM\Party\PublishedLanguage\Command\AddCapability;
use ArchIM\Party\PublishedLanguage\Command\InvalidateCapability;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;
use Assert\Assertion;
use Ecotone\Modelling\AggregateNotFoundException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `/party/v1/parties/{partyId}/capabilities`: what a party is able or entitled to do, within operating scopes, each
 * under an id its client chooses. A capability does not change: `PUT /{capabilityId}` adds one (`201`); the same again
 * is `200`, other content under its id `409`, the content of another capability or one Party's policy does not allow
 * `422 refused`. `DELETE` ends it from now on (one that has not started yet ends at its start); repeating it changes
 * nothing. `GET` lists the party's capabilities, whatever their validity or valid at a moment, of a type.
 */
final readonly class CapabilitiesController
{
    public function __construct(
        private CapabilitiesGateway $capabilities,
        private RegisteredParties $parties,
        private UrlGeneratorInterface $urls,
    ) {}

    #[IsGranted(PartyPermissions::VIEW, subject: PartyPermissions::ofPath(...))]
    public function list(string $partyId, Request $request): Response
    {
        $party = $this->parties->named($partyId)->partyId;
        $query = JsonBody::ofQuery($request);
        $type = $query->optionalString('type');
        $validAt = $query->optionalMoment('validAt');
        $type = $type === null ? null : self::type($type);
        $found = $validAt === null ? $this->held(fn(): array => $this->capabilities->capabilitiesOf($party, $type)) : $this->held(fn(): array => $this->capabilities->capabilitiesValidAt($party, $validAt, $type));

        return new JsonResponse(['capabilities' => array_map(self::json(...), $found)]);
    }

    #[IsGranted(PartyPermissions::VIEW, subject: PartyPermissions::ofPath(...))]
    public function capability(string $partyId, string $capabilityId): Response
    {
        return new JsonResponse(self::json($this->existing($partyId, $capabilityId)));
    }

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function add(string $partyId, string $capabilityId, Request $request): Response
    {
        $party = $this->parties->named($partyId)->partyId;
        $id = self::capabilityId($capabilityId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('A capability id is a UUID, not %s', $capabilityId)));
        $body = JsonBody::of($request);
        $capability = Capability::create(
            $id,
            $party,
            self::type($body->string('type')),
            array_map(CapabilityScopes::of(...), $body->objects('scopes')),
            Validity::between($body->optionalMoment('validFrom'), $body->optionalMoment('validTo')),
        );

        // the party's capabilities are one aggregate: whatever another request changed meanwhile, the next attempt sees
        return ConcurrentChange::retried(function () use ($party, $id, $capability): JsonResponse {
            $existing = $this->find($party, $id);
            if ($existing === null) {
                $this->capabilities->addCapability(new AddCapability($party, $capability, $this->parties->now()));

                return new JsonResponse(self::json($this->find($party, $id) ?? throw new \LogicException(\sprintf('Capability %s was added but cannot be read', $id))), Response::HTTP_CREATED, [
                    'Location' => $this->urls->generate(PartyRoutes::CAPABILITY, ['partyId' => (string) $party, 'capabilityId' => (string) $id]),
                ]);
            }
            if (!$existing->hasSameContentAs($capability)) {
                throw new Conflict(\sprintf('Capability %s is already added with other content', $id));
            }

            return new JsonResponse(self::json($existing), Response::HTTP_OK);
        });
    }

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function end(string $partyId, string $capabilityId): Response
    {
        $existing = $this->existing($partyId, $capabilityId);
        $now = $this->parties->now();
        ConcurrentChange::retried(fn() => $this->capabilities->invalidateCapability(new InvalidateCapability($existing->partyId, $existing->id, $now, $now)));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** A capability the party has; an id that is not a UUID names none. */
    private function existing(string $partyId, string $capabilityId): Capability
    {
        $party = $this->parties->named($partyId)->partyId;
        $notFound = static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Party %s has no capability %s', $partyId, $capabilityId));

        return $this->find($party, self::capabilityId($capabilityId, $notFound)) ?? throw $notFound();
    }

    private function find(PartyId $party, CapabilityId $id): ?Capability
    {
        return array_find($this->held(fn(): array => $this->capabilities->capabilitiesOf($party)), static fn(Capability $held): bool => $held->id->equals($id));
    }

    /**
     * A party's capabilities are kept together from its first one on: before it, there are none.
     *
     * @param \Closure(): array<Capability> $query
     *
     * @return list<Capability>
     */
    private function held(\Closure $query): array
    {
        try {
            return array_values($query());
        } catch (AggregateNotFoundException) {
            return [];
        }
    }

    /** @param \Closure(): \Throwable $otherwise */
    private static function capabilityId(string $capabilityId, \Closure $otherwise): CapabilityId
    {
        try {
            Assertion::uuid($capabilityId);
        } catch (\InvalidArgumentException) {
            throw $otherwise();
        }

        return CapabilityId::of(strtolower($capabilityId));
    }

    private static function type(string $type): CapabilityType
    {
        return CapabilityType::of($type);
    }

    /** @return array<string, mixed> */
    private static function json(Capability $capability): array
    {
        return [
            'capabilityId' => (string) $capability->id,
            'type' => $capability->type->name,
            'scopes' => array_map(CapabilityScopes::json(...), $capability->scopes),
            ...CapabilityScopes::validityJson($capability->validity),
        ];
    }
}
