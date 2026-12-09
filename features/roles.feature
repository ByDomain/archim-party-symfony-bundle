Feature: Roles of a party
  A party is given a role or has it taken away. Both are safe to repeat: the party holds the role, or does not.

  Background:
    Given the person "Ewa Nowak" is registered
    And the organization "Nowak i Synowie" is registered

  Scenario: A person is given a role
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/roles/client"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties?name=Ewa"
    Then the response body is:
      """
      {"parties": [{"partyId": "{Ewa Nowak}", "kind": "person", "name": "Ewa Nowak", "roles": ["client"]}]}
      """

  Scenario: An organization is given a role
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/roles/head-office"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties?name=Synowie"
    Then the response body is:
      """
      {"parties": [{"partyId": "{Nowak i Synowie}", "kind": "organization", "name": "Nowak i Synowie", "roles": ["head-office"]}]}
      """

  Scenario: A role given twice is held once
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/roles/client"
    And I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/roles/client"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties?name=Ewa"
    Then the response body is:
      """
      {"parties": [{"partyId": "{Ewa Nowak}", "kind": "person", "name": "Ewa Nowak", "roles": ["client"]}]}
      """

  Scenario: A role is taken away
    Given the person "Jan Kowalski" is registered with:
      """
      {"firstName": "Jan", "lastName": "Kowalski", "roles": ["client", "active"]}
      """
    When I send a "DELETE" request to "/party/v1/parties/{Jan Kowalski}/roles/client"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties?name=Kowalski"
    Then the response body is:
      """
      {"parties": [{"partyId": "{Jan Kowalski}", "kind": "person", "name": "Jan Kowalski", "roles": ["active"]}]}
      """

  Scenario: Taking away a role the party does not hold changes nothing
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/roles/client"
    Then the response status is 204

  Scenario: A role Party does not know is refused
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/roles/owner"
    Then the response is a 400 "malformed-request" problem saying "Unknown role owner; the roles are active, client, head-office, removed, subsidiary, suspended, test-company"

  Scenario: A party that is not registered is given no role
    When I send a "PUT" request to "/party/v1/parties/9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4/roles/client"
    Then the response is a 404 "not-found" problem saying "Party 9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4 is not registered"
