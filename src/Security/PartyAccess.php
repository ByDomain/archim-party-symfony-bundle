<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Security;

use ArchIM\Party\PublishedLanguage\PartyId;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The checks of a permission that the request names no party for, made once the parties are known: a relationship
 * concerns the parties at its ends.
 */
final readonly class PartyAccess
{
    public function __construct(private AuthorizationCheckerInterface $authorization) {}

    /** The caller holds the permission on one of the parties at least (or everywhere). */
    public function denyUnlessOnAny(string $permission, PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            if ($this->authorization->isGranted($permission, PartyPermissions::party((string) $party))) {
                return;
            }
        }

        throw new AccessDeniedException();
    }

    /** The caller holds the permission on every one of the parties (or everywhere). */
    public function denyUnlessOnAll(string $permission, PartyId ...$parties): void
    {
        foreach ($parties as $party) {
            if (!$this->authorization->isGranted($permission, PartyPermissions::party((string) $party))) {
                throw new AccessDeniedException();
            }
        }
    }
}
