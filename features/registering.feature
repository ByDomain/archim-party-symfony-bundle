Feature: Registering parties
  Party registers people and organizations, chooses their ids and answers with the party as it is registered.
  A request Party cannot read is malformed (400); a value it does not accept is invalid (422). Either way nobody is
  registered.

  Scenario: A person is registered with roles and registered identifiers
    When I register the person "Ewa Nowak" with:
      """
      {
        "firstName": "Ewa",
        "lastName": "Nowak",
        "roles": ["client"],
        "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}]
      }
      """
    Then the response header "Location" is "/party/v1/parties/{Ewa Nowak}"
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
    When I register the organization "Nowak i Synowie" with:
      """
      {
        "name": "Nowak i Synowie",
        "roles": ["client", "head-office"],
        "registeredIdentifiers": [{"type": "VAT", "value": "PL5260250995"}]
      }
      """
    Then the response header "Location" is "/party/v1/parties/{Nowak i Synowie}"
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
    When I register the person "Jan Kowalski" with:
      """
      {"firstName": "Jan", "lastName": "Kowalski"}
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

  Scenario: A person with a role Party does not know is not registered
    When I send a "POST" request to "/party/v1/persons" with body:
      """
      {"firstName": "Ewa", "lastName": "Nowak", "roles": ["owner"]}
      """
    Then the response is a 400 "malformed-request" problem saying "Unknown role owner; the roles are active, client, head-office, removed, subsidiary, suspended, test-company"
    When I send a "GET" request to "/party/v1/parties?name=Nowak"
    Then the parties found are "none"

  Scenario: A person without a last name cannot be read
    When I send a "POST" request to "/party/v1/persons" with body:
      """
      {"firstName": "Ewa"}
      """
    Then the response is a 400 "malformed-request" problem saying "lastName is required"

  Scenario: A blank name is not a name
    When I send a "POST" request to "/party/v1/persons" with body:
      """
      {"firstName": " ", "lastName": "Nowak"}
      """
    Then the response is a 422 "invalid-value" problem saying "firstName must not be blank"

  Scenario: An organization needs a name
    When I send a "POST" request to "/party/v1/organizations" with body:
      """
      {"roles": ["client"]}
      """
    Then the response is a 400 "malformed-request" problem saying "name is required"

  Scenario: A body that is not JSON cannot be read
    When I send a "POST" request to "/party/v1/organizations" with body:
      """
      name=Nowak i Synowie
      """
    Then the response is a 400 "malformed-request" problem saying "The body is not JSON: Syntax error"

  Scenario: A registered identifier of a type Party does not know cannot be read
    When I send a "POST" request to "/party/v1/persons" with body:
      """
      {"firstName": "Ewa", "lastName": "Nowak", "registeredIdentifiers": [{"type": "NIP", "value": "5260250995"}]}
      """
    Then the response is a 400 "malformed-request" problem saying "Unknown registered identifier type NIP; the types are PASSPORT, PESEL, TEXT, VAT"
