<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Http;

use ArchIM\GlobalLocationNumber;
use ArchIM\Party\Address\Address;
use ArchIM\Party\Address\AddressType;
use ArchIM\Party\Address\AddressUseType;
use ArchIM\Party\Address\EmailAddress;
use ArchIM\Party\Address\EmailAddressDetails;
use ArchIM\Party\Address\GeoAddress;
use ArchIM\Party\Address\GeoAddressDetails;
use ArchIM\Party\Address\GLNAddress;
use ArchIM\Party\Address\GLNAddressDetails;
use ArchIM\Party\PublishedLanguage\AddressesGateway;
use ArchIM\Party\PublishedLanguage\AddressId;
use ArchIM\Party\PublishedLanguage\Command\DefineAddress;
use ArchIM\Party\PublishedLanguage\Command\RemoveAddress;
use ArchIM\Party\PublishedLanguage\PartyId;
use ArchIM\Party\ReadModel\AddressRecord;
use ArchIM\Party\ReadModel\FindAddresses;
use ArchIM\Party\ReadModel\PartyQueriesGateway;
use ArchIM\PartySymfonyBundle\Security\PartyPermissions;
use ArchIM\RuntimeSymfonyBundle\Http\ConcurrentChange;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use ArchIM\RuntimeSymfonyBundle\Http\JsonBody;
use ArchIM\RuntimeSymfonyBundle\Http\MalformedRequest;
use ArchIM\Validity;
use ArchIM\ZipCode;
use Assert\Assertion;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * `/party/v1/parties/{partyId}/addresses`: a party's addresses, each under an id its client chooses. `PUT
 * …/{addressId}` defines the address or changes it to what the request carries, `DELETE` removes it; both are safe to
 * repeat. `GET` lists every address the party has, or those valid at a moment, of a type, for a use.
 */
final readonly class AddressesController
{
    public function __construct(
        private AddressesGateway $addresses,
        private PartyQueriesGateway $queries,
        private RegisteredParties $parties,
    ) {}

    #[IsGranted(PartyPermissions::VIEW, subject: PartyPermissions::ofPath(...))]
    public function list(string $partyId, Request $request): Response
    {
        $party = $this->parties->named($partyId);
        $query = JsonBody::ofQuery($request);
        $type = $query->optionalString('type');
        $useType = $query->optionalString('useType');
        $found = $this->queries->addresses(new FindAddresses(
            $party->partyId,
            $type === null ? null : self::type($type),
            $useType === null ? null : self::useType($useType),
            $query->optionalMoment('validAt'),
        ));

        return new JsonResponse(['addresses' => array_map(self::address(...), $found)]);
    }

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function define(string $partyId, string $addressId, Request $request): Response
    {
        $party = $this->parties->named($partyId)->partyId;
        $id = self::addressId($addressId, static fn(): MalformedRequest => new MalformedRequest(\sprintf('An address id is a UUID, not %s', $addressId)));
        $body = JsonBody::of($request);
        $type = self::type($body->string('type'));
        $useTypes = array_map(self::useType(...), $body->strings('useTypes'));
        if (\count(array_unique($useTypes, \SORT_REGULAR)) !== \count($useTypes)) {
            throw new MalformedRequest('useTypes must not repeat a use');
        }
        $validity = Validity::between($body->optionalMoment('validFrom'), $body->optionalMoment('validTo'));
        $address = self::of($type, $id, $party, $body->object('details'), $useTypes, $validity);

        ConcurrentChange::retried(fn() => $this->addresses->defineAddress(new DefineAddress($party, $address, $this->parties->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    #[IsGranted(PartyPermissions::CHANGE, subject: PartyPermissions::ofPath(...))]
    public function remove(string $partyId, string $addressId): Response
    {
        $party = $this->parties->named($partyId)->partyId;
        $id = self::addressId($addressId, static fn(): NotFoundHttpException => new NotFoundHttpException(\sprintf('Party %s has no address %s', $partyId, $addressId)));
        ConcurrentChange::retried(fn() => $this->addresses->removeAddress(new RemoveAddress($party, $id, $this->parties->now())));

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @param list<AddressUseType> $useTypes
     */
    private static function of(AddressType $type, AddressId $id, PartyId $party, JsonBody $details, array $useTypes, Validity $validity): Address
    {
        return match ($type) {
            AddressType::EMAIL => new EmailAddress($id, $party, EmailAddressDetails::of($details->string('email')), $useTypes, $validity),
            AddressType::GLN => new GLNAddress($id, $party, GLNAddressDetails::of(new GlobalLocationNumber($details->string('gln'))), $useTypes, $validity),
            AddressType::GEO => new GeoAddress($id, $party, self::geo($details), $useTypes, $validity),
        };
    }

    /** A geo address names its place, street, building, city, zip code and country; the flat is optional. */
    private static function geo(JsonBody $details): GeoAddressDetails
    {
        $fields = [];
        foreach (['name', 'street', 'building', 'city', 'zip', 'country'] as $field) {
            $fields[$field] = $details->string($field);
            Assertion::notBlank(trim($fields[$field]), \sprintf('details.%s must not be blank', $field));
        }

        return GeoAddressDetails::from($fields['name'], $fields['street'], $fields['building'], $details->optionalString('flat') ?? '', $fields['city'], ZipCode::of($fields['zip']), $fields['country']);
    }

    /** @return array<string, mixed> */
    private static function address(AddressRecord $address): array
    {
        return [
            'addressId' => (string) $address->addressId,
            'type' => $address->type->value,
            'useTypes' => array_map(static fn(AddressUseType $use): string => $use->value, $address->useTypes),
            'details' => $address->details,
            'validFrom' => HttpApi::optionalMoment($address->validFrom),
            'validTo' => HttpApi::optionalMoment($address->validTo),
        ];
    }

    /** @param \Closure(): \Throwable $otherwise */
    private static function addressId(string $addressId, \Closure $otherwise): AddressId
    {
        try {
            return AddressId::ofString($addressId);
        } catch (\InvalidArgumentException) {
            throw $otherwise();
        }
    }

    /** A type of address is one of a closed list, the `AddressType` enum of the definition. */
    private static function type(string $type): AddressType
    {
        return AddressType::tryFrom($type) ?? throw new MalformedRequest(\sprintf(
            'Unknown address type %s; the types are %s',
            $type,
            implode(', ', array_map(static fn(AddressType $known): string => $known->value, AddressType::cases())),
        ));
    }

    /** A use of an address is one of a closed list, the `AddressUseType` enum of the definition. */
    private static function useType(string $useType): AddressUseType
    {
        return AddressUseType::tryFrom($useType) ?? throw new MalformedRequest(\sprintf(
            'Unknown address use %s; the uses are %s',
            $useType,
            implode(', ', array_map(static fn(AddressUseType $known): string => $known->value, AddressUseType::cases())),
        ));
    }
}
