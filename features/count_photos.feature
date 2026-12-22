Feature: Count photos by month
  In order to go to a time in years of photos
  As the owner
  I want to know which months have photos, and how many

  Scenario: The months with photos, the latest first
    Given these photos are known
      | link  | file      | taken            |
      | beach | beach.jpg | 2026-07-10 10:00 |
      | pier  | pier.jpg  | 2026-07-31 23:59 |
      | lake  | lake.jpg  | 2025-12-31 12:00 |
    When the owner counts the photos by month
    Then the months are "2026-07: 2, 2025-12: 1"
