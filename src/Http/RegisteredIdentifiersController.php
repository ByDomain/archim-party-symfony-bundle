<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\PublishedLanguage\Command\AddRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\Command\RemoveRegisteredIdentifier;
use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `POST /party/v1/parties/{partyId}/registered-identifiers` and `DELETE …/registered-identifiers/{type}/{value}`. An
 * identifier is the same when its type and value are; each is safe to repeat.
 */
final readonly class RegisteredIdentifiersController
{
    public function __construct(
        private PersonGateway $persons,
        private OrganizationGateway $organizations,
        private RegisteredParties $parties,
    ) {}

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function add(string $partyId, Request $request): Response
    {
        $party = $this->parties->named($partyId);
        $add = new AddRegisteredIdentifier($party->partyId, PartyJson::registeredIdentifier(JsonBody::of($request)), $this->parties->now());
        ConcurrentChange::retried(fn() => match ($party->kind) {
            PartyKind::PERSON => $this->persons->addRegisteredIdentifier($add),
            PartyKind::ORGANIZATION => $this->organizations->addRegisteredIdentifier($add),
        });

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function remove(string $partyId, string $type, string $value): Response
    {
        $party = $this->parties->named($partyId);
        $identifier = PartyJson::registeredIdentifier(JsonBody::fromFields(['type' => $type, 'value' => $value]));
        $remove = new RemoveRegisteredIdentifier($party->partyId, $identifier, $this->parties->now());
        ConcurrentChange::retried(fn() => match ($party->kind) {
            PartyKind::PERSON => $this->persons->removeRegisteredIdentifier($remove),
            PartyKind::ORGANIZATION => $this->organizations->removeRegisteredIdentifier($remove),
        });

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
