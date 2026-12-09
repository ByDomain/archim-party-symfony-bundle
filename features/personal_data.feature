Feature: A person's personal data
  A person's first and last name can be changed, or erased with its registered identifiers: the person stays
  registered, with its roles. Only a person has personal data.

  Background:
    Given the person "Ewa Nowak" is registered with:
      """
      {"firstName": "Ewa", "lastName": "Nowak", "roles": ["client"], "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}]}
      """

  Scenario: A person's name is changed
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/personal-data" with body:
      """
      {"firstName": "Ewa", "lastName": "Kowalska"}
      """
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response body is:
      """
      {
        "partyId": "{Ewa Nowak}",
        "kind": "person",
        "firstName": "Ewa",
        "lastName": "Kowalska",
        "names": [{"name": "Ewa Kowalska", "use": "person", "validFrom": null, "validTo": null}],
        "roles": ["client"],
        "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359", "validFrom": null, "validTo": null}],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """
    When I send a "GET" request to "/party/v1/parties?name=Kowalska"
    Then the parties found are "Ewa Kowalska"

  Scenario: A person's personal data is erased, and the person stays with its roles
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/personal-data"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response body is:
      """
      {
        "partyId": "{Ewa Nowak}",
        "kind": "person",
        "firstName": null,
        "lastName": null,
        "names": [],
        "roles": ["client"],
        "registeredIdentifiers": [],
        "registeredAt": "2026-12-01T10:00:00.000000+00:00"
      }
      """
    When I send a "GET" request to "/party/v1/parties?name=Nowak"
    Then the parties found are "none"
    When I send a "GET" request to "/party/v1/parties?registeredIdentifier=44051401359"
    Then the parties found are "none"

  Scenario: Erasing again is safe
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/personal-data"
    And I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/personal-data"
    Then the response status is 204

  Scenario: A person whose personal data was erased cannot be registered again under the same id
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/personal-data"
    And I register "Ewa Nowak" with:
      """
      {"kind": "person", "firstName": "Ewa", "lastName": "Nowak"}
      """
    Then the response is a 409 "conflict" problem saying "Party {Ewa Nowak} is already registered with other data"

  Scenario: After an erasure the person's name can be given again
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/personal-data"
    And I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/personal-data" with body:
      """
      {"firstName": "Ewa", "lastName": "Nowak"}
      """
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties?name=Nowak"
    Then the parties found are "Ewa Nowak"

  Scenario: An organization has no personal data
    Given the organization "Nowak i Synowie" is registered
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/personal-data" with body:
      """
      {"firstName": "Nowak", "lastName": "Synowie"}
      """
    Then the response is a 404 "not-found" problem saying "Party {Nowak i Synowie} is not a person"
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/personal-data"
    Then the response is a 404 "not-found" problem saying "Party {Nowak i Synowie} is not a person"

  Scenario: A party that is not registered has no personal data
    When I send a "DELETE" request to "/party/v1/parties/9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4/personal-data"
    Then the response is a 404 "not-found" problem saying "Party 9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4 is not registered"

  Scenario: A blank name is not a name
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/personal-data" with body:
      """
      {"firstName": "Ewa", "lastName": " "}
      """
    Then the response is a 422 "invalid-value" problem saying "lastName must not be blank"

  Scenario: Personal data without a first name cannot be read
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/personal-data" with body:
      """
      {"lastName": "Kowalska"}
      """
    Then the response is a 400 "malformed-request" problem saying "firstName is required"
