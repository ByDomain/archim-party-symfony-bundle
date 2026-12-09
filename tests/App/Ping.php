<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\App;

use Ecotone\Modelling\Attribute\CommandHandler;

/** The application's own Ecotone handler, next to Party's in the same kernel. */
final class Ping
{
    public const string ROUTING_KEY = 'app.ping';

    #[CommandHandler(self::ROUTING_KEY)]
    public function ping(string $who): string
    {
        return 'pong ' . $who;
    }
}
