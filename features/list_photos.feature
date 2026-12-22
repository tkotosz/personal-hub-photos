Feature: Find photos
  In order to see what was where and when
  As the owner
  I want my photos by time, place, person, kind and text

  Rules:
    - The latest taken first, a page at a time.
    - A photo is listed when it meets everything asked for.

  Background:
    Given these photos are known
      | link  | file      | taken            | latitude | longitude | people          | description     |
      | beach | beach.jpg | 2026-07-10 10:00 | 10.0000  | 20.0000   | Ada Example     | At the sea      |
      | pier  | pier.jpg  | 2026-07-10 11:00 | 10.0050  | 20.0000   |                 |                 |
      | show  | show.mp4  | 2026-08-01 20:00 |          |           | Bo Sample       | 100% live       |
      | lake  | lake.jpg  | 2026-06-30 23:59 | -30.0000 | 179.9999  | Ada Example, Bo Sample | |

  Scenario: The latest taken first, a page at a time
    When the owner looks at the first 3 photos
    Then the photos found are "show, pier, beach" of 4, and more follow
    When the owner looks at the next 3 photos
    Then the photos found are "lake" of 4

  Scenario: From a time, until before another
    When the owner looks for photos from "2026-07-01" to "2026-07-10 11:00"
    Then the photos found are "beach" of 1

  Scenario: Near a point
    When the owner looks for photos at most 100 meters from 10.0001, 20.0001
    Then the photos found are "beach" of 1
    When the owner looks for photos at most 1000 meters from 10.0001, 20.0001
    Then the photos found are "pier, beach" of 2

  Scenario: Near a point across the date line
    When the owner looks for photos at most 100 meters from -30.0000, -179.9999
    Then the photos found are "lake" of 1

  Scenario: With a person
    When the owner looks for photos with "ada"
    Then the photos found are "beach, lake" of 2

  Scenario: By a text of the name or the description, as it is written
    When the owner looks for photos about "SEA"
    Then the photos found are "beach" of 1
    When the owner looks for photos about "100%"
    Then the photos found are "show" of 1
    When the owner looks for photos about "_"
    Then the photos found are "" of 0

  Scenario: Only videos
    When the owner looks for videos
    Then the photos found are "show" of 1
