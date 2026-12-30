Feature: Ask for large pictures
  In order to look at the photos of a trip, not only at thumbnails
  As the owner
  I want to say of which photos I need a large picture

  Rules:
    - The pictures are made later, in the background.
    - At most 50 photos can be asked for at once; one named twice counts once.
    - When one of them is not known, nothing is asked for.

  Background:
    Given these photos are known
      | link  | file      | taken            |
      | beach | beach.jpg | 2026-07-10 10:00 |
      | lake  | lake.jpg  | 2026-07-11 10:00 |

  Scenario: Photos asked for, one of them twice
    When the owner asks for large pictures of "beach, lake, beach"
    Then large pictures of "beach, lake" are asked for

  Scenario: A photo nobody knows
    When the owner asks for large pictures of "beach, nowhere"
    Then no large picture is asked for, as a photo is not known

  Scenario: Too many at once
    When the owner asks for large pictures of 51 photos
    Then no large picture is asked for, as 51 are too many
