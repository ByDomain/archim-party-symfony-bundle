<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\PublishedLanguage\Command\AddRole;
use ArchIM\Party\PublishedLanguage\Command\RemoveRole;
use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\Roles\Role;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `PUT` and `DELETE /party/v1/parties/{partyId}/roles/{role}`: the party holds the role afterwards, or does not. Each is
 * safe to repeat: Party records nothing when the party already is as asked.
 */
final readonly class RolesController
{
    public function __construct(
        private PersonGateway $persons,
        private OrganizationGateway $organizations,
        private RegisteredParties $parties,
    ) {}

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function add(string $partyId, string $role): Response
    {
        $party = $this->parties->named($partyId);
        $add = new AddRole($party->partyId, PartyJson::role($role), $this->parties->now());
        ConcurrentChange::retried(fn() => match ($party->kind) {
            PartyKind::PERSON => $this->persons->addRole($add),
            PartyKind::ORGANIZATION => $this->organizations->addRole($add),
        });

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function remove(string $partyId, string $role): Response
    {
        $party = $this->parties->named($partyId);
        $remove = new RemoveRole($party->partyId, PartyJson::role($role), $this->parties->now());
        ConcurrentChange::retried(fn() => match ($party->kind) {
            PartyKind::PERSON => $this->persons->removeRole($remove),
            PartyKind::ORGANIZATION => $this->organizations->removeRole($remove),
        });

        return new Response(status: Response::HTTP_NO_CONTENT);
    }
}
