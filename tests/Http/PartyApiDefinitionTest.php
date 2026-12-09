<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Party\Roles\RoleNameRegistry;
use cebe\openapi\Reader;
use cebe\openapi\spec\Schema;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Party's OpenAPI definition (`party-contract`) closes its lists on what the module knows. */
final class PartyApiDefinitionTest extends TestCase
{
    #[Test]
    public function the_roles_of_the_definition_are_those_party_knows(): void
    {
        $role = Reader::readFromYamlFile(PartyContract::OPENAPI)->components?->schemas['Role'] ?? null;

        self::assertInstanceOf(Schema::class, $role);
        self::assertEqualsCanonicalizing(RoleNameRegistry::names(), $role->enum);
    }
}
