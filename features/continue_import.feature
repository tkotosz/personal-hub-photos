Feature: Import a Takeout
  In order to find my photos by when, where and who
  As the owner
  I want every photo of a Takeout known, with its link and a thumbnail, and its file kept

  Rules:
    - A photo is known by its link: importing it again updates it, and never doubles it.
    - An album is exported with links of its own. A new photo with the file and the moment of one known
      before is that photo. It has the link that came into Google Photos first, and is known by the
      other one too.
    - A photo and its metadata can be in different parts, in either order.
    - An edited copy is what Google Photos shows: its picture takes the place of its original's.
    - A motion photo's clip belongs to its photo, and changes nothing.
    - A video too large for a part comes on its own, without its folder: it belongs to the only
      photo of its name.
    - What is in Google's trash is left out. A file that belongs to no photo is reported.
    - Every photo and video file is kept as it came, once, in the folder of the month its photo was
      taken: the edited copy and the clip beside the photo's own file. The same file in an album, or in
      a later Takeout, is not kept again. Two files of one name in a month: the second gets a number.
    - A file that belongs to no photo is kept too, in a folder of its import.
    - The picture of a photo that is known is not read again, unless an edited copy was shown.
    - A Takeout is deleted after its import only when that was asked for, every part was read and every
      file of it kept, and there was a photo in it (one without any is an export of something else).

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

  Scenario: An album exported later brings no photo a second time
    Given the Takeout "spring" holds
      | part  | file                                                | link  | added            |
      | 1.zip | Photos of 2026/beach.jpg                            |       |                  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach | 2026-07-10 10:01 |
    And "spring" was imported
    And the Takeout "album" holds
      | part  | file                                      | link           | added            |
      | 1.zip | Trip/beach.jpg                            |                |                  |
      | 1.zip | Trip/beach.jpg.supplemental-metadata.json | beach in album | 2026-07-20 18:00 |
      | 1.zip | Trip/lake.jpg                             |                |                  |
      | 1.zip | Trip/lake.jpg.supplemental-metadata.json  | lake in album  | 2026-07-20 18:00 |
    When "album" is imported
    Then the photos are
      | link          | file      | thumbnail of |
      | beach         | beach.jpg | beach.jpg    |
      | lake in album | lake.jpg  | lake.jpg     |
    And the import brought 1 new photo of 2
    And the import stored 1 file of 2

  Scenario: An album exported before the year gives way to the photo in the library
    Given the Takeout "album" holds
      | part  | file                                      | link           | added            |
      | 1.zip | Trip/beach.jpg                            |                |                  |
      | 1.zip | Trip/beach.jpg.supplemental-metadata.json | beach in album | 2026-07-20 18:00 |
    And "album" was imported
    And the Takeout "summer" holds
      | part  | file                                                | link  | added            |
      | 1.zip | Photos of 2026/beach.jpg                            |       |                  |
      | 1.zip | Photos of 2026/beach-edited.jpg                     |       |                  |
      | 2.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach | 2026-07-10 10:01 |
    When "summer" is imported
    Then the photos are
      | link  | file      | thumbnail of     |
      | beach | beach.jpg | beach-edited.jpg |
    And the import brought 0 new photos of 1

  Scenario Outline: Photos that only look the same are two
    Given the Takeout "spring" holds
      | part  | file                                                | link  | taken            | content |
      | 1.zip | Photos of 2026/beach.jpg                            |       |                  | sand    |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach | 2026-07-10 10:00 |         |
    And "spring" was imported
    And the Takeout "album" holds
      | part  | file                                      | link  | taken   | content   |
      | 1.zip | Trip/beach.jpg                            |       |         | <content> |
      | 1.zip | Trip/beach.jpg.supplemental-metadata.json | other | <taken> |           |
    When "album" is imported
    Then the import brought 1 new photo of 1

    Examples:
      | taken            | content |
      | 2026-07-10 10:00 | sea     |
      | 2026-07-10 10:01 | sand    |

  Scenario: A part of an album that failed is read later
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And "spring" was imported
    And the Takeout "album" holds
      | part  | file                                      | link           |
      | 1.zip | Trip/beach.jpg                            |                |
      | 1.zip | Trip/beach.jpg.supplemental-metadata.json | beach in album |
      | 2.zip | Trip/beach-edited.jpg                     |                |
    And part "2.zip" of "album" is damaged
    And "album" was imported
    And part "2.zip" of "album" was repaired
    When "album" is imported
    Then the photos are
      | link  | file      | thumbnail of     |
      | beach | beach.jpg | beach-edited.jpg |
    And the import found 1 edited copy, 0 clips and no file left over

  Scenario: A part of an album that says which photo it was fails, and is read again
    Given the Takeout "spring" holds
      | part  | file                                                | link  | added            |
      | 1.zip | Photos of 2026/beach.jpg                            |       |                  |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach | 2026-07-10 10:01 |
    And "spring" was imported
    And the Takeout "album" holds
      | part  | file                                          | link           | added            |
      | 1.zip | Trip/beach.jpg                                |                |                  |
      | 2.zip | Trip/beach.jpg.supplemental-metadata.json     | beach in album | 2026-07-20 18:00 |
      | 2.zip | Trip/too large.mp4                            |                |                  |
      | 2.zip | Trip/too large.mp4.supplemental-metadata.json | large          | 2026-07-20 18:00 |
    And "album" was imported
    When "album" is imported
    Then the photos are
      | link  | file          | thumbnail of  |
      | beach | beach.jpg     | beach.jpg     |
      | large | too large.mp4 | too large.mp4 |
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

  Scenario: The files are kept by the month of their photo
    Given the Takeout "spring" holds
      | part         | file                                                 | link  | taken            |
      | 1.zip        | Photos of 2026/beach.HEIC                            |       |                  |
      | 1.zip        | Photos of 2026/beach.MP4                             |       |                  |
      | 1.zip        | Photos of 2026/beach-edited.HEIC                     |       |                  |
      | 1.zip        | Photos of 2026/beach.HEIC.supplemental-metadata.json | beach | 2026-07-31 23:30 |
      | 1.zip        | Photos of 2026/show.mp4.supplemental-metadata.json   | show  | 2025-01-02 10:00 |
      | 1.zip        | Photos of 2026/lost.jpg                              |       |                  |
      | show-002.mp4 | show-002.mp4                                         |       |                  |
    When "spring" is imported
    Then the files kept are
      | file                                         | content           |
      | photos/originals/2025/01/show.mp4            | show-002.mp4      |
      | photos/originals/2026/07/beach-edited.HEIC   | beach-edited.HEIC |
      | photos/originals/2026/07/beach.HEIC          | beach.HEIC        |
      | photos/originals/2026/07/beach.MP4           | beach.MP4         |
      | photos/originals/unmatched/spring/lost.jpg   | lost.jpg          |
    And the import stored 5 files of 5

  Scenario: A file that came before its metadata is moved to its month
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach-edited.jpg                     |       |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 2.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When the owner asks to import "spring"
    And the importer does a step
    Then the files kept are
      | file                                     | content         |
      | photos/originals/waiting/beach-edited.jpg | beach-edited.jpg |
      | photos/originals/waiting/beach.jpg       | beach.jpg       |
    When the importer goes on
    Then the files kept are
      | file                                     | content         |
      | photos/originals/2026/07/beach-edited.jpg | beach-edited.jpg |
      | photos/originals/2026/07/beach.jpg       | beach.jpg       |
    And 2 files were sent to the hub's files

  Scenario: Two files of one name in a month
    Given the Takeout "spring" holds
      | part  | file                                               | link   | content |
      | 1.zip | Photos of 2026/beach.jpg                           |        | sand    |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach  |         |
      | 1.zip | Trip/beach.jpg                                     |        | sea     |
      | 1.zip | Trip/beach.jpg.supplemental-metadata.json          | beach2 |         |
    When "spring" is imported
    Then the files kept are
      | file                                   | content |
      | photos/originals/2026/07/beach (2).jpg | sea     |
      | photos/originals/2026/07/beach.jpg     | sand    |

  Scenario: The same photo in an album is kept once
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
      | 1.zip | Trip/beach.jpg                                      |       |
      | 2.zip | Trip/beach.jpg.supplemental-metadata.json           | beach |
    When "spring" is imported
    Then the files kept are
      | file                               | content   |
      | photos/originals/2026/07/beach.jpg | beach.jpg |
    And 1 file was sent to the hub's files
    And the import stored 1 file of 1

  Scenario: A later Takeout stores only what is new, and reads no known picture again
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
    Then the import stored 1 file of 2
    And 2 files were sent to the hub's files
    And 2 pictures were read

  Scenario: A photo whose edit was taken back is shown as it was
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach-edited.jpg                     |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And "spring" was imported
    And the Takeout "summer" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    When "summer" is imported
    Then the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |

  Scenario: A Takeout with a file the hub's files did not take is never deleted
    Given the Takeout "spring" holds
      | part  | file                                                    | link  |
      | 1.zip | Photos of 2026/too large.mp4                            |       |
      | 1.zip | Photos of 2026/too large.mp4.supplemental-metadata.json | large |
      | 1.zip | Photos of 2026/beach.jpg                                |       |
      | 1.zip | Photos of 2026/beach.jpg.supplemental-metadata.json     | beach |
    When "spring" is imported and deleted
    Then the Takeout "spring" is still there
    And the import has 1 failed part
    And the files kept are
      | file                               | content   |
      | photos/originals/2026/07/beach.jpg | beach.jpg |

  Scenario: A part that was broken off while its files were sent is read again
    Given the Takeout "spring" holds
      | part  | file                                                | link  |
      | 1.zip | Photos of 2026/beach.jpg                            |       |
      | 2.zip | Photos of 2026/beach.jpg.supplemental-metadata.json | beach |
    And the owner asked to import "spring"
    When the hub's files take nothing for a step
    And the importer goes on
    Then the files kept are
      | file                               | content   |
      | photos/originals/2026/07/beach.jpg | beach.jpg |
    And the photos are
      | link  | file      | thumbnail of |
      | beach | beach.jpg | beach.jpg    |
    And the import has 0 failed parts
