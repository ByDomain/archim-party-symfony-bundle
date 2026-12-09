<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\PartyRecord;
use Ecotone\Messaging\Scheduling\EcotoneClockInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The party a path names, and the moment a request is carried out at. */
final readonly class RegisteredParties
{
    public function __construct(
        private PartyQueriesGateway $queries,
        private EcotoneClockInterface $clock,
    ) {}

    /** A path naming no registered party, or not a party id at all, names nothing: `404`. */
    public function named(string $partyId): PartyRecord
    {
        try {
            $id = PartyId::ofString($partyId);
        } catch (\InvalidArgumentException) {
            throw self::notFound($partyId);
        }

        return $this->queries->party($id) ?? throw self::notFound($partyId);
    }

    /** Now, in UTC, from the kernel's clock. */
    public function now(): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($this->clock->now())->setTimezone(new \DateTimeZone('UTC'));
    }

    private static function notFound(string $partyId): NotFoundHttpException
    {
        return new NotFoundHttpException(\sprintf('Party %s is not registered', $partyId));
    }
}
