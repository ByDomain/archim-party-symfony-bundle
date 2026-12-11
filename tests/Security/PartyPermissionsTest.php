<?php

declare(strict_types=1);

namespace ArchIM\PartySymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\User\SecuredResource;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class PartyPermissionsTest extends TestCase
{
    #[Test]
    public function a_party_is_secured_under_the_id_access_grants_on_whatever_case_it_is_written_in(): void
    {
        $expected = new SecuredResource('party', '0b1d9e3c-6f4a-4c8e-9d2b-7a5e1f3c8b60');

        self::assertEquals($expected, PartyPermissions::ofPath(['partyId' => '0B1D9E3C-6F4A-4C8E-9D2B-7A5E1F3C8B60']));
        self::assertEquals($expected, PartyPermissions::ofQuery([], new Request(['partyId' => '0B1D9E3C-6F4A-4C8E-9D2B-7A5E1F3C8B60'])));
        self::assertEquals($expected, PartyPermissions::party('0b1d9e3c-6f4a-4c8e-9d2b-7a5e1f3c8b60'));
    }

    #[Test]
    public function an_id_that_is_no_uuid_is_kept_as_written_and_matches_no_grant_on_one_party(): void
    {
        self::assertEquals(new SecuredResource('party', 'Not-A-Party'), PartyPermissions::ofPath(['partyId' => 'Not-A-Party']));
    }

    #[Test]
    public function a_query_naming_no_party_asks_for_the_permission_everywhere(): void
    {
        self::assertNull(PartyPermissions::ofQuery([], new Request(['partyId' => ' '])));
        self::assertNull(PartyPermissions::ofQuery([], new Request()));
    }
}
