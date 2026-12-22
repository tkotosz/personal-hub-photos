Feature: Restore the thumbnails
  In order to have the thumbnails after the server's disk was lost
  As the owner
  I want them brought back from the hub's files, without the Takeout

  Scenario: The thumbnails are back
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And "spring" was imported
    And the thumbnails were lost
    When the thumbnails are restored
    Then 1 thumbnail came back
    And the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |
