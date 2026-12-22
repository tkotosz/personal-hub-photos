Feature: Show a photo
  In order to know more of one photo
  As the owner
  I want to read it by its id

  Scenario: A photo that is known
    Given these photos are known
      | link  | file      | taken            |
      | beach | beach.jpg | 2026-07-10 10:00 |
    When the owner opens the photo "beach"
    Then the photo shown is "beach"

  Scenario: One that is not
    When the owner opens a photo nobody knows
    Then there is no such photo
