<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\Command\RegisterCompany;
use ArchIM\Party\PublishedLanguage\Command\RegisterPerson;
use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyName;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRecord;
use ArchIM\Party\ReadModel\RegisteredIdentifierRecord;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ArchIM\Party\Roles\Role;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\Conflict;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Assert\Assertion;
use Ecotone\Messaging\Support\ConcurrencyException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `PUT /party/v1/parties/{partyId}`: registers a person or an organization under the id the client chose, and answers
 * with the party as it is registered. Safe to repeat: a party already registered with the same data (the kind, the
 * name, every role and registered identifier asked for held) is answered as it is, `200`; with other data the request
 * is a conflict and the party is never overwritten. The comparison is with the party as it is now, so after its
 * personal data was erased or a role removed, a repeated registration is a conflict. Everything the request carries is
 * read before Party is asked to register it.
 *
 * Two first registrations of one id at once (a client retrying while its first request is still carried out): the
 * event store takes one and refuses the other with a `ConcurrencyException`, after which the party is read again and
 * the request answered as a repeat.
 */
final readonly class RegistrationController
{
    public function __construct(
        private PersonGateway $persons,
        private OrganizationGateway $organizations,
        private PartyQueriesGateway $queries,
        private RegisteredParties $parties,
        private UrlGeneratorInterface $urls,
    ) {}

    #[IsGranted(PartyPermissions::REGISTER)]
    public function register(string $partyId, Request $request): Response
    {
        $party = self::partyId($partyId);
        $body = JsonBody::of($request);
        $kind = PartyKind::tryFrom($body->string('kind')) ?? throw new MalformedRequest(\sprintf('Unknown kind %s; the kinds are person, organization', $body->string('kind')));
        [$same, $register] = match ($kind) {
            PartyKind::PERSON => $this->person($party, $body),
            PartyKind::ORGANIZATION => $this->organization($party, $body),
        };
        $roles = PartyJson::roles($body->strings('roles'));
        $identifiers = PartyJson::registeredIdentifiers($body);

        $existing = $this->queries->party($party);
        if ($existing === null) {
            try {
                $register($roles, $identifiers);

                return new JsonResponse(PartyJson::party($this->parties->named((string) $party)), Response::HTTP_CREATED, [
                    'Location' => $this->urls->generate(PartyRoutes::PARTY, ['partyId' => (string) $party]),
                ]);
            } catch (ConcurrencyException $registeredMeanwhile) {
                $existing = $this->queries->party($party) ?? throw $registeredMeanwhile;
            }
        }
        self::assertSame($existing, $same, $roles, $identifiers);

        return new JsonResponse(PartyJson::party($existing), Response::HTTP_OK);
    }

    /**
     * Whether a party already registered has the person's name, and how to register the person.
     *
     * @return array{\Closure(PartyRecord): bool, \Closure(list<Role>, list<RegisteredIdentifier>): void}
     */
    private function person(PartyId $party, JsonBody $body): array
    {
        $firstName = $body->string('firstName');
        $lastName = $body->string('lastName');
        Assertion::notBlank(trim($firstName), 'firstName must not be blank');
        Assertion::notBlank(trim($lastName), 'lastName must not be blank');

        return [
            static fn(PartyRecord $existing): bool => $existing->firstName === $firstName && $existing->lastName === $lastName,
            fn(array $roles, array $identifiers) => $this->persons->register(new RegisterPerson($party, new PersonalData($firstName, $lastName), $this->parties->now(), $roles, $identifiers)),
        ];
    }

    /**
     * Whether a party already registered has the organization's general name, valid now (one at a time), and how to
     * register the organization.
     *
     * @return array{\Closure(PartyRecord): bool, \Closure(list<Role>, list<RegisteredIdentifier>): void}
     */
    private function organization(PartyId $party, JsonBody $body): array
    {
        $name = $body->string('name');
        Assertion::notBlank(trim($name), 'name must not be blank');

        return [
            fn(PartyRecord $existing): bool => array_any($existing->names, fn(PartyName $known): bool => $known->use === OrganizationNameUse::general->value && $known->name === $name && self::validAt($known, $this->parties->now())),
            fn(array $roles, array $identifiers) => $this->organizations->registerCompany(new RegisterCompany($party, [OrganizationName::of($name, OrganizationNameUse::general)], $this->parties->now(), $roles, $identifiers)),
        ];
    }

    /** Both ends of a name's validity are inclusive: a name ended at this very moment is still valid at it. */
    private static function validAt(PartyName $name, \DateTimeImmutable $now): bool
    {
        return ($name->validFrom === null || $name->validFrom <= $now) && ($name->validTo === null || $name->validTo >= $now);
    }

    /** The id a client chooses for a new party is a UUID; anything else cannot be read. */
    private static function partyId(string $partyId): PartyId
    {
        try {
            return PartyId::ofString($partyId);
        } catch (\InvalidArgumentException) {
            throw new MalformedRequest(\sprintf('A party id is a UUID, not %s', $partyId));
        }
    }

    /**
     * The kind is compared through the name: a person has no general name, and an organization no first or last name.
     *
     * @param \Closure(PartyRecord): bool $sameName
     * @param list<Role>                 $roles
     * @param list<RegisteredIdentifier> $identifiers
     */
    private static function assertSame(PartyRecord $existing, \Closure $sameName, array $roles, array $identifiers): void
    {
        $same = $sameName($existing)
            && array_all($roles, static fn(Role $role): bool => \in_array((string) $role, $existing->roles, true))
            && array_all($identifiers, static fn(RegisteredIdentifier $identifier): bool => array_any(
                $existing->registeredIdentifiers,
                static fn(RegisteredIdentifierRecord $held): bool => $held->type === $identifier->type()->value && $held->value === (string) $identifier,
            ));
        if (!$same) {
            throw new Conflict(\sprintf('Party %s is already registered with other data', $existing->partyId));
        }
    }
}
