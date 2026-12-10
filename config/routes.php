<?php

declare(strict_types=1);

use ArchIM\PartySymfonyBundle\Http\AddressesController;
use ArchIM\PartySymfonyBundle\Http\CapabilitiesController;
use ArchIM\PartySymfonyBundle\Http\OrganizationNamesController;
use ArchIM\PartySymfonyBundle\Http\PartiesController;
use ArchIM\PartySymfonyBundle\Http\PartyRoutes;
use ArchIM\PartySymfonyBundle\Http\PersonalDataController;
use ArchIM\PartySymfonyBundle\Http\RegisteredIdentifiersController;
use ArchIM\PartySymfonyBundle\Http\RegistrationController;
use ArchIM\PartySymfonyBundle\Http\RelationshipsController;
use ArchIM\PartySymfonyBundle\Http\RolesController;
use ArchIM\RuntimeSymfonyBundle\Http\HttpApi;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/*
 * Party's HTTP API, v1 (`api/openapi.yaml` in archim/party-contract), imported by the application:
 *
 *     archim_party:
 *         resource: '@ArchIMPartyBundle/config/routes.php'
 */
return static function (RoutingConfigurator $routes): void {
    $api = $routes->collection('archim_party_')->prefix(PartyRoutes::PREFIX)->defaults(HttpApi::DEFAULTS);

    $api->add('parties', '/parties')->controller([PartiesController::class, 'search'])->methods(['GET']);
    $api->add('party', '/parties/{partyId}')->controller([PartiesController::class, 'party'])->methods(['GET']);
    $api->add('register', '/parties/{partyId}')->controller([RegistrationController::class, 'register'])->methods(['PUT']);
    $api->add('add_role', '/parties/{partyId}/roles/{role}')->controller([RolesController::class, 'add'])->methods(['PUT']);
    $api->add('remove_role', '/parties/{partyId}/roles/{role}')->controller([RolesController::class, 'remove'])->methods(['DELETE']);
    $api->add('update_personal_data', '/parties/{partyId}/personal-data')->controller([PersonalDataController::class, 'update'])->methods(['PUT']);
    $api->add('erase_personal_data', '/parties/{partyId}/personal-data')->controller([PersonalDataController::class, 'erase'])->methods(['DELETE']);
    $api->add('define_organization_name', '/parties/{partyId}/names/{use}')->controller([OrganizationNamesController::class, 'define'])->methods(['PUT']);
    $api->add('invalidate_organization_name', '/parties/{partyId}/names/{use}')->controller([OrganizationNamesController::class, 'invalidate'])->methods(['DELETE']);
    $api->add('addresses', '/parties/{partyId}/addresses')->controller([AddressesController::class, 'list'])->methods(['GET']);
    $api->add('define_address', '/parties/{partyId}/addresses/{addressId}')->controller([AddressesController::class, 'define'])->methods(['PUT']);
    $api->add('remove_address', '/parties/{partyId}/addresses/{addressId}')->controller([AddressesController::class, 'remove'])->methods(['DELETE']);
    $api->add('capabilities', '/parties/{partyId}/capabilities')->controller([CapabilitiesController::class, 'list'])->methods(['GET']);
    $api->add('capability', '/parties/{partyId}/capabilities/{capabilityId}')->controller([CapabilitiesController::class, 'capability'])->methods(['GET']);
    $api->add('add_capability', '/parties/{partyId}/capabilities/{capabilityId}')->controller([CapabilitiesController::class, 'add'])->methods(['PUT']);
    $api->add('end_capability', '/parties/{partyId}/capabilities/{capabilityId}')->controller([CapabilitiesController::class, 'end'])->methods(['DELETE']);
    $api->add('relationships', '/relationships')->controller([RelationshipsController::class, 'find'])->methods(['GET']);
    $api->add('relationship', '/relationships/{relationshipId}')->controller([RelationshipsController::class, 'relationship'])->methods(['GET']);
    $api->add('add_relationship', '/relationships/{relationshipId}')->controller([RelationshipsController::class, 'add'])->methods(['PUT']);
    $api->add('end_relationship', '/relationships/{relationshipId}')->controller([RelationshipsController::class, 'end'])->methods(['DELETE']);
    $api->add('add_registered_identifier', '/parties/{partyId}/registered-identifiers')->controller([RegisteredIdentifiersController::class, 'add'])->methods(['POST']);
    $api->add('remove_registered_identifier', '/parties/{partyId}/registered-identifiers/{type}/{value}')
        ->controller([RegisteredIdentifiersController::class, 'remove'])
        ->methods(['DELETE'])
        ->requirements(['value' => '.+']);
};
