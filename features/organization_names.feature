Feature: An organization's names
  An organization has a name of each use, `general` and `legalForm`, each valid in its own period. A name is set or
  changed, or ended from now on; an ended name stays among the party's names with its `validTo`. Only an organization
  has names of a use.

  Background:
    Given the organization "Nowak i Synowie" is registered

  Scenario: An organization is given the name of its legal form, valid from a moment
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/legalForm" with body:
      """
      {"name": "Nowak i Synowie sp. j.", "validFrom": "2026-01-01T00:00:00+01:00"}
      """
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}"
    Then the party's names are:
      """
      [
        {"name": "Nowak i Synowie", "use": "general", "validFrom": null, "validTo": null},
        {"name": "Nowak i Synowie sp. j.", "use": "legalForm", "validFrom": "2025-12-31T23:00:00.000000+00:00", "validTo": null}
      ]
      """
    When I send a "GET" request to "/party/v1/parties?name=sp. j."
    Then the parties found are "Nowak i Synowie"

  Scenario Outline: Setting a name the organization already has records nothing, also when it is not valid now
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/legalForm" with body:
      """
      <name>
      """
    And I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/legalForm" with body:
      """
      <name>
      """
    Then the response status is 204
    And Party recorded 2 events for "Nowak i Synowie"

    Examples:
      | name                                                                                                         |
      | {"name": "Nowak i Synowie sp. j."}                                                                           |
      | {"name": "Nowak i Synowie sp. j.", "validFrom": "2099-01-01T00:00:00.250000+00:00"}                          |
      | {"name": "Nowak i Synowie sp. j.", "validFrom": "2020-01-01T00:00:00+00:00", "validTo": "2021-01-01T00:00:00+00:00"} |

  Scenario: A name cannot end before it starts
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/legalForm" with body:
      """
      {"name": "Nowak i Synowie sp. j.", "validFrom": "2026-12-31T00:00:00+00:00", "validTo": "2026-01-01T00:00:00+00:00"}
      """
    Then the response is a 422 "invalid-value" problem saying "Validity.validTo must be greater than or equal to validFrom"

  Scenario: An organization's general name is changed
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/general" with body:
      """
      {"name": "Nowak i Wnuki"}
      """
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}"
    Then the party's names are:
      """
      [{"name": "Nowak i Wnuki", "use": "general", "validFrom": null, "validTo": null}]
      """

  Scenario: An organization's name is ended from now on, and stays with its validTo
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/names/general"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}"
    Then the party's names are:
      """
      [{"name": "Nowak i Synowie", "use": "general", "validFrom": null, "validTo": "2026-12-01T10:00:00.000000+00:00"}]
      """

  Scenario: Ending a name of a use the organization has no valid name of changes nothing
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/names/legalForm"
    Then the response status is 204
    When I send a "GET" request to "/party/v1/parties/{Nowak i Synowie}"
    Then the party's names are:
      """
      [{"name": "Nowak i Synowie", "use": "general", "validFrom": null, "validTo": null}]
      """

  Scenario: An organization whose general name has ended cannot be registered again under it
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/general" with body:
      """
      {"name": "Nowak i Synowie", "validTo": "2026-12-01T09:59:59.999999+00:00"}
      """
    And I register "Nowak i Synowie" with:
      """
      {"kind": "organization", "name": "Nowak i Synowie"}
      """
    Then the response is a 409 "conflict" problem saying "Party {Nowak i Synowie} is already registered with other data"

  Scenario: A name ended at this very moment is still the organization's name at it, as the end of a validity is inclusive
    When I send a "DELETE" request to "/party/v1/parties/{Nowak i Synowie}/names/general"
    And I register "Nowak i Synowie" with:
      """
      {"kind": "organization", "name": "Nowak i Synowie"}
      """
    Then the response status is 200

  Scenario: An organization cannot be registered again under a general name that starts later
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/general" with body:
      """
      {"name": "Nowak i Wnuki", "validFrom": "2099-01-01T00:00:00+00:00"}
      """
    And I register "Nowak i Synowie" with:
      """
      {"kind": "organization", "name": "Nowak i Wnuki"}
      """
    Then the response is a 409 "conflict" problem saying "Party {Nowak i Synowie} is already registered with other data"

  Scenario: A person has no names of a use
    Given the person "Ewa Nowak" is registered
    When I send a "PUT" request to "/party/v1/parties/{Ewa Nowak}/names/general" with body:
      """
      {"name": "Ewa"}
      """
    Then the response is a 404 "not-found" problem saying "Party {Ewa Nowak} is not an organization"
    When I send a "DELETE" request to "/party/v1/parties/{Ewa Nowak}/names/general"
    Then the response is a 404 "not-found" problem saying "Party {Ewa Nowak} is not an organization"

  Scenario: A use Party does not know cannot be read
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/brand" with body:
      """
      {"name": "NiS"}
      """
    Then the response is a 400 "malformed-request" problem saying "Unknown name use brand; the uses are general, legalForm"

  Scenario: A blank name is not a name
    When I send a "PUT" request to "/party/v1/parties/{Nowak i Synowie}/names/general" with body:
      """
      {"name": ""}
      """
    Then the response is a 422 "invalid-value" problem saying "name must not be blank"
