Feature: Start the import of a Takeout
  In order to have my photos known in the hub
  As the owner
  I want to say which Google Takeout to import

  Rules:
    - A Takeout is a directory of the hub's files with its parts in it. Any other directory is refused.
    - One import of a directory runs at a time: asking again gives the one that runs.
    - An import that ended with failed parts goes on with those when it is asked for again.

  Scenario: An import is started
    Given the Takeout "spring" holds
      | part  | file                                              | link  |
      | 1.zip | Photos of 2026/beach.jpg                          |       |
      | 2.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When the owner asks to import "spring"
    Then an import of 2 parts waits

  Scenario: A directory without a Takeout is refused
    When the owner asks to import "nothing"
    Then there is no such directory

  Scenario: Asking twice starts one import
    Given the Takeout "spring" holds
      | part  | file                     | link |
      | 1.zip | Photos of 2026/beach.jpg |      |
    When the owner asks to import "spring"
    And the owner asks to import "spring"
    Then there is 1 import

  Scenario: The failed parts are read again
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 2.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And part "2.zip" of "spring" is damaged
    And "spring" was imported
    And part "2.zip" of "spring" was repaired
    When "spring" is imported
    Then there is 1 import
    And the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |
