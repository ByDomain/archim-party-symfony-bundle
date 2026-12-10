<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\Capability\OperatingScope\LocationScope;
use ArchIM\Party\Capability\OperatingScope\OperatingScope;
use ArchIM\Party\Capability\OperatingScope\ProductScope;
use ArchIM\Party\Capability\OperatingScope\ProtocolScope;
use ArchIM\Party\Capability\OperatingScope\QuantityPeriod;
use ArchIM\Party\Capability\OperatingScope\QuantityScope;
use ArchIM\Party\Capability\OperatingScope\ResourceScope;
use ArchIM\Party\Capability\OperatingScope\SkillLevelScope;
use ArchIM\Party\Capability\OperatingScope\TechnologyScope;
use ArchIM\Party\Capability\OperatingScope\TemporalProductScope;
use ArchIM\Party\Capability\OperatingScope\TemporalScope;
use ArchIM\Party\Capability\OperatingScope\TemporalTechnologyScope;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;

/**
 * A capability's operating scopes in the HTTP API: `{scopeType, data}`, as in Party's public events, except that the
 * validity of a temporal product or technology scope is a pair of moments (`null` for an open end), not Unix seconds.
 * Party keeps those moments in whole seconds, so a moment with a fraction of a second is not accepted.
 */
final class CapabilityScopes
{
    /** The scope types Party knows, a closed list in requests. */
    public const array TYPES = ['LOCATION', 'PRODUCT', 'PROTOCOL', 'QUANTITY', 'RESOURCE', 'SKILL_LEVEL', 'TECHNOLOGY', 'TEMPORAL', 'TEMPORAL_PRODUCT', 'TEMPORAL_TECHNOLOGY'];

    public static function of(JsonBody $scope): OperatingScope
    {
        $type = $scope->string('scopeType');
        $data = $scope->object('data');

        return match ($type) {
            'LOCATION' => new LocationScope($data->strings('locations')),
            'PRODUCT' => new ProductScope($data->strings('products')),
            'PROTOCOL' => new ProtocolScope($data->strings('protocols')),
            'RESOURCE' => new ResourceScope($data->strings('resources')),
            'TECHNOLOGY' => new TechnologyScope($data->strings('technologies')),
            'QUANTITY' => new QuantityScope($data->int('maxQuantity'), self::period($data->string('period'))),
            'SKILL_LEVEL' => new SkillLevelScope($data->string('level'), $data->int('rank')),
            'TEMPORAL' => new TemporalScope($data->ints('days'), $data->string('startTime'), $data->string('endTime')),
            'TEMPORAL_PRODUCT' => new TemporalProductScope($data->string('scopeId'), self::validity($data)),
            'TEMPORAL_TECHNOLOGY' => new TemporalTechnologyScope($data->string('techScopeId'), self::validity($data)),
            default => throw new MalformedRequest(\sprintf('Unknown scope type %s; the types are %s', $type, implode(', ', self::TYPES))),
        };
    }

    /** @return array{scopeType: string, data: array<string, mixed>} */
    public static function json(OperatingScope $scope): array
    {
        return [
            'scopeType' => $scope->scopeType(),
            'data' => match (true) {
                $scope instanceof LocationScope => ['locations' => $scope->locations],
                $scope instanceof ProductScope => ['products' => $scope->products],
                $scope instanceof ProtocolScope => ['protocols' => $scope->protocols],
                $scope instanceof ResourceScope => ['resources' => $scope->resources],
                $scope instanceof TechnologyScope => ['technologies' => $scope->technologies],
                $scope instanceof QuantityScope => ['maxQuantity' => $scope->maxQuantity, 'period' => $scope->period->value],
                $scope instanceof SkillLevelScope => ['level' => $scope->level, 'rank' => $scope->rank],
                $scope instanceof TemporalScope => ['days' => $scope->days, 'startTime' => $scope->startTime, 'endTime' => $scope->endTime],
                $scope instanceof TemporalProductScope => ['scopeId' => $scope->scopeId, ...self::validityJson($scope->validity)],
                $scope instanceof TemporalTechnologyScope => ['techScopeId' => $scope->techScopeId, ...self::validityJson($scope->validity)],
                default => throw new \LogicException(\sprintf('Party\'s HTTP API does not know the scope %s', $scope::class)),
            },
        ];
    }

    /** A period of a quantity is one of a closed list. */
    private static function period(string $period): QuantityPeriod
    {
        return QuantityPeriod::tryFrom($period) ?? throw new MalformedRequest(\sprintf(
            'Unknown period %s; the periods are %s',
            $period,
            implode(', ', array_map(static fn(QuantityPeriod $known): string => $known->value, QuantityPeriod::cases())),
        ));
    }

    private static function validity(JsonBody $data): Validity
    {
        $validFrom = $data->optionalMoment('validFrom');
        $validTo = $data->optionalMoment('validTo');
        foreach (['validFrom' => $validFrom, 'validTo' => $validTo] as $key => $moment) {
            if ($moment !== null && $moment->format('u') !== '000000') {
                throw new \InvalidArgumentException(\sprintf('The %s of a temporal scope is a whole second', $key));
            }
        }

        return Validity::between($validFrom, $validTo);
    }

    /**
     * A validity as its two moments, `null` for an open end.
     *
     * @return array{validFrom: ?string, validTo: ?string}
     */
    public static function validityJson(Validity $validity): array
    {
        $always = Validity::always();

        return [
            'validFrom' => HttpApi::optionalMoment($validity->validFrom == $always->validFrom ? null : $validity->validFrom),
            'validTo' => HttpApi::optionalMoment($validity->validTo == $always->validTo ? null : $validity->validTo),
        ];
    }
}
