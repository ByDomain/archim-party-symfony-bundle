    Feature: A party's capabilities
  What a party is able or entitled to do, within operating scopes, each capability under an id its client chooses. A
  capability does not change once added; it is ended, and stays among the party's capabilities.

  Background:
    Given the organization "Serwis Kawowy" is registered

  Scenario: A capability is added under the id the client chose and read back with its scopes
    When I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {
        "type": "SERVICE",
        "scopes": [
          {"scopeType": "LOCATION", "data": {"locations": ["PL-MA", "PL-SL"]}},
          {"scopeType": "PRODUCT", "data": {"products": ["grinder"]}},
          {"scopeType": "PROTOCOL", "data": {"protocols": ["https"]}},
          {"scopeType": "RESOURCE", "data": {"resources": ["van"]}},
          {"scopeType": "TECHNOLOGY", "data": {"technologies": ["espresso"]}},
          {"scopeType": "QUANTITY", "data": {"maxQuantity": 5, "period": "PER_DAY"}},
          {"scopeType": "SKILL_LEVEL", "data": {"level": "expert", "rank": 3}},
          {"scopeType": "TEMPORAL", "data": {"days": [1, 2, 3, 4, 5], "startTime": "08:00", "endTime": "16:00"}},
          {"scopeType": "TEMPORAL_PRODUCT", "data": {"scopeId": "grinders", "validFrom": "2027-01-01T01:00:00+01:00"}},
          {"scopeType": "TEMPORAL_TECHNOLOGY", "data": {"techScopeId": "espresso", "validTo": "2027-12-31T23:59:59Z"}}
        ],
        "validFrom": "2026-01-01T00:00:00Z"
      }
      """
    Then the response status is 201
    And the response header "Location" is "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001"
    When I send a "GET" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001"
    Then the response body is:
      """
      {
        "capabilityId": "0b8e3c1e-3333-4a6b-9c1d-000000000001",
        "type": "SERVICE",
        "scopes": [
          {"scopeType": "LOCATION", "data": {"locations": ["PL-MA", "PL-SL"]}},
          {"scopeType": "PRODUCT", "data": {"products": ["grinder"]}},
          {"scopeType": "PROTOCOL", "data": {"protocols": ["https"]}},
          {"scopeType": "RESOURCE", "data": {"resources": ["van"]}},
          {"scopeType": "TECHNOLOGY", "data": {"technologies": ["espresso"]}},
          {"scopeType": "QUANTITY", "data": {"maxQuantity": 5, "period": "PER_DAY"}},
          {"scopeType": "SKILL_LEVEL", "data": {"level": "expert", "rank": 3}},
          {"scopeType": "TEMPORAL", "data": {"days": [1, 2, 3, 4, 5], "startTime": "08:00", "endTime": "16:00"}},
          {"scopeType": "TEMPORAL_PRODUCT", "data": {"scopeId": "grinders", "validFrom": "2027-01-01T00:00:00.000000+00:00", "validTo": null}},
          {"scopeType": "TEMPORAL_TECHNOLOGY", "data": {"techScopeId": "espresso", "validFrom": null, "validTo": "2027-12-31T23:59:59.000000+00:00"}}
        ],
        "validFrom": "2026-01-01T00:00:00.000000+00:00",
        "validTo": null
      }
      """
    And Party recorded 1 capability events for "Serwis Kawowy"

  Scenario: The same capability added again is answered as it is
    Given I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "scopes": [{"scopeType": "TEMPORAL_PRODUCT", "data": {"scopeId": "grinders", "validFrom": "2027-01-01T00:00:00Z"}}]}
      """
    When I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "scopes": [{"scopeType": "TEMPORAL_PRODUCT", "data": {"scopeId": "grinders", "validFrom": "2027-01-01T01:00:00+01:00"}}]}
      """
    Then the response status is 200
    And the response has no "Location" header
    And Party recorded 1 capability events for "Serwis Kawowy"

  Scenario: The same capability with its scopes and their items in another order is the same
    Given I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-MA", "PL-SL"]}}, {"scopeType": "TEMPORAL", "data": {"days": [1, 5], "startTime": "08:00", "endTime": "16:00"}}]}
      """
    When I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "scopes": [{"scopeType": "TEMPORAL", "data": {"days": [5, 1, 5], "startTime": "08:00", "endTime": "16:00"}}, {"scopeType": "LOCATION", "data": {"locations": ["PL-SL", "PL-MA"]}}]}
      """
    Then the response status is 200
    And Party recorded 1 capability events for "Serwis Kawowy"

  Scenario Outline: Other content under the id of a capability is a conflict
    Given I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-MA"]}}], "validFrom": "2026-01-01T00:00:00Z"}
      """
    When I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      <body>
      """
    Then the response is a 409 "conflict" problem saying "Capability 0b8e3c1e-3333-4a6b-9c1d-000000000001 is already added with other content"
    And Party recorded 1 capability events for "Serwis Kawowy"

    Examples:
      | case          | body                                                                                                                                  |
      | another type  | {"type": "SALES", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-MA"]}}], "validFrom": "2026-01-01T00:00:00Z"}        |
      | another scope | {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-SL"]}}], "validFrom": "2026-01-01T00:00:00Z"}      |
      | no scope      | {"type": "SERVICE", "validFrom": "2026-01-01T00:00:00Z"}                                                                              |
      | another start | {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-MA"]}}]}                                          |
      | an end        | {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-MA"]}}], "validFrom": "2026-01-01T00:00:00Z", "validTo": "2028-01-01T00:00:00Z"} |

  Scenario: The party has no two capabilities of the same content
    Given I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-MA"]}}]}
      """
    When I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000002" with body:
      """
      {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": ["PL-MA"]}}]}
      """
    Then the response is a 422 "refused" problem saying "Capability 0b8e3c1e-3333-4a6b-9c1d-000000000002 has the content of another capability of party {Serwis Kawowy}"
    And Party recorded 1 capability events for "Serwis Kawowy"

  Scenario Outline: A capability that cannot be read, or that Party does not accept, is not added
    When I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/<id>" with body:
      """
      <body>
      """
    Then the response is a <status> "<type>" problem saying "<detail>"
    And I send a "GET" request to "/party/v1/parties/{Serwis Kawowy}/capabilities"
    And the capabilities found are "none"

    Examples:
      | id                                   | body                                                                                                        | status | type              | detail                                                                                                                         |
      | not-a-uuid                           | {"type": "SERVICE"}                                                                                         | 400    | malformed-request | A capability id is a UUID, not not-a-uuid                                                                                      |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"scopes": []}                                                                                              | 400    | malformed-request | type is required                                                                                                               |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "WEATHER", "data": {}}]}                                       | 400    | malformed-request | Unknown scope type WEATHER; the types are LOCATION, PRODUCT, PROTOCOL, QUANTITY, RESOURCE, SKILL_LEVEL, TECHNOLOGY, TEMPORAL, TEMPORAL_PRODUCT, TEMPORAL_TECHNOLOGY |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION"}]}                                                  | 400    | malformed-request | scopes[0].data is required                                                                                                     |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "QUANTITY", "data": {"maxQuantity": 2.5, "period": "PER_DAY"}}]} | 400    | malformed-request | scopes[0].data.maxQuantity must be a whole number                                                                              |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "QUANTITY", "data": {"maxQuantity": 2, "period": "HOURLY"}}]}   | 400    | malformed-request | Unknown period HOURLY; the periods are PER_DAY, PER_WEEK, PER_MONTH, PER_YEAR, UNLIMITED                                        |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "TEMPORAL", "data": {"days": ["Mon"], "startTime": "08:00", "endTime": "16:00"}}]} | 400 | malformed-request | scopes[0].data.days[0] must be a whole number                                                                  |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": " "}                                                                                               | 422    | invalid-value     | Capability type name cannot be blank                                                                                           |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "LOCATION", "data": {"locations": []}}]}                        | 422    | invalid-value     | Locations cannot be empty                                                                                                      |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "QUANTITY", "data": {"maxQuantity": 0, "period": "PER_DAY"}}]}  | 422    | invalid-value     | Max quantity must be positive for bounded periods                                                                              |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "TEMPORAL", "data": {"days": [8], "startTime": "08:00", "endTime": "16:00"}}]} | 422 | invalid-value | Day must be between 1 (Monday) and 7 (Sunday)                                                                  |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "scopes": [{"scopeType": "TEMPORAL_PRODUCT", "data": {"scopeId": "grinders", "validFrom": "2027-01-01T00:00:00.5Z"}}]} | 422 | invalid-value | The validFrom of a temporal scope is a whole second                                                  |
      | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | {"type": "SERVICE", "validFrom": "2027-01-01T00:00:00Z", "validTo": "2026-01-01T00:00:00Z"}                   | 422    | invalid-value     | Validity.validTo must be greater than or equal to validFrom                                                                    |

  Scenario Outline: A party's capabilities are found by type and at a moment of validity
    Given I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "validFrom": "2026-01-01T00:00:00Z", "validTo": "2026-06-01T00:00:00Z"}
      """
    And I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000002" with body:
      """
      {"type": "SERVICE", "validFrom": "2026-06-01T00:00:00Z"}
      """
    And I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000003" with body:
      """
      {"type": "SALES", "validFrom": "2027-01-01T00:00:00Z"}
      """
    When I send a "GET" request to "/party/v1/parties/{Serwis Kawowy}/capabilities?<query>"
    Then the capabilities found are "<found>"

    Examples:
      | query                                       | found                                                                                                          |
      | type=SERVICE                                | 0b8e3c1e-3333-4a6b-9c1d-000000000001, 0b8e3c1e-3333-4a6b-9c1d-000000000002                                       |
      | type=SALES                                  | 0b8e3c1e-3333-4a6b-9c1d-000000000003                                                                           |
      | validAt=2026-12-01T10:00:00Z                | 0b8e3c1e-3333-4a6b-9c1d-000000000002                                                                           |
      | validAt=2026-06-01T00:00:00Z                | 0b8e3c1e-3333-4a6b-9c1d-000000000001, 0b8e3c1e-3333-4a6b-9c1d-000000000002                                       |
      | type=SALES&validAt=2027-02-01T00:00:00%2B01:00 | 0b8e3c1e-3333-4a6b-9c1d-000000000003                                                                        |
      | type=RENTAL                                 | none                                                                                                           |

  Scenario: A party without capabilities has none
    When I send a "GET" request to "/party/v1/parties/{Serwis Kawowy}/capabilities"
    Then the capabilities found are "none"

  Scenario: A capability is ended from now on and stays among the party's capabilities
    Given I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "validFrom": "2026-01-01T00:00:00Z"}
      """
    When I send a "DELETE" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001"
    Then the response status is 204
    When I send a "DELETE" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001"
    Then the response status is 204
    And Party recorded 2 capability events for "Serwis Kawowy"
    When I send a "GET" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001"
    Then the response body is:
      """
      {"capabilityId": "0b8e3c1e-3333-4a6b-9c1d-000000000001", "type": "SERVICE", "scopes": [], "validFrom": "2026-01-01T00:00:00.000000+00:00", "validTo": "2026-12-01T10:00:00.000000+00:00"}
      """

  Scenario: A capability ended before it started ends at its start
    Given I send a "PUT" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001" with body:
      """
      {"type": "SERVICE", "validFrom": "2027-01-01T00:00:00Z"}
      """
    When I send a "DELETE" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001"
    And I send a "GET" request to "/party/v1/parties/{Serwis Kawowy}/capabilities/0b8e3c1e-3333-4a6b-9c1d-000000000001"
    Then the response body is:
      """
      {"capabilityId": "0b8e3c1e-3333-4a6b-9c1d-000000000001", "type": "SERVICE", "scopes": [], "validFrom": "2027-01-01T00:00:00.000000+00:00", "validTo": "2027-01-01T00:00:00.000000+00:00"}
      """

  Scenario Outline: A capability or a party that is not there
    When I send a "<method>" request to "/party/v1/parties/<party>/capabilities/<id>"
    Then the response is a 404 "not-found" problem saying "<detail>"

    Examples:
      | method | party                                | id                                   | detail                                                                         |
      | GET    | {Serwis Kawowy}                      | 0b8e3c1e-3333-4a6b-9c1d-0000000000ff | Party {Serwis Kawowy} has no capability 0b8e3c1e-3333-4a6b-9c1d-0000000000ff   |
      | GET    | {Serwis Kawowy}                      | not-a-uuid                           | Party {Serwis Kawowy} has no capability not-a-uuid                             |
      | DELETE | {Serwis Kawowy}                      | 0b8e3c1e-3333-4a6b-9c1d-0000000000ff | Party {Serwis Kawowy} has no capability 0b8e3c1e-3333-4a6b-9c1d-0000000000ff   |
      | GET    | 0b8e3c1e-3333-4a6b-9c1d-0000000000ee | 0b8e3c1e-3333-4a6b-9c1d-000000000001 | Party 0b8e3c1e-3333-4a6b-9c1d-0000000000ee is not registered                   |
