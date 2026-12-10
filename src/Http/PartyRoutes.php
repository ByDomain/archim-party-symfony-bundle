<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

/** Names of the routes of Party's HTTP API, defined in `config/routes.php`. */
final class PartyRoutes
{
    public const string PREFIX = '/party/v1';
    public const string PARTY = 'archim_party_party';
    public const string RELATIONSHIP = 'archim_party_relationship';
    public const string CAPABILITY = 'archim_party_capability';
}
