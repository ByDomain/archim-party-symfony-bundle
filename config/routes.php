<?php

declare(strict_types=1);

use ArchIM\PartySymfonyBundle\Http\PartiesController;
use ArchIM\PartySymfonyBundle\Http\PartyRoutes;
use ArchIM\PartySymfonyBundle\Http\RegisteredIdentifiersController;
use ArchIM\PartySymfonyBundle\Http\RegistrationController;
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

    $api->add('register_person', '/persons')->controller([RegistrationController::class, 'person'])->methods(['POST']);
    $api->add('register_organization', '/organizations')->controller([RegistrationController::class, 'organization'])->methods(['POST']);
    $api->add('parties', '/parties')->controller([PartiesController::class, 'search'])->methods(['GET']);
    $api->add('party', '/parties/{partyId}')->controller([PartiesController::class, 'party'])->methods(['GET']);
    $api->add('add_role', '/parties/{partyId}/roles/{role}')->controller([RolesController::class, 'add'])->methods(['PUT']);
    $api->add('remove_role', '/parties/{partyId}/roles/{role}')->controller([RolesController::class, 'remove'])->methods(['DELETE']);
    $api->add('add_registered_identifier', '/parties/{partyId}/registered-identifiers')->controller([RegisteredIdentifiersController::class, 'add'])->methods(['POST']);
    $api->add('remove_registered_identifier', '/parties/{partyId}/registered-identifiers/{type}/{value}')
        ->controller([RegisteredIdentifiersController::class, 'remove'])
        ->methods(['DELETE'])
        ->requirements(['value' => '.+']);
};
