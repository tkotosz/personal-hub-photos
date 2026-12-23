Feature: Import a Takeout
  In order to find my photos by when, where and who
  As the owner
  I want every photo of a Takeout known, with its link and a thumbnail

  Rules:
    - A photo is known by its link: importing it again updates it, and never doubles it.
    - A photo and its metadata can be in different parts, in either order.
    - An edited copy is what Google Photos shows: its picture takes the place of its original's.
    - A motion photo's clip belongs to its photo, and changes nothing.
    - A video too large for a part comes on its own, without its folder: it belongs to the only
      photo of its name.
    - What is in Google's trash is left out. A file that belongs to no photo is reported.
    - A Takeout is deleted after its import only when that was asked for, every part was read, and
      there was a photo in it (one without any is an export of something else).

  Scenario: A photo and its metadata in one part
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When "spring" is imported
    Then the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |
    And the import brought 1 new photo of 1

  Scenario: The metadata comes in a later part than the photo
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 2.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When "spring" is imported
    Then the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |

  Scenario: The metadata comes in an earlier part than the photo
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
      | 2.zip | Photos of 2026/beach.jpg                            |       |
    When "spring" is imported
    Then the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |

  Scenario: Two photos of one name are two photos
    Given the Takeout "spring" holds
      | part  | file                                                   | link   |
      | 1.zip | Photos of 2026/beach.jpg                               |        |
      | 1.zip | Photos of 2026/beach(1).jpg                            |        |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json    | beach  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata(1).json | beach2 |
    When "spring" is imported
    Then the photos are
      | link   | file      | thumbnail of |
      | beach  | beach.jpg | beach.jpg    |
      | beach2 | beach.jpg | beach(1).jpg |

  Scenario Outline: A photo whose own name ends in a number, or has no ending
    Given the Takeout "spring" holds
      | part         | file                      | link  |
      | <photo in>   | Photos of 2026/<photo>    |       |
      | 2.zip        | Photos of 2026/<metadata> | beach |
    When "spring" is imported
    Then the photos are
      | link  | file   | thumbnail of |
      | beach | <name> | <photo>      |
    And the import found 0 edited copies, 0 clips and no file left over

    Examples:
      | photo        | photo in | metadata                                | name         |
      | beach(0).jpg | 1.zip    | beach(0).jpg.supplemental-metadata.json | beach(0).jpg |
      | beach(0).jpg | 3.zip    | beach(0).jpg.supplemental-metadata.json | beach(0).jpg |
      | beach.jpg    | 1.zip    | beach.supplemental-metadata.json        | beach        |
      | beach(1).jpg | 3.zip    | beach.supplemental-metadata(1).json     | beach        |

  Scenario: A number that is the photo's own is not taken for that of a second photo
    Given the Takeout "spring" holds
      | part  | file                                                   | link   |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json    | beach  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata(1).json | beach2 |
      | 1.zip | Photos of 2026/beach(1).jpg.supplemental-metadata.json | own    |
      | 1.zip | Photos of 2026/beach.jpg                               |        |
      | 1.zip | Photos of 2026/beach(1).jpg                            |        |
    When "spring" is imported
    Then the photos are
      | link   | file         | thumbnail of |
      | beach  | beach.jpg    | beach.jpg    |
      | beach2 | beach.jpg    |              |
      | own    | beach(1).jpg | beach(1).jpg |

  Scenario: An edited copy of a photo whose own name has no ending
    Given the Takeout "spring" holds
      | part  | file                                            | link  |
      | 1.zip | Photos of 2026/beach-edited.jpg                 |       |
      | 1.zip | Photos of 2026/beach.jpg                        |       |
      | 2.zip | Photos of 2026/beach.supplemental-metadata.json | beach |
    When "spring" is imported
    Then the photos are
      | link  | file  | thumbnail of     |
      | beach | beach | beach-edited.jpg |
    And the import found 1 edited copy, 0 clips and no file left over

  Scenario: An edited copy is what is shown
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach-bearbeitet.jpg                 |       |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 2.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When "spring" is imported
    Then the photos are
      | link  | file      | thumbnail of         |
      | beach | beach.jpg | beach-bearbeitet.jpg |
    And the import found 1 edited copy, 0 clips and no file left over

  Scenario: The clip of a motion photo changes nothing
    Given the Takeout "spring" holds
      | part  | file                                                 | link  |
      | 1.zip | Photos of 2026/beach.HEIC                            |       |
      | 1.zip | Photos of 2026/beach.MP4                             |       |
      | 1.zip | Photos of 2026/beach.HEIC.supplemental-metadata.json | beach |
    When "spring" is imported
    Then the photos are
      | link  | file       | thumbnail of |
      | beach | beach.HEIC | beach.HEIC   |
    And the import found 0 edited copies, 1 clip and no file left over

  Scenario: A large video that is a part of its own
    Given the Takeout "spring" holds
      | part          | file                                                | link |
      | 1.zip         | Photos of 2026/show.mp4.supplemental-metadata.json  | show |
      | show-002.mp4  | show-002.mp4                                        |      |
    When "spring" is imported
    Then the photos are
      | link | file     | thumbnail of |
      | show | show.mp4 | show-002.mp4 |

  Scenario: A file that belongs to no photo is reported
    Given the Takeout "spring" holds
      | part  | file                     | link |
      | 1.zip | Photos of 2026/lost.jpg  |      |
    When "spring" is imported
    Then there are no photos
    And the file "Photos of 2026/lost.jpg" is left over

  Scenario: A photo nothing could be read of is known without a thumbnail
    Given the Takeout "spring" holds
      | part  | file                                                  | link    |
      | 1.zip | Photos of 2026/damaged.jpg                            |         |
      | 1.zip | Photos of 2026/damaged.jpg.supplemental-metadata.json | damaged |
    When "spring" is imported
    Then the photos are
      | link    | file        | thumbnail of |
      | damaged | damaged.jpg |              |

  Scenario: What is in the trash is left out
    Given the Takeout "spring" holds a photo that is in the trash
    When "spring" is imported
    Then there are no photos

  Scenario: The next Takeout updates what is known and adds what is new
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And "spring" was imported
    And the Takeout "summer" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
      | 1.zip | Photos of 2026/lake.jpg                             |       |
      | 1.zip | Photos of 2026/lake.jpg.supplemental-metadata.json  | lake  |
    When "summer" is imported
    Then the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |
      | lake  | lake.jpg  | lake.jpg     |
    And the import brought 1 new photo of 2

  Scenario: A Takeout is kept unless its deletion was asked for
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When "spring" is imported
    Then the Takeout "spring" is still there

  Scenario: A Takeout is deleted after its import when that was asked for
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When "spring" is imported and deleted
    Then the Takeout "spring" is gone

  Scenario: A Takeout with a part that could not be read is never deleted
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And part "2.zip" of "spring" is damaged
    When "spring" is imported and deleted
    Then the Takeout "spring" is still there
    And the import has 1 failed part

  Scenario: A Takeout without a photo is never deleted
    Given the Takeout "letters" holds
      | part  | file                 | link |
      | 1.zip | Mail/all letters.txt |      |
    When "letters" is imported and deleted
    Then the Takeout "letters" is still there

  Scenario: Files out of reach fail no part
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And the owner asked to import "spring"
    When the hub's files are out of reach for a step
    And the importer goes on
    Then the import has 0 failed parts
    And the import brought 1 new photo of 1
