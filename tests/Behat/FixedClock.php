<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Behat;

use Psr\Clock\ClockInterface;

/** The kernel's clock in the scenarios: every request is carried out at `NOW`. */
final class FixedClock implements ClockInterface
{
    public const string NOW = '2026-12-01T10:00:00.000000+00:00';

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::NOW);
    }
}
