Feature: Registered identifiers of a party
  A party is given a registered identifier or has it taken away; an identifier is the same when its type and value are.
  Both are safe to repeat.

  Background:
    Given the person "Ewa Nowak" is registered
    And the organization "Nowak i Synowie" is registered

  Scenario: A person is given a passport valid until a moment, kept in UTC
    When I send a "POST" request to "/party/v1/parties/{Ewa Nowak}/registered-identifiers" with body:
      """
      {"type": "PASSPORT", "value": "ZS0123456", "validFrom": "2021-06-01T00:00:00+02:00", "validTo": "2031-05-31T23:59:59+02:00"}
      """
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response body is:
      """
      {
        "partyId": "{Ewa Nowak}",
        "kind": "person",
        "firstName": "Ewa",
        "lastName": "Nowak",
        "names": [{"name": "Ewa Nowak", "use": "person", "validFrom": null, "validTo": null}],
        "roles": [],
        "registeredIdentifiers": [
          {"type": "PASSPORT", "value": "ZS0123456", "validFrom": "2021-05-31T22:00:00.000000+00:00", "validTo": "2031-05-31T21:59:59.000000+00:00"}
        ],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """

  Scenario: An identifier given twice is held once
    When I send a "POST" request to "/party/v1/parties/{Nowak i Synowie}/registered-identifiers" with body:
      """
      {"type": "VAT", "value": "PL5260250995"}
      """
    And I send a "POST" request to "/party/v1/parties/{Nowak i Synowie}/registered-identifiers" with body:
      """
      {"type": "VAT", "value": "PL5260250995"}
      """
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties?registeredIdentifier=PL5260250995"
    Then the parties found are "Nowak i Synowie"

  Scenario: An identifier is taken away
    Given the organization "Kowalski Sp. z o.o." is registered with:
      """
      {"name": "Kowalski Sp. z o.o.", "registeredIdentifiers": [{"type": "VAT", "value": "PL7740001454"}]}
      """
    When I send a "DELETE" request to "/party/v1/parties/{Kowalski Sp. z o.o.}/registered-identifiers/VAT/PL7740001454"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties?registeredIdentifier=PL7740001454"
    Then the parties found are "none"

  Scenario: Taking away an identifier the party does not hold changes nothing
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/registered-identifiers/PESEL/44051401359"
    Then the response status is 204

  Scenario: An identifier valid until before it is valid from is refused
    When I send a "POST" request to "/party/v1/parties/{Ewa Nowak}/registered-identifiers" with body:
      """
      {"type": "PASSPORT", "value": "ZS0123456", "validFrom": "2031-06-01T00:00:00+00:00", "validTo": "2021-05-31T00:00:00+00:00"}
      """
    Then the response is a 422 "invalid-value" problem saying "Validity.validTo must be greater than or equal to validFrom"

  Scenario: An identifier's value must not be blank
    When I send a "POST" request to "/party/v1/parties/{Ewa Nowak}/registered-identifiers" with body:
      """
      {"type": "TEXT", "value": "  "}
      """
    Then the response is a 422 "invalid-value" problem saying "A registered identifier's value must not be blank"

  Scenario: An identifier of a type Party does not know is not taken away
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/registered-identifiers/NIP/5260250995"
    Then the response is a 400 "malformed-request" problem saying "Unknown registered identifier type NIP; the types are PASSPORT, PESEL, TEXT, VAT"

  Scenario: A party that is not registered is given no identifier
    When I send a "POST" request to "/party/v1/parties/9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4/registered-identifiers" with body:
      """
      {"type": "VAT", "value": "PL5260250995"}
      """
    Then the response is a 404 "not-found" problem saying "Party 9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4 is not registered"
