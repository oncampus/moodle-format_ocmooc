@format @format_ocmooc @javascript @accessibility
Feature: Accessibility of the OC MOOC course format
  In order to use a MOOC with assistive technologies
  As a guest, student, teacher or manager
  I need all pages of the OC MOOC course format to meet WCAG 2.x AA

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                | city    | country |
      | teacher1 | Tina      | Teacher  | teacher1@example.com | Luebeck | DE      |
      | student1 | Sam       | Student  | student1@example.com | Luebeck | DE      |
      | student2 | Sara      | Student  | student2@example.com | Hamburg | DE      |
      | manager1 | Max       | Manager  | manager1@example.com |         |         |
    And the following "courses" exist:
      | fullname | shortname | idnumber | format | numsections | enablecompletion |
      | Course 1 | C1        | C1       | ocmooc | 4           | 1                |
      | Course 2 | C2        | C2       | ocmooc | 0           | 0                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |
      | manager1 | C1     | manager        |
      | teacher1 | C2     | editingteacher |
      | student1 | C2     | student        |
    And the following "format_ocmooc > lections" exist:
      | course | section | chapter |
      | C1     | 2       | 1       |
      | C1     | 3       | 1       |
    And the following "activities" exist:
      | activity | name         | course | section | completion |
      | page     | Welcome page | C1     | 2       | 1          |
      | page     | Reading page | C1     | 3       | 1          |

  Scenario: First lection of a course as student
    When I am on the "C1" "course" page logged in as "student1"
    Then I should see "Welcome page" in the "region-main" "region"
    And the page should meet accessibility standards

  Scenario: Last lection with completion progress as student
    When I am on the "C1 > 1 > 2" "format_ocmooc > Lection" page logged in as "student1"
    Then I should see "Reading page" in the "region-main" "region"
    And the page should meet accessibility standards

  Scenario: Chapter without lections as student
    When I am on the "C1 > 2 > 1" "format_ocmooc > Lection" page logged in as "student1"
    Then I should not see "Welcome page" in the "region-main" "region"
    And the page should meet accessibility standards

  Scenario: Course without chapters as student
    When I am on the "C2" "course" page logged in as "student1"
    Then the page should meet accessibility standards

  Scenario: Course without chapters as teacher
    When I am on the "C2" "course" page logged in as "teacher1"
    Then I should see "Add an chapter" in the "region-main" "region"
    And the page should meet accessibility standards

  Scenario: Course page with enrol button as guest
    Given the format_ocmooc course "C1" allows guest access
    When I am on the "C1" "course" page logged in as "guest"
    Then I should see "Enrol in the course"
    And the page should meet accessibility standards

  Scenario: MOOC navigation with opened dropdown menu as student
    Given the following "permission overrides" exist:
      | capability               | permission | role    | contextlevel | reference |
      | enrol/manual:unenrolself | Allow      | student | Course       | C1        |
    And I am on the "C1" "course" page logged in as "student1"
    When I click on "#moocnavDropdownMenu" "css_element"
    Then the "#moocnav" "css_element" should meet accessibility standards

  Scenario: Course page in edit mode as teacher
    Given I am on the "C1" "course" page logged in as "teacher1"
    When I turn editing mode on
    Then I should see "Reading page" in the "region-main" "region"
    And the page should meet accessibility standards

  Scenario: Opened section action menu in edit mode
    Given I am on the "C1" "course" page logged in as "teacher1"
    And I turn editing mode on
    When I open section "2" edit menu
    Then the "#section-2" "css_element" should meet accessibility standards

  Scenario: Activity chooser dialogue in edit mode
    Given I am on the "C1" "course" page logged in as "teacher1"
    And I turn editing mode on
    When I click on "//button[@data-action='open-chooser' and not(@data-beforemod)]" "xpath_element" in the "#section-2" "css_element"
    Then ".modal-dialog" "css_element" should be visible
    And the ".modal-dialog" "css_element" should meet accessibility standards

  Scenario: Delete section dialogue in edit mode
    Given I am on the "C1" "course" page logged in as "teacher1"
    And I turn editing mode on
    And I open section "2" edit menu
    When I choose "Delete" in the open action menu
    Then ".modal-dialog" "css_element" should be visible
    And the ".modal-dialog" "css_element" should meet accessibility standards

  Scenario: Participants list as student
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "Sara Student"
    And the page should meet accessibility standards

  Scenario: Participants search without results as student
    Given I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    When I set the field "searchtext" to "nomatch"
    And I press "Search"
    Then I should see "Nothing to display"
    And the page should meet accessibility standards

  Scenario: Participants list with anonymised names as student
    Given the following "format_ocmooc > participant settings" exist:
      | course | profilepicture | namedisplay | email | town | country | badges |
      | C1     | 1              | 2           | 0     | 1    | 1       | 0      |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    Then I should see "User 1"
    And I should not see "Sara Student" in the "participants" "table"
    And the page should meet accessibility standards

  Scenario: Participants page with world map as student
    Given the following config values are set as admin:
      | config          | value | plugin        |
      | displayworldmap | 1     | format_ocmooc |
    And the following "format_ocmooc > locations" exist:
      | city    | country | latitude | longitude |
      | Luebeck | DE      | 53.8655  | 10.6866   |
      | Hamburg | DE      | 53.5511  | 9.9937    |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "student1"
    And I wait until "#map-overlay" "css_element" does not exist
    Then the page should meet accessibility standards

  Scenario: Participants list as guest
    Given the format_ocmooc course "C1" allows guest access
    And the following config values are set as admin:
      | config             | value | plugin        |
      | participants_guest | 1     | format_ocmooc |
    When I am on the "C1" "format_ocmooc > Participants" page logged in as "guest"
    Then the page should meet accessibility standards

  Scenario: Participants settings form as manager
    When I am on the "C1" "format_ocmooc > Edit participants" page logged in as "manager1"
    Then I should see "Display method for the username"
    And the page should meet accessibility standards

  Scenario: Social media links as student
    Given the following "format_ocmooc > social links" exist:
      | course | title        | url                         | type    |
      | C1     | Course video | https://www.example.com/v/1 | youtube |
    When I am on the "C1" "format_ocmooc > Social" page logged in as "student1"
    Then I should see "Course video"
    And the page should meet accessibility standards

  Scenario: Social media page without links as student
    When I am on the "C1" "format_ocmooc > Social" page logged in as "student1"
    Then the page should meet accessibility standards

  Scenario: Social media editor with existing link as manager
    Given the following "format_ocmooc > social links" exist:
      | course | title        | url                         | type    |
      | C1     | Course video | https://www.example.com/v/1 | youtube |
    When I am on the "C1" "format_ocmooc > Edit social" page logged in as "manager1"
    Then I should see "Course video" in the "region-main" "region"
    And the page should meet accessibility standards

  Scenario: Social media editor with validation errors as manager
    Given I am on the "C1" "format_ocmooc > Edit social" page logged in as "manager1"
    When I press "Save changes"
    Then I should see "Required"
    And the page should meet accessibility standards

  Scenario: Badges page with an awarded badge as student
    Given the following "core_badges > Badge" exists:
      | name        | Course badge                 |
      | course      | C1                           |
      | description | Synthetic test badge         |
      | image       | badges/tests/behat/badge.png |
      | status      | 1                            |
    And the following "core_badges > Issued badge" exists:
      | badge | Course badge |
      | user  | student1     |
    When I am on the "C1" "format_ocmooc > Badges" page logged in as "student1"
    Then I should see "Course badge"
    And the page should meet accessibility standards

  Scenario: Badges page without badges as student
    When I am on the "C1" "format_ocmooc > Badges" page logged in as "student1"
    Then I should see "no badges available"
    And the page should meet accessibility standards

  Scenario: Forum list as student
    Given the following "activities" exist:
      | activity | name            | course | section |
      | forum    | Questions forum | C1     | 2       |
    When I am on the "C1" "format_ocmooc > Forum list" page logged in as "student1"
    Then I should see "Questions forum"
    And the page should meet accessibility standards
