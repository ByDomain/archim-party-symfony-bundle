<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\Organization\OrganizationName;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\PublishedLanguage\Command\DefineOrganizationName;
use ArchIM\Party\PublishedLanguage\Command\InvalidateOrganizationName;
use ArchIM\Party\PublishedLanguage\OrganizationGateway;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyRecord;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;
use Assert\Assertion;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `PUT` and `DELETE /party/v1/parties/{partyId}/names/{use}`: an organization's name of one use (`general`,
 * `legalForm`), set or changed, or no longer valid from now on; it stays in the party's history with its `validTo`.
 * Only an organization has such names: for a person the path names nothing. Both are safe to repeat: Party records
 * nothing when the name already is as asked, or there is no valid name of the use to end.
 */
final readonly class OrganizationNamesController
{
    public function __construct(
        private OrganizationGateway $organizations,
        private RegisteredParties $parties,
    ) {}

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function define(string $partyId, string $use, Request $request): Response
    {
        $organization = $this->organization($partyId);
        $nameUse = self::use($use);
        $body = JsonBody::of($request);
        $name = $body->string('name');
        Assertion::notBlank(trim($name), 'name must not be blank');
        $validity = Validity::between($body->optionalMoment('validFrom'), $body->optionalMoment('validTo'));
        ConcurrentChange::retried(fn() => $this->organizations->setOrganizationName(new DefineOrganizationName($organization->partyId, OrganizationName::of($name, $nameUse, $validity), $this->parties->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function invalidate(string $partyId, string $use): Response
    {
        $organization = $this->organization($partyId);
        $now = $this->parties->now();
        ConcurrentChange::retried(fn() => $this->organizations->invalidateOrganizationName(new InvalidateOrganizationName($organization->partyId, self::use($use), $now, $now)));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /** A use is one of a closed list, the `OrganizationNameUse` enum of the definition: another cannot be read. */
    private static function use(string $use): OrganizationNameUse
    {
        return OrganizationNameUse::tryFrom($use) ?? throw new MalformedRequest(\sprintf(
            'Unknown name use %s; the uses are %s',
            $use,
            implode(', ', array_map(static fn(OrganizationNameUse $known): string => $known->value, OrganizationNameUse::cases())),
        ));
    }

    private function organization(string $partyId): PartyRecord
    {
        $party = $this->parties->named($partyId);
        if ($party->kind !== PartyKind::ORGANIZATION) {
            throw new NotFoundHttpException(\sprintf('Party %s is not an organization', $partyId));
        }

        return $party;
    }
}
