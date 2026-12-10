<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Contract\Party\PartyContract;
use ArchIM\Party\Address\AddressType;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\Capability\OperatingScope\OperatingScope;
use ArchIM\Party\Capability\OperatingScope\QuantityPeriod;
use ArchIM\Party\Organization\OrganizationNameUse;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ArchIM\Party\Roles\RoleNameRegistry;
use cebe\openapi\Reader;
use cebe\openapi\spec\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /** @return iterable<string, array{string, list<string>}> */
    public static function closedLists(): iterable
    {
        $values = static fn(array $cases): array => array_map(static fn(\BackedEnum $case): string => (string) $case->value, $cases);
        yield 'the types of address' => ['AddressType', $values(AddressType::cases())];
        yield 'the uses of address' => ['AddressUseType', $values(AddressUseType::cases())];
        yield 'the uses of an organization name' => ['OrganizationNameUse', $values(OrganizationNameUse::cases())];
        yield 'the types of registered identifier' => ['RegisteredIdentifierType', $values(RegisteredIdentifierType::cases())];
        yield 'the periods of a quantity scope' => ['QuantityPeriod', $values(QuantityPeriod::cases())];
        yield 'the types of operating scope' => ['ScopeType', CapabilityScopes::TYPES];
    }

    /** The HTTP API reads every operating scope Party's model has, and no other. */
    #[Test]
    public function the_scope_types_read_are_those_of_party_s_model(): void
    {
        $known = [];
        foreach (glob(\dirname(new \ReflectionClass(OperatingScope::class)->getFileName() ?: '') . '/*.php') ?: [] as $file) {
            $class = new \ReflectionClass('ArchIM\\Party\\Capability\\OperatingScope\\' . basename($file, '.php'));
            if ($class->isInstantiable() && $class->implementsInterface(OperatingScope::class)) {
                $scope = $class->newInstanceWithoutConstructor();
                \assert($scope instanceof OperatingScope);
                $known[] = $scope->scopeType();
            }
        }

        self::assertCount(10, $known);
        self::assertEqualsCanonicalizing($known, CapabilityScopes::TYPES);
    }

    /** @param list<string> $known */
    #[Test]
    #[DataProvider('closedLists')]
    public function a_closed_list_of_the_definition_is_what_party_knows(string $schema, array $known): void
    {
        $list = Reader::readFromYamlFile(PartyContract::OPENAPI)->components?->schemas[$schema] ?? null;

        self::assertInstanceOf(Schema::class, $list);
        self::assertEqualsCanonicalizing($known, $list->enum);
    }
}
