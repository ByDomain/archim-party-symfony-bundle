<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\Party\ReadModel\FindPartiesByRegisteredIdentifier;
use ArchIM\Party\ReadModel\PartyKind;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\Party\ReadModel\SearchPartiesByName;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** `GET /party/v1/parties/{partyId}` and `GET /party/v1/parties`, from Party's read model. */
final readonly class PartiesController
{
    public const int DEFAULT_LIMIT = 50;
    public const int MAX_LIMIT = 100;

    public function __construct(
        private PartyQueriesGateway $queries,
        private RegisteredParties $parties,
    ) {}

    #[IsGranted(PartyPermissions::VIEW, subject: PartyPermissions::ofPath(...))]
    public function party(string $partyId): JsonResponse
    {
        return new JsonResponse(PartyJson::party($this->parties->named($partyId)));
    }

    #[IsGranted(PartyPermissions::VIEW)]
    public function search(Request $request): JsonResponse
    {
        JsonBody::ofQuery($request);
        $query = $request->query;
        $name = $query->get('name');
        $identifier = $query->get('registeredIdentifier');
        if (($name === null) === ($identifier === null)) {
            throw new MalformedRequest('Exactly one of name and registeredIdentifier is required');
        }
        if ($name !== null) {
            self::onlyWith(['registeredIdentifierType'], 'registeredIdentifier', $request);
            $kind = $query->get('kind');

            return new JsonResponse(PartyJson::parties($this->queries->searchByName(new SearchPartiesByName(
                (string) $name,
                $kind === null ? null : (PartyKind::tryFrom((string) $kind) ?? throw new MalformedRequest(\sprintf('Unknown kind %s; the kinds are person, organization', $kind))),
                limit: self::limit($query->get('limit')),
            ))));
        }
        self::onlyWith(['kind', 'limit'], 'name', $request);
        $type = $query->get('registeredIdentifierType');

        return new JsonResponse(PartyJson::parties($this->queries->findByRegisteredIdentifier(new FindPartiesByRegisteredIdentifier(
            (string) $identifier,
            $type === null ? null : PartyJson::registeredIdentifierType((string) $type),
        ))));
    }

    /** @param list<string> $parameters */
    private static function onlyWith(array $parameters, string $search, Request $request): void
    {
        foreach ($parameters as $parameter) {
            if ($request->query->has($parameter)) {
                throw new MalformedRequest(\sprintf('%s goes only with %s', $parameter, $search));
            }
        }
    }

    private static function limit(bool|float|int|string|null $limit): int
    {
        if ($limit === null) {
            return self::DEFAULT_LIMIT;
        }
        if (!\is_string($limit) || preg_match('/^[1-9][0-9]{0,2}$/', $limit) !== 1 || (int) $limit > self::MAX_LIMIT) {
            throw new MalformedRequest(\sprintf('limit must be a whole number from 1 to %d', self::MAX_LIMIT));
        }

        return (int) $limit;
    }
}
