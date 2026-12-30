Feature: Make a large picture
  In order to look at the photos of a trip, not only at thumbnails
  As the owner
  I want the large pictures I asked for made of the files of my photos

  Rules:
    - A large picture is made only when it was asked for, and once.
    - It shows what Google Photos shows: the edited copy, or else the photo's own file.
    - A photo whose file no import brought yet gets its picture once one did.
    - A photo that was edited later gets a new picture, after the import that brought the edited copy.
    - A photo no picture can be made of has none, and is not tried again until it is asked for again.
    - Files out of reach change nothing: the picture is made some minutes later.

  Background:
    Given the Takeout "spring" holds
      | part  | file                                                  | link    |
      | 1.zip | Photos of 2026/beach.jpg                              |         |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json   | beach   |
      | 1.zip | Photos of 2026/lake.jpg                               |         |
      | 1.zip | Photos of 2026/lake-edited.jpg                        |         |
      | 1.zip | Photos of 2026/lake.jpg.supplemental-metadata.json    | lake    |
      | 1.zip | Photos of 2026/damaged.jpg                            |         |
      | 1.zip | Photos of 2026/damaged.jpg.supplemental-metadata.json | damaged |

  Scenario: The pictures asked for
    Given "spring" was imported
    And large pictures of "beach, lake" were asked for
    When the wanted pictures are made
    Then the large pictures are
      | link  | made of         |
      | beach | beach.jpg       |
      | lake  | lake-edited.jpg |

  Scenario: One that is there is not made again
    Given "spring" was imported
    And large pictures of "beach" were asked for
    When the wanted pictures are made
    And large pictures of "beach" are asked for again
    And the wanted pictures are made
    Then 1 large picture was made

  Scenario: A photo whose file comes with a later import
    Given these photos are known
      | link  | file      | taken            |
      | beach | beach.jpg | 2026-07-10 10:00 |
    And large pictures of "beach" were asked for
    When the wanted pictures are made
    Then there are no large pictures
    When "spring" is imported
    And the wanted pictures are made
    Then the large pictures are
      | link  | made of   |
      | beach | beach.jpg |

  Scenario: A photo that was edited later
    Given "spring" was imported
    And large pictures of "beach" were asked for
    And the wanted pictures were made
    And the Takeout "summer" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach-edited.jpg                     |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When "summer" is imported
    And the wanted pictures are made
    Then the large pictures are
      | link  | made of         |
      | beach | beach-edited.jpg |
    And 2 large pictures were made

  Scenario: A photo no picture can be made of
    Given "spring" was imported
    And large pictures of "damaged, beach" were asked for
    When the wanted pictures are made
    Then the large pictures are
      | link  | made of   |
      | beach | beach.jpg |
    And no picture waits

  Scenario: A file that was deleted from the hub's files, and is there again
    Given "spring" was imported
    And large pictures of "beach" were asked for
    And the file "beach.jpg" was deleted from the hub's files
    When the wanted pictures are made
    Then there are no large pictures
    When the file "beach.jpg" is there again
    And large pictures of "beach" are asked for again
    And the wanted pictures are made
    Then the large pictures are
      | link  | made of   |
      | beach | beach.jpg |

  Scenario: Files out of reach
    Given "spring" was imported
    And large pictures of "beach" were asked for
    When the hub's files are out of reach for a picture
    Then no picture waits
    When 10 minutes pass
    And the wanted pictures are made
    Then the large pictures are
      | link  | made of   |
      | beach | beach.jpg |
