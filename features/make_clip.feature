Feature: Make a clip
  In order to play the videos of a trip in any browser
  As the owner
  I want the clips I asked for made of the files of my videos

  Rules:
    - A clip is made only when it was asked for, and once.
    - It shows what Google Photos shows: the edited copy, or else the video's own file.
    - A video whose file no import brought yet gets its clip once one did.
    - A clip that fails three times has failed: it is not tried again until it is asked for again.
    - Files out of reach are no failure: the clip is made some minutes later.
    - A clip the hub's files don't take has failed once more: making it again costs as much as the first time.
    - A disk without room is no failure: the video is looked at again an hour later, and the others go on.

  Background:
    Given the Takeout "spring" holds
      | part  | file                                                  | link    |
      | 1.zip | Photos of 2026/show.mp4                               |         |
      | 1.zip | Photos of 2026/show.mp4.supplemental-metadata.json    | show    |
      | 1.zip | Photos of 2026/waves.mov                              |         |
      | 1.zip | Photos of 2026/waves-edited.mov                       |         |
      | 1.zip | Photos of 2026/waves.mov.supplemental-metadata.json   | waves   |
      | 1.zip | Photos of 2026/damaged.mp4                            |         |
      | 1.zip | Photos of 2026/damaged.mp4.supplemental-metadata.json | damaged |

  Scenario: The clips asked for
    Given "spring" was imported
    And clips of "show, waves" were asked for
    Then the clip of "show" is waiting
    And the clip of "damaged" was not asked for
    When the wanted clips are made
    Then the clips are
      | link  | made of          |
      | show  | show.mp4         |
      | waves | waves-edited.mov |
    And the clip of "show" is ready

  Scenario: One that is there is not made again
    Given "spring" was imported
    And clips of "show" were asked for
    When the wanted clips are made
    And clips of "show" are asked for again
    And the wanted clips are made
    Then 1 clip was tried

  Scenario: A video whose file comes with a later import
    Given these photos are known
      | link | file     | taken            |
      | show | show.mp4 | 2026-07-10 10:00 |
    And clips of "show" were asked for
    When the wanted clips are made
    Then the clip of "show" is waiting
    When "spring" is imported
    And the wanted clips are made
    Then the clip of "show" is ready

  Scenario: One that fails three times
    Given "spring" was imported
    And clips of "damaged, show" were asked for
    When the wanted clips are made
    Then 2 clips were tried
    And the clip of "damaged" is waiting
    And the clip of "show" is ready
    When 5 minutes pass
    And the wanted clips are made
    Then the clip of "damaged" is waiting
    When 5 minutes pass
    And the wanted clips are made
    Then the clip of "damaged" has failed
    And 4 clips were tried
    When 5 minutes pass
    And the wanted clips are made
    Then 4 clips were tried
    When clips of "damaged" are asked for again
    Then the clip of "damaged" is waiting
    When the wanted clips are made
    Then 5 clips were tried

  Scenario: A video whose file is gone
    Given "spring" was imported
    And clips of "show" were asked for
    And the file "show.mp4" is gone when its clip is made
    When the wanted clips are made
    And 5 minutes pass
    And the wanted clips are made
    And 5 minutes pass
    And the wanted clips are made
    Then the clip of "show" has failed

  Scenario: Files out of reach, more often than a clip may fail
    Given "spring" was imported
    And clips of "show" were asked for
    When the hub's files are out of reach for a clip 4 times, 5 minutes apart
    Then the clip of "show" is waiting
    When the wanted clips are made
    Then the clip of "show" is ready

  Scenario: Files that don't take the clip
    Given "spring" was imported
    And clips of "show" were asked for
    And the hub's files take no clip
    When the wanted clips are made
    Then the clip of "show" is waiting
    When 5 minutes pass
    And the wanted clips are made
    And 5 minutes pass
    And the wanted clips are made
    Then the clip of "show" has failed
    And 3 clips were tried

  Scenario: A disk without room for a video
    Given "spring" was imported
    And clips of "show, waves" were asked for
    And the disk has no room for "show.mp4"
    When the wanted clips are made
    Then the clip of "show" is waiting
    And the clip of "waves" is ready
    When the disk has room for "show.mp4" again
    And 55 minutes pass
    And the wanted clips are made
    Then the clip of "show" is waiting
    When 5 minutes pass
    And the wanted clips are made
    Then the clip of "show" is ready
