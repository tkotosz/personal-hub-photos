Feature: Ask for clips
  In order to play the videos of a trip in any browser
  As the owner
  I want to say of which videos I need a clip

  Rules:
    - The clips are made later, in the background.
    - At most 50 can be asked for at once; one named twice counts once.
    - When one of them is not known, nothing is asked for.
    - A photo gets no clip, nor does a video longer than 15 minutes. Asking for one is no error.

  Background:
    Given these photos are known
      | link    | file        | taken            |
      | beach   | beach.jpg   | 2026-07-10 10:00 |
      | show    | show.mp4    | 2026-07-11 10:00 |
      | concert | concert.mp4 | 2026-07-11 20:00 |
      | march   | march.mp4   | 2026-07-12 10:00 |
    And the video "concert" takes 15 minutes
    And the video "march" takes 15.1 minutes

  Scenario: Videos asked for, one of them twice, with a photo and one that is too long
    When the owner asks for clips of "show, beach, concert, march, show"
    Then the answer names "show, beach, concert, march"
    And clips of "show, concert" are wanted

  Scenario: A video nobody knows
    When the owner asks for clips of "show, nowhere"
    Then no clip is asked for, as a video is not known
    And no clip is wanted

  Scenario: Too many at once
    When the owner asks for clips of 51 videos
    Then no clip is asked for, as 51 are too many
