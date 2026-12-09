Feature: Reading and finding parties
  A party is read by its id; parties are found by a name or by a registered identifier.

  Background:
    Given the person "Ewa Nowak" is registered with:
      """
      {"firstName": "Ewa", "lastName": "Nowak", "roles": ["client"], "registeredIdentifiers": [{"type": "PESEL", "value": "44051401359"}]}
      """
    And the organization "Nowak i Synowie" is registered with:
      """
      {"name": "Nowak i Synowie", "registeredIdentifiers": [{"type": "VAT", "value": "PL5260250995"}]}
      """
    And the person "Jan Kowalski" is registered

  Scenario: A party is read by its id
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response status is 200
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

  Scenario: A party that is not registered is not found
    When I send a "GET" request to "/party/v1/parties/9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4"
    Then the response is a 404 "not-found" problem saying "Party 9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4 is not registered"

  Scenario: Something that is not a party id names no party
    When I send a "GET" request to "/party/v1/parties/ewa-nowak"
    Then the response is a 404 "not-found" problem saying "Party ewa-nowak is not registered"

  Scenario: Parties are found by a part of their name, whatever its case
    When I send a "GET" request to "/party/v1/parties?name=nowak"
    Then the response status is 200
    And the response body is:
      """
      {
        "parties": [
          {"partyId": "{Ewa Nowak}", "kind": "person", "name": "Ewa Nowak", "roles": ["client"]},
          {"partyId": "{Nowak i Synowie}", "kind": "organization", "name": "Nowak i Synowie", "roles": []}
        ]
      }
      """

  Scenario: Parties found by name are only of the kind asked for
    When I send a "GET" request to "/party/v1/parties?name=nowak&kind=organization"
    Then the parties found are "Nowak i Synowie"

  Scenario: No more parties are found than asked for
    When I send a "GET" request to "/party/v1/parties?name=nowak&limit=1"
    Then the parties found are "Ewa Nowak"

  Scenario: A party is found by its registered identifier
    When I send a "GET" request to "/party/v1/parties?registeredIdentifier=PL5260250995&registeredIdentifierType=VAT"
    Then the parties found are "Nowak i Synowie"

  Scenario: A registered identifier of another type finds nobody
    When I send a "GET" request to "/party/v1/parties?registeredIdentifier=44051401359&registeredIdentifierType=VAT"
    Then the parties found are "none"

  Scenario: A search needs a name or a registered identifier
    When I send a "GET" request to "/party/v1/parties"
    Then the response is a 400 "malformed-request" problem saying "Exactly one of name and registeredIdentifier is required"

  Scenario: A search is by a name or by a registered identifier, not both
    When I send a "GET" request to "/party/v1/parties?name=nowak&registeredIdentifier=PL5260250995"
    Then the response is a 400 "malformed-request" problem saying "Exactly one of name and registeredIdentifier is required"

  Scenario: The kind goes with a name only
    When I send a "GET" request to "/party/v1/parties?registeredIdentifier=PL5260250995&kind=person"
    Then the response is a 400 "malformed-request" problem saying "kind goes only with name"

  Scenario: The limit is a whole number up to 100
    When I send a "GET" request to "/party/v1/parties?name=nowak&limit=101"
    Then the response is a 400 "malformed-request" problem saying "limit must be a whole number from 1 to 100"

  Scenario: The kind is a person or an organization
    When I send a "GET" request to "/party/v1/parties?name=nowak&kind=company"
    Then the response is a 400 "malformed-request" problem saying "Unknown kind company; the kinds are person, organization"

  Scenario: A blank name finds nothing and is refused
    When I send a "GET" request to "/party/v1/parties?name=%20"
    Then the response is a 422 "invalid-value" problem saying "Search text cannot be blank"

  Scenario: A parameter given twice is not a search
    When I send a "GET" request to "/party/v1/parties?name[]=nowak"
    Then the response is a 400 "malformed-request" problem saying "name must be a single value"

  Scenario: Nothing is at a path of Party's API that has no operation
    When I send a "GET" request to "/party/v1/people"
    Then the response is a 404 "not-found" problem saying "No resource at this path"

  Scenario: An operation is reached only with its method
    When I send a "PATCH" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response is a 405 "about:blank" problem
    And the response header "Allow" is "GET, PUT"
