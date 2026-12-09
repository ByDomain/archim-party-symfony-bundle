Feature: Registering parties
  Party registers people and organizations under the ids their clients choose, and answers with the party as it is
  registered. A registration is safe to repeat: the same data gets the party as it is, other data is a conflict (409)
  and the party is not changed. A request Party cannot read is malformed (400); a value it does not accept is invalid
  (422). Either way nobody is registered.

  Scenario: A person is registered with roles and registered identifiers
    When I register "Ewa Nowak" with:
      """
      {
        "kind": "person",
        "firstName": "Ewa",
        "lastName": "Nowak",
        "roles": ["client"],
        "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}]
      }
      """
    Then the response status is 201
    And the response header "Location" is "/party/v1/parties/{Ewa Nowak}"
    And the response body is:
      """
      {
        "partyId": "{Ewa Nowak}",
        "kind": "person",
        "firstName": "Ewa",
        "lastName": "Nowak",
        "names": [{"name": "Ewa Nowak", "use": "person", "validFrom": null, "validTo": null}],
        "roles": ["client"],
        "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359", "validFrom": null, "validTo": null}],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """

  Scenario: An organization is registered with roles and registered identifiers
    When I register "Nowak i Synowie" with:
      """
      {
        "kind": "organization",
        "name": "Nowak i Synowie",
        "roles": ["client", "head-office"],
        "registeredIdentifiers": [{"type": "VAT", "value": "PL5260250995"}]
      }
      """
    Then the response status is 201
    And the response header "Location" is "/party/v1/parties/{Nowak i Synowie}"
    And the response body is:
      """
      {
        "partyId": "{Nowak i Synowie}",
        "kind": "organization",
        "firstName": null,
        "lastName": null,
        "names": [{"name": "Nowak i Synowie", "use": "general", "validFrom": null, "validTo": null}],
        "roles": ["client", "head-office"],
        "registeredIdentifiers": [{"type": "VAT", "value": "PL5260250995", "validFrom": null, "validTo": null}],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """

  Scenario: A person is registered with nothing but a name
    When I register "Jan Kowalski" with:
      """
      {"kind": "person", "firstName": "Jan", "lastName": "Kowalski"}
      """
    Then the response status is 201
    And the response body is:
      """
      {
        "partyId": "{Jan Kowalski}",
        "kind": "person",
        "firstName": "Jan",
        "lastName": "Kowalski",
        "names": [{"name": "Jan Kowalski", "use": "person", "validFrom": null, "validTo": null}],
        "roles": [],
        "registeredIdentifiers": [],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """

  Scenario: Registering the same party again answers it as it is
    Given the person "Ewa Nowak" is registered with:
      """
      {"firstName": "Ewa", "lastName": "Nowak", "roles": ["client"], "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}]}
      """
    And I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/roles/active"
    When I register "Ewa Nowak" with:
      """
      {"kind": "person", "firstName": "Ewa", "lastName": "Nowak", "roles": ["client"], "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}]}
      """
    Then the response status is 200
    And the response body is:
      """
      {
        "partyId": "{Ewa Nowak}",
        "kind": "person",
        "firstName": "Ewa",
        "lastName": "Nowak",
        "names": [{"name": "Ewa Nowak", "use": "person", "validFrom": null, "validTo": null}],
        "roles": ["client", "active"],
        "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359", "validFrom": null, "validTo": null}],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """

  Scenario: An organization registered again under its general name is answered as it is
    Given the organization "Nowak i Synowie" is registered
    When I register "Nowak i Synowie" with:
      """
      {"kind": "organization", "name": "Nowak i Synowie"}
      """
    Then the response status is 200

  Scenario Outline: Registering an id already taken with other data is a conflict
    Given the person "Ewa Nowak" is registered with:
      """
      {"firstName": "Ewa", "lastName": "Nowak", "roles": ["client"], "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}]}
      """
    When I register "Ewa Nowak" with:
      """
      <registration>
      """
    Then the response is a 409 "conflict" problem saying "Party {Ewa Nowak} is already registered with other data"
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response body is:
      """
      {
        "partyId": "{Ewa Nowak}",
        "kind": "person",
        "firstName": "Ewa",
        "lastName": "Nowak",
        "names": [{"name": "Ewa Nowak", "use": "person", "validFrom": null, "validTo": null}],
        "roles": ["client"],
        "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359", "validFrom": null, "validTo": null}],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """

    Examples:
      | registration                                                                                                              |
      | {"kind": "organization", "name": "Ewa Nowak"}                                                                             |
      | {"kind": "person", "firstName": "Ewa", "lastName": "Kowalska"}                                                            |
      | {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}                                                              |
      | {"kind": "person", "firstName": "Ewa", "lastName": "Nowak", "roles": ["suspended"]}                                       |
      | {"kind": "person", "firstName": "Ewa", "lastName": "Nowak", "registeredIdentifiers": [{"type": "PESEL", "value": "02070803628"}]} |
      | {"kind": "person", "firstName": "Ewa", "lastName": "Nowak", "registeredIdentifiers": [{"type": "TEXT", "value": "44051401359"}]}  |

  Scenario: A person is compared on the first and the last name, not on the full name
    Given the person "Anna Maria Nowak" is registered with:
      """
      {"firstName": "Anna Maria", "lastName": "Nowak"}
      """
    When I register "Anna Maria Nowak" with:
      """
      {"kind": "person", "firstName": "Anna", "lastName": "Maria Nowak"}
      """
    Then the response is a 409 "conflict" problem saying "Party {Anna Maria Nowak} is already registered with other data"

  Scenario: An organization registered again under another name is a conflict
    Given the organization "Nowak i Synowie" is registered
    When I register "Nowak i Synowie" with:
      """
      {"kind": "organization", "name": "Kowalski i Wspólnicy"}
      """
    Then the response is a 409 "conflict" problem saying "Party {Nowak i Synowie} is already registered with other data"

  Scenario: The party's address is the canonical form of its id
    When I send a "PUT" request to "/party/v1/parties/9B2C1D0E-3F4A-4B5C-8D6E-7F8091A2B3C4" with body:
      """
      {"kind": "person", "firstName": "Ewa", "lastName": "Nowak"}
      """
    Then the response status is 201
    And the response header "Location" is "/party/v1/parties/9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4"

  Scenario: A party id is a UUID
    When I send a "PUT" request to "/party/v1/parties/ewa-nowak" with body:
      """
      {"kind": "person", "firstName": "Ewa", "lastName": "Nowak"}
      """
    Then the response is a 400 "malformed-request" problem saying "A party id is a UUID, not ewa-nowak"

  Scenario: A kind Party does not know cannot be read
    When I register "Ewa Nowak" with:
      """
      {"kind": "robot", "firstName": "Ewa", "lastName": "Nowak"}
      """
    Then the response is a 400 "malformed-request" problem saying "Unknown kind robot; the kinds are person, organization"

  Scenario: A registration needs a kind
    When I register "Ewa Nowak" with:
      """
      {"firstName": "Ewa", "lastName": "Nowak"}
      """
    Then the response is a 400 "malformed-request" problem saying "kind is required"

  Scenario: A person with a role Party does not know is not registered
    When I register "Ewa Nowak" with:
      """
      {"kind": "person", "firstName": "Ewa", "lastName": "Nowak", "roles": ["owner"]}
      """
    Then the response is a 400 "malformed-request" problem saying "Unknown role owner; the roles are active, client, head-office, removed, subsidiary, suspended, test-company"
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response is a 404 "not-found" problem saying "Party {Ewa Nowak} is not registered"

  Scenario: A person without a last name cannot be read
    When I register "Ewa Nowak" with:
      """
      {"kind": "person", "firstName": "Ewa"}
      """
    Then the response is a 400 "malformed-request" problem saying "lastName is required"

  Scenario: A blank name is not a name
    When I register "Ewa Nowak" with:
      """
      {"kind": "person", "firstName": " ", "lastName": "Nowak"}
      """
    Then the response is a 422 "invalid-value" problem saying "firstName must not be blank"

  Scenario: An organization needs a name
    When I register "Nowak i Synowie" with:
      """
      {"kind": "organization", "roles": ["client"]}
      """
    Then the response is a 400 "malformed-request" problem saying "name is required"

  Scenario: A body that is not JSON cannot be read
    When I register "Nowak i Synowie" with:
      """
      name=Nowak i Synowie
      """
    Then the response is a 400 "malformed-request" problem saying "The body is not JSON: Syntax error"

  Scenario: A registered identifier of a type Party does not know cannot be read
    When I register "Ewa Nowak" with:
      """
      {"kind": "person", "firstName": "Ewa", "lastName": "Nowak", "registeredIdentifiers": [{"type": "NIP", "value": "5260250995"}]}
      """
    Then the response is a 400 "malformed-request" problem saying "Unknown registered identifier type NIP; the types are PASSPORT, PESEL, TEXT, VAT"
