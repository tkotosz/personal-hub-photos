Feature: See the imports
  In order to know how far an import is, and what it found
  As the owner
  I want the latest imports, newest first

  Scenario: One that ended and one that waits
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And "spring" was imported
    And the Takeout "summer" holds
      | part  | file                    | link |
      | 1.zip | Photos of 2026/lake.jpg |      |
    And the owner asked to import "summer"
    When the owner looks at the imports
    Then the imports are
      | directory | read | of | ended |
      | summer    | 0    | 1  | no    |
      | spring    | 1    | 1  | yes   |
