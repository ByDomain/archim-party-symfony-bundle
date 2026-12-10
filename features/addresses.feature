Feature: A party's addresses
  A party has as many addresses as it needs (e-mail, postal and GLN), each under an id its client chooses, for some
  uses and in a period of validity. An address is defined, changed or removed; each is safe to repeat.

  Background:
    Given the organization "Nowak i Synowie" is registered

  Scenario: Addresses are defined under the ids the client chose, and listed with their uses and validity
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000001" with body:
      """
      {
        "type": "GEO",
        "useTypes": ["BILLING", "MAILING"],
        "details": {"name": "Nowak i Synowie", "street": "Długa", "building": "1", "flat": "2", "city": "Kraków", "zip": "31-147", "country": "PL"}
      }
      """
    Then the response status is 204
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000002" with body:
      """
      {
        "type": "GEO",
        "useTypes": ["SHIPPING"],
        "details": {"name": "Magazyn", "street": "Krótka", "building": "7", "city": "Wieliczka", "zip": "32-020", "country": "PL"},
        "validFrom": "2027-01-01T00:00:00+01:00"
      }
      """
    And I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000003" with body:
      """
      {"type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "biuro@example.com"}}
      """
    And I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000004" with body:
      """
      {"type": "GLN", "details": {"gln": "5901234123457"}}
      """
    And I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/addresses"
    Then the response body is:
      """
      {
        "addresses": [
          {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000003", "type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "biuro@example.com"}, "validFrom": null, "validTo": null},
          {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000001", "type": "GEO", "useTypes": ["BILLING", "MAILING"], "details": {"name": "Nowak i Synowie", "street": "Długa", "building": "1", "flat": "2", "city": "Kraków", "zip": "31-147", "country": "PL"}, "validFrom": null, "validTo": null},
          {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000002", "type": "GEO", "useTypes": ["SHIPPING"], "details": {"name": "Magazyn", "street": "Krótka", "building": "7", "flat": "", "city": "Wieliczka", "zip": "32-020", "country": "PL"}, "validFrom": "2026-12-31T23:00:00.000000+00:00", "validTo": null},
          {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000004", "type": "GLN", "useTypes": [], "details": {"gln": "5901234123457"}, "validFrom": null, "validTo": null}
        ]
      }
      """

  Scenario Outline: Addresses are found by type, use and moment of validity
    Given the party "Nowak i Synowie" has the addresses of the first scenario
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/addresses?<query>"
    Then the addresses found are "<found>"

    Examples:
      | query                                         | found                                                                      |
      | type=GEO                                      | 0b8e3c1e-1111-4a6b-9c1d-000000000001, 0b8e3c1e-1111-4a6b-9c1d-000000000002 |
      | useType=SHIPPING                              | 0b8e3c1e-1111-4a6b-9c1d-000000000002                                       |
      | type=EMAIL&useType=BILLING                    | none                                                                       |
      | validAt=2026-12-01T10:00:00%2B00:00           | 0b8e3c1e-1111-4a6b-9c1d-000000000003, 0b8e3c1e-1111-4a6b-9c1d-000000000001, 0b8e3c1e-1111-4a6b-9c1d-000000000004 |
      | type=GEO&validAt=2027-06-01T00:00:00Z         | 0b8e3c1e-1111-4a6b-9c1d-000000000001, 0b8e3c1e-1111-4a6b-9c1d-000000000002 |

  Scenario Outline: An address is changed under its id: its details, its uses or its validity
    Given the party "Nowak i Synowie" has the addresses of the first scenario
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000003" with body:
      """
      <address>
      """
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/addresses?type=EMAIL"
    Then the response body is:
      """
      {"addresses": [<listed>]}
      """
    And Party recorded <events> address events for "Nowak i Synowie"

    Examples:
      | address                                                                                                       | listed                                                                                                                                                                              | events |
      | {"type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "sekretariat@example.com"}}                   | {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000003", "type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "sekretariat@example.com"}, "validFrom": null, "validTo": null} | 5      |
      | {"type": "EMAIL", "useTypes": ["CONTACT", "BILLING"], "details": {"email": "biuro@example.com"}}              | {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000003", "type": "EMAIL", "useTypes": ["CONTACT", "BILLING"], "details": {"email": "biuro@example.com"}, "validFrom": null, "validTo": null} | 5 |
      | {"type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "biuro@example.com"}, "validTo": "2027-01-01T00:00:00Z"} | {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000003", "type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "biuro@example.com"}, "validFrom": null, "validTo": "2027-01-01T00:00:00.000000+00:00"} | 5 |
      | {"type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "biuro@example.com"}}                         | {"addressId": "0b8e3c1e-1111-4a6b-9c1d-000000000003", "type": "EMAIL", "useTypes": ["CONTACT"], "details": {"email": "biuro@example.com"}, "validFrom": null, "validTo": null}       | 4      |

  Scenario: An address is removed, and removing it again changes nothing
    Given the party "Nowak i Synowie" has the addresses of the first scenario
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000004"
    Then the response status is 204
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000004"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/addresses?type=GLN"
    Then the addresses found are "none"
    And Party recorded 5 address events for "Nowak i Synowie"

  Scenario: An address keeps its type
    Given the party "Nowak i Synowie" has the addresses of the first scenario
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000003" with body:
      """
      {"type": "GLN", "details": {"gln": "5901234123464"}}
      """
    Then the response is a 422 "refused" problem saying "Address 0b8e3c1e-1111-4a6b-9c1d-000000000003 is of another kind"

  Scenario: A party has no two addresses of the same details
    Given the party "Nowak i Synowie" has the addresses of the first scenario
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000005" with body:
      """
      {"type": "EMAIL", "useTypes": ["BILLING"], "details": {"email": "biuro@example.com"}}
      """
    Then the response is a 422 "refused" problem saying "Address 0b8e3c1e-1111-4a6b-9c1d-000000000005 is not allowed alongside the party's other addresses"

  Scenario Outline: An address Party cannot read or does not accept is not defined
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/addresses/<addressId>" with body:
      """
      <address>
      """
    Then the response is a <status> "<type>" problem saying "<detail>"
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/addresses"
    Then the addresses found are "none"

    Examples:
      | addressId                            | address                                                                          | status | type              | detail                                                                          |
      | biuro                                | {"type": "EMAIL", "details": {"email": "biuro@example.com"}}                     | 400    | malformed-request | An address id is a UUID, not biuro                                              |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "FAX", "details": {"number": "123"}}                                    | 400    | malformed-request | Unknown address type FAX; the types are EMAIL, GEO, GLN                         |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "EMAIL", "useTypes": ["HOME"], "details": {"email": "biuro@example.com"}} | 400  | malformed-request | Unknown address use HOME; the uses are BILLING, MAILING, SHIPPING, RESIDENTIAL, CONTACT |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "EMAIL", "useTypes": ["BILLING", "BILLING"], "details": {"email": "biuro@example.com"}} | 400 | malformed-request | useTypes must not repeat a use |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "EMAIL"}                                                                | 400    | malformed-request | details is required                                                             |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "GEO", "details": {"name": "Biuro", "street": "Długa", "building": "1", "city": "Kraków", "country": "PL"}} | 400 | malformed-request | details.zip is required |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "GEO", "details": {"name": "Biuro", "street": " ", "building": "1", "city": "Kraków", "zip": "31-147", "country": "PL"}} | 422 | invalid-value | details.street must not be blank |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "EMAIL", "details": {"email": "biuro"}}                                 | 422    | invalid-value     | Invalid email address format: biuro                                             |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "GLN", "details": {"gln": "590123412345"}}                              | 422    | invalid-value     | Global Location Number must be a 13 characters long                             |
      | 0b8e3c1e-1111-4a6b-9c1d-000000000009 | {"type": "EMAIL", "details": {"email": "biuro@example.com"}, "validFrom": "2027-01-01T00:00:00Z", "validTo": "2026-01-01T00:00:00Z"} | 422 | invalid-value | Validity.validTo must be greater than or equal to validFrom |

  Scenario: The addresses of a party that is not registered cannot be reached
    When I send a "PUT" request to "/party/v1/parties/9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4/addresses/0b8e3c1e-1111-4a6b-9c1d-000000000001" with body:
      """
      {"type": "EMAIL", "details": {"email": "biuro@example.com"}}
      """
    Then the response is a 404 "not-found" problem saying "Party 9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4 is not registered"
    When I send a "GET" request to "/party/v1/parties/9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4/addresses"
    Then the response is a 404 "not-found" problem saying "Party 9b2c1d0e-3f4a-4b5c-8d6e-7f8091a2b3c4 is not registered"

  Scenario: An address id that is not a UUID names no address to remove
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/addresses/biuro"
    Then the response is a 404 "not-found" problem saying "Party {Nowak i Synowie} has no address biuro"

  Scenario: A query parameter that is not a moment cannot be read
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}/addresses?validAt=yesterday"
    Then the response is a 400 "malformed-request" problem saying "validAt must be a moment with its offset, for example 2026-12-01T10:00:00+00:00"
