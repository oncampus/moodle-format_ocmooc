@format @format_ocmooc
Feature: Course views and administration of the OC MOOC course format
  In order to use the additional views of a MOOC
  As a guest, student or administrator
  I need working badges, forum list, enrolment button and plugin settings

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | student1 | Sam       | Student  | student1@example.com |
    And the following "courses" exist:
      | fullname | shortname | idnumber | format | numsections |
      | Course 1 | C1        | C1       | ocmooc | 1           |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |

  Scenario: Guests see the enrol button
    Given the format_ocmooc course "C1" allows guest access
    When I am on the "C1" "course" page logged in as "guest"
    Then I should see "Enrol in the course"

  Scenario: Enrolled students do not see the enrol button
    When I am on the "C1" "course" page logged in as "student1"
    Then I should not see "Enrol in the course"

  Scenario: The badges page tells students that no badges exist
    When I am on the "C1" "format_ocmooc > Badges" page logged in as "student1"
    Then I should see "no badges available"
    And I should see "No badges have been earned yet"

  Scenario: The badges page lists the badges of the course
    Given the following "core_badges > Badge" exists:
      | name        | Course badge                 |
      | course      | C1                           |
      | type        | 2                            |
      | description | Synthetic test badge         |
      | image       | badges/tests/behat/badge.png |
      | status      | 1                            |
    And the following "core_badges > Issued badge" exists:
      | badge | Course badge |
      | user  | student1     |
    When I am on the "C1" "format_ocmooc > Badges" page logged in as "student1"
    Then I should see "Course badge" in the ".badge-list-all" "css_element"
    And I should see "Course badge" in the ".badge-list-my" "css_element"

  Scenario: The forum list links to the forums of the course
    Given the following "activities" exist:
      | activity | name            | course | section |
      | forum    | Questions forum | C1     | 1       |
    And I am on the "C1" "format_ocmooc > Forum list" page logged in as "student1"
    When I follow "Questions forum"
    Then I should see "Add discussion topic"

  Scenario: Administrators find the plugin settings
    Given I log in as "admin"
    When I navigate to "Plugins > Course formats > OC MOOC" in site administration
    Then I should see "Participantslist and worldmap global"
    And I should see "Display worldmap"
