Feature: Who may use Party's API
  Every request carries an access token; what its caller may do comes from its account in Access, as Party knows it
  from Access's public events. A permission is held everywhere or on one party.

  Background:
    Given the organization "Nowak i Synowie" is registered with:
      """
      {"name": "Nowak i Synowie", "roles": ["head-office", "client"]}
      """
    And the organization "Nowak Logistyka" is registered with:
      """
      {"name": "Nowak Logistyka", "roles": ["subsidiary"]}
      """
    And the person "Ewa Nowak" is registered

  Scenario: A request without an access token is unauthenticated
    Given I send requests without an access token
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response is a 401 "about:blank" problem
    And the response header "WWW-Authenticate" is "Bearer"

  Scenario: An access token that cannot be validated is refused
    Given I send requests with a forged access token
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the access token is refused as invalid

  Scenario: An account Party does not know yet is told so, and let in once Access told Party of it
    Given I am "jan"
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response is a 403 "account-not-known" problem
    Given "jan" is an active account
    And "jan" holds "party.view" everywhere
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response status is 200

  Scenario: A suspended account holds nothing
    Given "jan" is an active account
    And "jan" holds "party.view" everywhere
    And "jan" is suspended
    And I am "jan"
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response is a 403 "about:blank" problem

  Scenario: An account awaiting activation holds nothing
    Given "jan" is an account awaiting activation
    And "jan" holds "party.view" everywhere
    And I am "jan"
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response is a 403 "about:blank" problem

  Scenario: A viewer everywhere reads and finds parties, and changes nothing
    Given "jan" is an active account
    And "jan" holds "party.view" everywhere
    And I am "jan"
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response status is 200
    When I send a "GET" request to "/party/v1/parties?name=Nowak"
    Then the response status is 200
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/roles/client"
    Then the response is a 403 "about:blank" problem
    When I register "Anna Kowalska" with:
      """
      {"kind": "person", "firstName": "Anna", "lastName": "Kowalska"}
      """
    Then the response is a 403 "about:blank" problem

  Scenario: Registering needs the permission everywhere
    Given "jan" is an active account
    And "jan" holds "party.register" everywhere
    And I am "jan"
    When I register "Anna Kowalska" with:
      """
      {"kind": "person", "firstName": "Anna", "lastName": "Kowalska"}
      """
    Then the response status is 201

  Scenario: A grant on one party allows what concerns that party only
    Given "jan" is an active account
    And "jan" holds "party.view" on "Nowak i Synowie"
    And I am "jan"
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}"
    Then the response status is 200
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/addresses"
    Then the response status is 200
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/capabilities"
    Then the response status is 200
    When I send a "GET" request to "/party/v1/parties/{Ewa Nowak}"
    Then the response is a 403 "about:blank" problem
    When I send a "GET" request to "/party/v1/parties?name=Nowak"
    Then the response is a 403 "about:blank" problem

  Scenario: Changing a party needs the permission on it
    Given "jan" is an active account
    And "jan" holds "party.change" on "Ewa Nowak"
    And I am "jan"
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/roles/client"
    Then the response status is 204
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/roles/client"
    Then the response is a 403 "about:blank" problem

  Scenario: A person's personal data is changed and erased only with party.personal_data
    Given "jan" is an active account
    And "jan" holds "party.view, party.change" everywhere
    And I am "jan"
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/personal-data" with body:
      """
      {"firstName": "Ewa", "lastName": "Kowalska"}
      """
    Then the response is a 403 "about:blank" problem
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/personal-data"
    Then the response is a 403 "about:blank" problem
    Given "jan" holds "party.personal_data" on "Ewa Nowak"
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/personal-data" with body:
      """
      {"firstName": "Ewa", "lastName": "Kowalska"}
      """
    Then the response status is 204

  Scenario: A relationship is read and ended with the permission on either end, and added with it on both
    Given "jan" is an active account
    And "jan" holds "party.view, party.change" on "Nowak Logistyka"
    And I am "jan"
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}
      }
      """
    Then the response is a 403 "about:blank" problem
    Given "jan" holds "party.change" on "Nowak i Synowie"
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}
      }
      """
    Then the response status is 201
    When I send a "GET" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response status is 200
    When I send a "GET" request to "/party/v1/relationships?partyId={Nowak Logistyka}"
    Then the response status is 200
    When I send a "GET" request to "/party/v1/relationships?partyId={Nowak i Synowie}"
    Then the response is a 403 "about:blank" problem
    Given "ola" is an active account
    And "ola" holds "party.change" on "Nowak Logistyka"
    And I am "ola"
    When I send a "GET" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response is a 403 "about:blank" problem
    When I send a "DELETE" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response status is 204

  Scenario: Reading or ending a relationship of other parties is refused
    Given the person "Anna Kowalska" is registered
    And "jan" is an active account
    And "jan" holds "party.view, party.change" on "Anna Kowalska"
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}
      }
      """
    Then the response status is 201
    Given I am "jan"
    When I send a "GET" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response is a 403 "about:blank" problem
    When I send a "DELETE" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response is a 403 "about:blank" problem

  Scenario Outline: Every operation needs its own permission: <method> <path>
    Given "jan" is an active account
    And "jan" holds "<every other permission>" everywhere
    And I am "jan"
    When I send a "<method>" request to "<path>"
    Then the response is a 403 "about:blank" problem

    Examples:
      | method | path                                                                                      | every other permission                             |
      | GET    | /party/v1/parties?name=Nowak                                                              | party.register, party.change, party.personal_data  |
      | GET    | /party/v1/parties/{Ewa Nowak}                                                             | party.register, party.change, party.personal_data  |
      | PUT    | /party/v1/parties/0b1d9e3c-6f4a-4c8e-9d2b-7a5e1f3c8b60                                    | party.view, party.change, party.personal_data      |
      | PUT    | /party/v1/parties/{Ewa Nowak}/roles/client                                                | party.view, party.register, party.personal_data    |
      | DELETE | /party/v1/parties/{Nowak i Synowie}/roles/client                                          | party.view, party.register, party.personal_data    |
      | PUT    | /party/v1/parties/{Ewa Nowak}/personal-data                                               | party.view, party.register, party.change           |
      | DELETE | /party/v1/parties/{Ewa Nowak}/personal-data                                               | party.view, party.register, party.change           |
      | PUT    | /party/v1/parties/{Nowak i Synowie}/names/trading                                         | party.view, party.register, party.personal_data    |
      | DELETE | /party/v1/parties/{Nowak i Synowie}/names/trading                                         | party.view, party.register, party.personal_data    |
      | GET    | /party/v1/parties/{Ewa Nowak}/addresses                                                   | party.register, party.change, party.personal_data  |
      | PUT    | /party/v1/parties/{Ewa Nowak}/addresses/5c2a8e71-3b9d-4f06-8a1e-2d7c4b9f0e35              | party.view, party.register, party.personal_data    |
      | DELETE | /party/v1/parties/{Ewa Nowak}/addresses/5c2a8e71-3b9d-4f06-8a1e-2d7c4b9f0e35              | party.view, party.register, party.personal_data    |
      | GET    | /party/v1/parties/{Ewa Nowak}/capabilities                                                | party.register, party.change, party.personal_data  |
      | GET    | /party/v1/parties/{Ewa Nowak}/capabilities/9e4f1a2b-7c3d-4e58-b6a0-1f2e3d4c5b69           | party.register, party.change, party.personal_data  |
      | PUT    | /party/v1/parties/{Ewa Nowak}/capabilities/9e4f1a2b-7c3d-4e58-b6a0-1f2e3d4c5b69           | party.view, party.register, party.personal_data    |
      | DELETE | /party/v1/parties/{Ewa Nowak}/capabilities/9e4f1a2b-7c3d-4e58-b6a0-1f2e3d4c5b69           | party.view, party.register, party.personal_data    |
      | POST   | /party/v1/parties/{Nowak i Synowie}/registered-identifiers                                | party.view, party.register, party.personal_data    |
      | DELETE | /party/v1/parties/{Nowak i Synowie}/registered-identifiers/nip/5260250274                 | party.view, party.register, party.personal_data    |
      | GET    | /party/v1/relationships?partyId={Ewa Nowak}                                               | party.register, party.change, party.personal_data  |
