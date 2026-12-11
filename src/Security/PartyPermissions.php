<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Security;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\SecuritySymfonyBundle\Catalogue\CataloguedPermission;
use ArchIM\SecuritySymfonyBundle\Catalogue\PermissionCatalogue;
use ArchIM\SecuritySymfonyBundle\User\SecuredResource;
use Ramsey\Uuid\Exception\InvalidUuidStringException;
use Symfony\Component\HttpFoundation\Request;

/**
 * Party's permissions, as its catalogue gives them to Access (ADR 0017), and the resource a grant of them can be
 * scoped to: one party (`party`, its id). A grant on a party allows what concerns that party only: reading it, its
 * addresses, capabilities and relationships, changing it; finding parties and registering one need the permission
 * everywhere.
 */
final class PartyPermissions implements PermissionCatalogue
{
    public const string MODULE = 'party';

    /** Read parties: their names, roles, registered identifiers, addresses, capabilities and relationships. */
    public const string VIEW = 'party.view';

    /** Register a party. */
    public const string REGISTER = 'party.register';

    /** Change a party: its roles, names of an organization, registered identifiers, addresses, capabilities, relationships. */
    public const string CHANGE = 'party.change';

    /** Change and erase a person's personal data. */
    public const string PERSONAL_DATA = 'party.personal_data';

    public const string RESOURCE_KIND = 'party';

    public function module(): string
    {
        return self::MODULE;
    }

    public function permissions(): array
    {
        return [
            new CataloguedPermission(self::VIEW, 'Read parties: names, roles, registered identifiers, addresses, capabilities and relationships', ['viewer', 'editor', 'administrator'], [self::RESOURCE_KIND]),
            new CataloguedPermission(self::REGISTER, 'Register parties', ['editor', 'administrator']),
            new CataloguedPermission(self::CHANGE, 'Change parties: roles, names of organizations, registered identifiers, addresses, capabilities and relationships', ['editor', 'administrator'], [self::RESOURCE_KIND]),
            new CataloguedPermission(self::PERSONAL_DATA, 'Change and erase the personal data of people', ['administrator'], [self::RESOURCE_KIND]),
        ];
    }

    /**
     * A party as a secured resource, under the id as Access grants on it (a UUID in lower case) whatever case the
     * caller wrote it in; an id that is no UUID is kept as written, matching no grant on one party, and the controller
     * then refuses it as malformed.
     */
    public static function party(string $partyId): SecuredResource
    {
        try {
            $partyId = (string) PartyId::ofString($partyId);
        } catch (InvalidUuidStringException) {
        }

        return new SecuredResource(self::RESOURCE_KIND, $partyId);
    }

    /**
     * The party a route's path names (`{partyId}`), as the subject of `#[IsGranted]`.
     *
     * @param array<string, mixed> $arguments the controller's arguments
     */
    public static function ofPath(array $arguments): SecuredResource
    {
        $partyId = $arguments['partyId'] ?? null;
        \assert(\is_string($partyId), 'A route of a party names it');

        return self::party($partyId);
    }

    /**
     * The party a query names (`?partyId=`), as the subject of `#[IsGranted]`; none when it names none, so that only a
     * grant everywhere allows the request, which the controller then refuses as malformed.
     *
     * @param array<string, mixed> $arguments
     */
    public static function ofQuery(array $arguments, Request $request): ?SecuredResource
    {
        $partyId = $request->query->get('partyId');

        return \is_string($partyId) && trim($partyId) !== '' ? self::party($partyId) : null;
    }
}
