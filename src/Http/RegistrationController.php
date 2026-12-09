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
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Assert\Assertion;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * `POST /party/v1/persons` and `POST /party/v1/organizations`: Party chooses the new party's id and answers with the
 * party as it is registered. Everything the request carries is read before Party is asked to register it.
 */
final readonly class RegistrationController
{
    public function __construct(
        private PersonGateway $persons,
        private OrganizationGateway $organizations,
        private RegisteredParties $parties,
        private UrlGeneratorInterface $urls,
    ) {}

    public function person(Request $request): Response
    {
        $body = JsonBody::of($request);
        $firstName = $body->string('firstName');
        $lastName = $body->string('lastName');
        Assertion::notBlank(trim($firstName), 'firstName must not be blank');
        Assertion::notBlank(trim($lastName), 'lastName must not be blank');
        $roles = PartyJson::roles($body->strings('roles'));
        $identifiers = PartyJson::registeredIdentifiers($body);

        $partyId = PartyId::random();
        $this->persons->register(new RegisterPerson($partyId, new PersonalData($firstName, $lastName), $this->parties->now(), $roles, $identifiers));

        return $this->registered($partyId);
    }

    public function organization(Request $request): Response
    {
        $body = JsonBody::of($request);
        $name = $body->string('name');
        Assertion::notBlank(trim($name), 'name must not be blank');
        $roles = PartyJson::roles($body->strings('roles'));
        $identifiers = PartyJson::registeredIdentifiers($body);

        $partyId = PartyId::random();
        $this->organizations->registerCompany(new RegisterCompany($partyId, [OrganizationName::of($name, OrganizationNameUse::general)], $this->parties->now(), $roles, $identifiers));

        return $this->registered($partyId);
    }

    private function registered(PartyId $partyId): Response
    {
        $party = $this->parties->named((string) $partyId);

        return new JsonResponse(PartyJson::party($party), Response::HTTP_CREATED, [
            'Location' => $this->urls->generate(PartyRoutes::PARTY, ['partyId' => (string) $partyId]),
        ]);
    }
}
