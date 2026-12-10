<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\App;

use ArchIM\Party\Capability\Capability;
use ArchIM\Party\Capability\CapabilityDefiningPolicy\CapabilityDefiningPolicy;

/**
 * Allows every capability, and the first time it is asked runs what a test set to happen meanwhile: another request
 * adding a capability of the same party, between this addition loading the party's capabilities and storing it.
 */
final class CapabilityAddedMeanwhile implements CapabilityDefiningPolicy
{
    /** @var (\Closure(): void)|null */
    public static ?\Closure $meanwhile = null;

    public function isCapabilityAdditionAllowedFor(array $capabilities, Capability $capability): bool
    {
        $meanwhile = self::$meanwhile;
        self::$meanwhile = null;
        $meanwhile?->__invoke();

        return true;
    }
}
