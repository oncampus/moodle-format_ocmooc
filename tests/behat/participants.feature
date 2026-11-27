@format @format_ocmooc
Feature: Participants list and its settings in the OC MOOC course format
  In order to see who takes part in a MOOC
  As a student, teacher or manager
  I need a participants list that respects the privacy settings of the course

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                | city    | country |
      | teacher1 | Tina      | Teacher  | teacher1@example.com | Luebeck | DE      |
      | student1 | Sam       | Student  | student1@example.com | Luebeck | DE      |
      | student2 | Sara      | Student  | student2@example.com | Hamburg | DE      |
      | manager1 | Max       | Manager  | manager1@example.com |         |         |
    And the following "courses" exist:
      | fullname | shortname | idnumber | format | numsections |
      | Course 1 | C1        | C1       | ocmooc | 1           |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | manager1 | C1     | manager        |

  Scenario: Students see full names and cities with the default settings
    Given the following "format_ocmooc > participant settings" exist:
      | course | namedisplay | email | town | country | badges |
      | C1     | 0           | 0     | 1    | 1       | 0      |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "Sara Student" in the "participants" "table"
    And I should see "Hamburg" in the "participants" "table"
    And I should not see "student2@example.com" in the "participants" "table"

  Scenario: Email addresses are shown when the course settings allow it
    Given the following "format_ocmooc > participant settings" exist:
      | course | namedisplay | email |
      | C1     | 0           | 1     |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "student2@example.com" in the "participants" "table"

  Scenario: Participants can be listed by username
    Given the following "format_ocmooc > participant settings" exist:
      | course | namedisplay |
      | C1     | 1           |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "student2" in the "participants" "table"
    And I should not see "Sara Student" in the "participants" "table"

  Scenario: Participants can be anonymised
    Given the following "format_ocmooc > participant settings" exist:
      | course | namedisplay | email |
      | C1     | 2           | 0     |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "User 1" in the "participants" "table"
    And I should not see "Sara Student" in the "participants" "table"
    And I should not see "Sam Student" in the "participants" "table"

  @javascript
  Scenario: Searching the participants list finds a matching participant
    Given the following "format_ocmooc > participant settings" exist:
      | course | namedisplay |
      | C1     | 0           |
    And I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    When I set the field "searchtext" to "Sara"
    And I press "Search"
    Then I should see "Sara Student" in the "participants" "table"
    And I should not see "Tina Teacher" in the "participants" "table"

  @javascript
  Scenario: Searching the participants list without a match shows an empty list
    Given the following "format_ocmooc > participant settings" exist:
      | course | namedisplay |
      | C1     | 0           |
    And I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    When I set the field "searchtext" to "nomatch"
    And I press "Search"
    Then I should see "Nothing to display"

  Scenario: Students with the capability can unenrol themselves from the participants page
    Given the following "permission overrides" exist:
      | capability               | permission | role    | contextlevel | reference |
      | enrol/manual:unenrolself | Allow      | student | Course       | C1        |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "Unenrol me from this course"

  Scenario: Students without the capability cannot unenrol themselves
    Given the following "permission overrides" exist:
      | capability               | permission | role    | contextlevel | reference |
      | enrol/manual:unenrolself | Prevent    | student | Course       | C1        |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should not see "Unenrol me from this course"

  Scenario: Guests are sent back to the course when the guest list is disabled
    Given the format_ocmooc course "C1" allows guest access
    And the following config values are set as admin:
      | config             | value | plugin        |
      | participants_guest | 0     | format_ocmooc |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "guest"
    Then I should see "Enrol in the course"
    And "participants" "table" should not exist

  Scenario: Guests can see the participants list when it is enabled
    Given the format_ocmooc course "C1" allows guest access
    And the following config values are set as admin:
      | config               | value | plugin        |
      | participants_guest   | 1     | format_ocmooc |
      | namedisplay_guest    | 2     | format_ocmooc |
      | profilepicture_guest | 0     | format_ocmooc |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "guest"
    Then I should see "User 1" in the "participants" "table"
    And I should not see "Sara Student"

  Scenario: Participants page of a course in another format redirects to the course
    Given the following "courses" exist:
      | fullname | shortname | idnumber | format |
      | Course 4 | C4        | C4       | topics |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C4     | student |
    When I am on the "C4" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "Course 4"
    And "participants" "table" should not exist

  Scenario: Managers can change the participants settings
    Given the following "format_ocmooc > participant settings" exist:
      | course | namedisplay | email |
      | C1     | 0           | 1     |
    And I am on the "C1" "format_ocmooc > Edit participants" page logged in as "manager1"
    When I set the following fields to these values:
      | namedisplay | Username |
      | email       | 0        |
    And I press "Save changes"
    Then I should see "Success"
    And I log out
    And I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    And I should see "student2" in the "participants" "table"
    And I should not see "Sara Student" in the "participants" "table"
    And I should not see "student2@example.com" in the "participants" "table"

  Scenario: Teachers without the edit capability cannot open the participants settings
    When I am on the "C1" "format_ocmooc > Edit participants" page logged in as "teacher1"
    Then I should see "You do not have the capability to view this page"

  Scenario: Students cannot open the participants settings
    When I am on the "C1" "format_ocmooc > Edit participants" page logged in as "student1"
    Then I should see "You do not have the capability to view this page"

  @javascript
  Scenario: The world map shows the participants of the course
    Given the following config values are set as admin:
      | config          | value | plugin        |
      | displayworldmap | 1     | format_ocmooc |
    And the following "format_ocmooc > locations" exist:
      | city    | country | latitude | longitude |
      | Luebeck | DE      | 53.8655  | 10.6866   |
      | Hamburg | DE      | 53.5511  | 9.9937    |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    And I wait until "#map-overlay" "css_element" does not exist
    Then I should see "Worldmap"
    And "#map" "css_element" should be visible
