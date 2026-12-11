<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\Person\PersonalData;
use ArchIM\Party\PublishedLanguage\Command\ErasePersonalData;
use ArchIM\Party\PublishedLanguage\Command\UpdatePersonalData;
use ArchIM\Party\PublishedLanguage\PersonGateway;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyRecord;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use Assert\Assertion;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `PUT` and `DELETE /party/v1/parties/{partyId}/personal-data`: a person's first and last name, changed or erased. Only
 * a person has personal data: for an organization the path names nothing. Both are safe to repeat; an erasure is
 * recorded every time, so a repeated one forgets the person's key again.
 */
final readonly class PersonalDataController
{
    public function __construct(
        private PersonGateway $persons,
        private RegisteredParties $parties,
    ) {}

    #[IsGranted(PartyPermissions::PERSONAL_DATA, subject: PartyPermissions::ofPath(...))]
    public function update(string $partyId, Request $request): Response
    {
        $person = $this->person($partyId);
        $body = JsonBody::of($request);
        $firstName = $body->string('firstName');
        $lastName = $body->string('lastName');
        Assertion::notBlank(trim($firstName), 'firstName must not be blank');
        Assertion::notBlank(trim($lastName), 'lastName must not be blank');
        ConcurrentChange::retried(fn() => $this->persons->updatePersonalData(new UpdatePersonalData($person->partyId, new PersonalData($firstName, $lastName), $this->parties->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(PartyPermissions::PERSONAL_DATA, subject: PartyPermissions::ofPath(...))]
    public function erase(string $partyId): Response
    {
        $person = $this->person($partyId);
        ConcurrentChange::retried(fn() => $this->persons->erasePersonalData(new ErasePersonalData($person->partyId, $this->parties->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function person(string $partyId): PartyRecord
    {
        $party = $this->parties->named($partyId);
        if ($party->kind !== PartyKind::PERSON) {
            throw new NotFoundHttpException(\sprintf('Party %s is not a person', $partyId));
        }

        return $party;
    }
}
