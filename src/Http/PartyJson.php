<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\ReadModel\PartyName;
use ArchIM\Party\ReadModel\PartyRecord;
use ArchIM\Party\ReadModel\PartySummary;
use ArchIM\Party\ReadModel\RegisteredIdentifierRecord;
use ArchIM\Party\RegisteredIdentifier\PassportNumber;
use ArchIM\Party\RegisteredIdentifier\Pesel;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifier;
use ArchIM\Party\RegisteredIdentifier\RegisteredIdentifierType;
use ArchIM\Party\RegisteredIdentifier\TaxNumber;
use ArchIM\Party\RegisteredIdentifier\TextualRegisteredIdentifier;
use ArchIM\Party\Roles\Role;
use ArchIM\Party\Roles\RoleNameRegistry;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;
use Assert\Assertion;
use Symfony\Component\HttpFoundation\Request;

/**
 * Party's published shapes in its HTTP API (`api/openapi.yaml` in `archim/party-contract`), mapped by hand both ways:
 * what Party answers is built from its read DTOs field by field, so that nothing reaches a response by accident.
 */
final class PartyJson
{
    /** @return array<string, mixed> */
    public static function party(PartyRecord $party): array
    {
        return [
            'partyId' => (string) $party->partyId,
            'kind' => $party->kind->value,
            'firstName' => $party->firstName,
            'lastName' => $party->lastName,
            'names' => array_map(static fn(PartyName $name): array => [
                'name' => $name->name,
                'use' => $name->use,
                'validFrom' => HttpApi::optionalMoment($name->validFrom),
                'validTo' => HttpApi::optionalMoment($name->validTo),
            ], $party->names),
            'roles' => $party->roles,
            'registeredIdentifiers' => array_map(static fn(RegisteredIdentifierRecord $identifier): array => [
                'type' => $identifier->type,
                'value' => $identifier->value,
                'validFrom' => HttpApi::optionalMoment($identifier->validFrom),
                'validTo' => HttpApi::optionalMoment($identifier->validTo),
            ], $party->registeredIdentifiers),
            'registeredAt' => HttpApi::moment($party->registeredAt),
        ];
    }

    /**
     * @param list<PartySummary> $parties
     *
     * @return array{parties: list<array<string, mixed>>}
     */
    public static function parties(array $parties): array
    {
        return ['parties' => array_map(static fn(PartySummary $party): array => [
            'partyId' => (string) $party->partyId,
            'kind' => $party->kind->value,
            'name' => $party->name,
            'roles' => $party->roles,
        ], $parties)];
    }

    /** The query parameters of a request, each a single value, read like the fields of a body. */
    public static function query(Request $request): JsonBody
    {
        foreach ($request->query->all() as $parameter => $value) {
            if (!\is_string($value)) {
                throw new MalformedRequest(\sprintf('%s must be a single value', $parameter));
            }
        }

        /** @var array<string, string> $parameters */
        $parameters = $request->query->all();

        return JsonBody::fromFields($parameters);
    }

    /**
     * @param list<string> $names
     *
     * @return list<Role>
     */
    public static function roles(array $names): array
    {
        return array_map(self::role(...), $names);
    }

    /** A role is one of a closed list, the `Role` enum of the definition: another name cannot be read. */
    public static function role(string $name): Role
    {
        if (!\in_array($name, RoleNameRegistry::names(), true)) {
            throw new MalformedRequest(\sprintf('Unknown role %s; the roles are %s', $name, implode(', ', RoleNameRegistry::names())));
        }

        return Role::of($name);
    }

    /** @return list<RegisteredIdentifier> */
    public static function registeredIdentifiers(JsonBody $body): array
    {
        return array_map(self::registeredIdentifier(...), $body->objects('registeredIdentifiers'));
    }

    /** A passport and a textual identifier keep their validity; a PESEL and a VAT number are valid always. */
    public static function registeredIdentifier(JsonBody $identifier): RegisteredIdentifier
    {
        $type = self::registeredIdentifierType($identifier->string('type'));
        $value = $identifier->string('value');
        $validity = Validity::between($identifier->optionalMoment('validFrom'), $identifier->optionalMoment('validTo'));
        Assertion::notBlank(trim($value), 'A registered identifier\'s value must not be blank');

        return match ($type) {
            RegisteredIdentifierType::PASSPORT => new PassportNumber($value, $validity),
            RegisteredIdentifierType::PESEL => new Pesel($value),
            RegisteredIdentifierType::VAT => new TaxNumber($value),
            RegisteredIdentifierType::TEXT => new TextualRegisteredIdentifier($value, $validity),
        };
    }

    public static function registeredIdentifierType(string $type): RegisteredIdentifierType
    {
        return RegisteredIdentifierType::tryFrom($type) ?? throw new MalformedRequest(\sprintf(
            'Unknown registered identifier type %s; the types are %s',
            $type,
            implode(', ', array_map(static fn(RegisteredIdentifierType $known): string => $known->value, RegisteredIdentifierType::cases())),
        ));
    }
}
