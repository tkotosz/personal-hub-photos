Feature: Show many photos
  In order to see the photos of a whole trip without waiting for each
  As the owner
  I want to read them by their ids at once

  Background:
    Given these photos are known
      | link  | file      | taken            |
      | beach | beach.jpg | 2026-07-10 10:00 |
      | lake  | lake.jpg  | 2026-07-11 10:00 |
      | pier  | pier.jpg  | 2026-07-12 10:00 |

  Scenario: In the order they were asked for, also one that is not there and one asked for twice
    When the owner opens the photos "pier, nowhere, beach, pier"
    Then the photos shown are "pier, -, beach, pier"

  Scenario: As many as can be read at once
    When the owner opens 200 photos nobody knows
    Then 200 photos are not there

  Scenario: Too many at once
    When the owner opens 201 photos nobody knows
    Then none is shown, as 201 are too many
