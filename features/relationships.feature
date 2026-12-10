Feature: Relationships between parties
  Two registered parties are related, each in a role it holds, under an id the client chooses. Adding a relationship
  again is safe; ending it keeps it in its history.

  Background:
    Given the organization "Nowak i Synowie" is registered with:
      """
      {"name": "Nowak i Synowie", "roles": ["head-office", "client"]}
      """
    And the organization "Nowak Logistyka" is registered with:
      """
      {"name": "Nowak Logistyka", "roles": ["subsidiary"]}
      """

  Scenario: A relationship is added under the id the client chose and read back
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"},
        "validFrom": "2026-01-01T01:00:00+01:00"
      }
      """
    Then the response status is 201
    And the response header "Location" is "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    And the response body is:
      """
      {
        "relationshipId": "0b8e3c1e-2222-4a6b-9c1d-000000000001",
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"},
        "validFrom": "2026-01-01T00:00:00.000000+00:00",
        "validTo": null
      }
      """
    When I send a "GET" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response status is 200
    And the response body is:
      """
      {
        "relationshipId": "0b8e3c1e-2222-4a6b-9c1d-000000000001",
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"},
        "validFrom": "2026-01-01T00:00:00.000000+00:00",
        "validTo": null
      }
      """
    And Party recorded 1 events for the relationship "0b8e3c1e-2222-4a6b-9c1d-000000000001"

  Scenario: The same relationship added again is answered as it is
    Given I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T00:00:00Z"}
      """
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T01:00:00+01:00"}
      """
    Then the response status is 200
    And the response has no "Location" header
    And Party recorded 1 events for the relationship "0b8e3c1e-2222-4a6b-9c1d-000000000001"

  Scenario Outline: Other data under the id of a relationship is a conflict
    Given I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T00:00:00Z"}
      """
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      <body>
      """
    Then the response is a 409 "conflict" problem saying "Relationship 0b8e3c1e-2222-4a6b-9c1d-000000000001 is already added with other data"
    And Party recorded 1 events for the relationship "0b8e3c1e-2222-4a6b-9c1d-000000000001"

    Examples:
      | case             | body                                                                                                                                                                                                  |
      | another name     | {"name": "branch of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T00:00:00Z"}             |
      | another end      | {"name": "subsidiary of", "from": {"partyId": "{Nowak i Synowie}", "role": "client"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T00:00:00Z"}              |
      | another role     | {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "client"}, "validFrom": "2026-01-01T00:00:00Z"}               |
      | another start    | {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}}                                              |
      | an end           | {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T00:00:00Z", "validTo": "2028-01-01T00:00:00Z"} |

  Scenario Outline: Parties are related only in the roles they hold
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "<from>", "role": "<fromRole>"}, "to": {"partyId": "{Nowak i Synowie}", "role": "<toRole>"}}
      """
    Then the response is a 422 "refused" problem
    And I send a "GET" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    And the response status is 404

    Examples:
      | case                          | from                                 | fromRole   | toRole      |
      | an unregistered party         | 0b8e3c1e-2222-4a6b-9c1d-0000000000ff | subsidiary | head-office |
      | a role the first does not hold  | {Nowak Logistyka}                    | client     | head-office |
      | a role the second does not hold | {Nowak Logistyka}                    | subsidiary | subsidiary  |

  Scenario Outline: A relationship that cannot be read, or that Party does not accept, is not added
    When I send a "PUT" request to "/party/v1/relationships/<id>" with body:
      """
      <body>
      """
    Then the response is a <status> "<type>" problem saying "<detail>"
    And I send a "GET" request to "/party/v1/relationships?partyId={Nowak i Synowie}"
    And the relationships found are "none"

    Examples:
      | id                                   | body                                                                                                                                                                         | status | type              | detail                                                        |
      | not-a-uuid                           | {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}}                    | 400    | malformed-request | A relationship id is a UUID, not not-a-uuid                   |
      | 0b8e3c1e-2222-4a6b-9c1d-000000000001 | {"from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}}                                              | 400    | malformed-request | name is required                                              |
      | 0b8e3c1e-2222-4a6b-9c1d-000000000001 | {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}}                                                                                   | 400    | malformed-request | to is required                                                |
      | 0b8e3c1e-2222-4a6b-9c1d-000000000001 | {"name": "subsidiary of", "from": {"partyId": "nowak", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}}                                 | 400    | malformed-request | from.partyId is a UUID, not nowak                             |
      | 0b8e3c1e-2222-4a6b-9c1d-000000000001 | {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "daughter"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}}                       | 400    | malformed-request | Unknown role daughter; the roles are active, client, head-office, removed, subsidiary, suspended, test-company |
      | 0b8e3c1e-2222-4a6b-9c1d-000000000001 | {"name": " ", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}}                                 | 422    | invalid-value     | Relationship name cannot be empty                             |
      | 0b8e3c1e-2222-4a6b-9c1d-000000000001 | {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2027-01-01T00:00:00Z", "validTo": "2026-01-01T00:00:00Z"} | 422 | invalid-value | Validity.validTo must be greater than or equal to validFrom |

  Scenario Outline: A party's relationships are found in a role and at a moment of validity
    Given the organization "Nowak Handel" is registered with:
      """
      {"name": "Nowak Handel", "roles": ["subsidiary", "client"]}
      """
    And I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validTo": "2026-06-01T00:00:00Z"}
      """
    And I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000002" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Handel}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}}
      """
    And I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000003" with body:
      """
      {"name": "customer of", "from": {"partyId": "{Nowak i Synowie}", "role": "client"}, "to": {"partyId": "{Nowak Handel}", "role": "subsidiary"}, "validFrom": "2027-01-01T00:00:00Z"}
      """
    When I send a "GET" request to "/party/v1/relationships?<query>"
    Then the relationships found are "<found>"

    Examples:
      | query                                                    | found                                                                                                          |
      | partyId={Nowak i Synowie}                                | 0b8e3c1e-2222-4a6b-9c1d-000000000001, 0b8e3c1e-2222-4a6b-9c1d-000000000002, 0b8e3c1e-2222-4a6b-9c1d-000000000003 |
      | partyId={Nowak i Synowie}&role=head-office               | 0b8e3c1e-2222-4a6b-9c1d-000000000001, 0b8e3c1e-2222-4a6b-9c1d-000000000002                                       |
      | partyId={Nowak i Synowie}&role=client                    | 0b8e3c1e-2222-4a6b-9c1d-000000000003                                                                           |
      | partyId={Nowak Handel}&role=client                       | none                                                                                                           |
      | partyId={Nowak i Synowie}&validAt=2026-12-01T10:00:00Z   | 0b8e3c1e-2222-4a6b-9c1d-000000000002                                                                           |
      | partyId={Nowak Handel}&validAt=2027-02-01T00:00:00%2B01:00 | 0b8e3c1e-2222-4a6b-9c1d-000000000002, 0b8e3c1e-2222-4a6b-9c1d-000000000003                                     |
      | partyId=0b8e3c1e-2222-4a6b-9c1d-0000000000ff             | none                                                                                                           |

  Scenario Outline: A search that cannot be read
    When I send a "GET" request to "/party/v1/relationships?<query>"
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | query                                  | detail                                                                                                    |
      | role=client                            | partyId is required                                                                                       |
      | partyId=nowak                          | partyId is a UUID, not nowak                                                                              |
      | partyId={Nowak i Synowie}&role=parent  | Unknown role parent; the roles are active, client, head-office, removed, subsidiary, suspended, test-company |

  Scenario: A relationship is ended from now on and stays in its history
    Given I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T00:00:00Z"}
      """
    When I send a "DELETE" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response status is 204
    When I send a "DELETE" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response status is 204
    And Party recorded 2 events for the relationship "0b8e3c1e-2222-4a6b-9c1d-000000000001"
    When I send a "GET" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response body is:
      """
      {
        "relationshipId": "0b8e3c1e-2222-4a6b-9c1d-000000000001",
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"},
        "validFrom": "2026-01-01T00:00:00.000000+00:00",
        "validTo": "2026-12-01T10:00:00.000000+00:00"
      }
      """
    When I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2026-01-01T00:00:00Z"}
      """
    Then the response is a 409 "conflict" problem

  Scenario: A relationship ended before it started ends at its start, valid at no moment after it
    Given I send a "PUT" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001" with body:
      """
      {"name": "subsidiary of", "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"}, "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"}, "validFrom": "2027-01-01T00:00:00Z"}
      """
    When I send a "DELETE" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then the response body is:
      """
      {
        "relationshipId": "0b8e3c1e-2222-4a6b-9c1d-000000000001",
        "name": "subsidiary of",
        "from": {"partyId": "{Nowak Logistyka}", "role": "subsidiary"},
        "to": {"partyId": "{Nowak i Synowie}", "role": "head-office"},
        "validFrom": "2027-01-01T00:00:00.000000+00:00",
        "validTo": "2027-01-01T00:00:00.000000+00:00"
      }
      """
    When I send a "DELETE" request to "/party/v1/relationships/0b8e3c1e-2222-4a6b-9c1d-000000000001"
    Then Party recorded 2 events for the relationship "0b8e3c1e-2222-4a6b-9c1d-000000000001"
    # an end is inclusive (open questions): valid at the instant it starts, at no moment after it
    When I send a "GET" request to "/party/v1/relationships?partyId={Nowak i Synowie}&validAt=2027-01-01T00:00:00Z"
    Then the relationships found are "0b8e3c1e-2222-4a6b-9c1d-000000000001"
    When I send a "GET" request to "/party/v1/relationships?partyId={Nowak i Synowie}&validAt=2027-01-01T00:00:00.000001Z"
    Then the relationships found are "none"

  Scenario Outline: A relationship that is not there
    When I send a "<method>" request to "/party/v1/relationships/<id>"
    Then the response is a 404 "not-found" problem saying "Relationship <id> is not there"

    Examples:
      | method | id                                   |
      | GET    | 0b8e3c1e-2222-4a6b-9c1d-0000000000ff |
      | GET    | not-a-uuid                           |
      | DELETE | 0b8e3c1e-2222-4a6b-9c1d-0000000000ff |
      | DELETE | not-a-uuid                           |
