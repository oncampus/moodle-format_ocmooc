@format @format_ocmooc
Feature: Social media links in the OC MOOC course format
  In order to share channels related to a MOOC
  As a manager or student
  I need to maintain social media links and see them in the course

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
      | manager1 | Max       | Manager  | manager1@example.com |
    And the following "courses" exist:
      | fullname | shortname | idnumber | format | numsections |
      | Course 1 | C1        | C1       | ocmooc | 1           |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | manager1 | C1     | manager        |

  Scenario: Students see the links of the course
    Given the following "format_ocmooc > social links" exist:
      | course | title        | url                         | type    |
      | C1     | Course video | https://www.example.com/v/1 | youtube  |
      | C1     | Course group | https://www.example.com/g/1 | linkedin |
    When I am on the "C1" "format_ocmooc > Social" page logged in as "student1"
    Then I should see "Course video"
    And I should see "Course group"

  Scenario: The social tab only appears when the course has links
    When I am on the "C1" "course" page logged in as "student1"
    Then I should not see "Social" in the "#moocnav" "css_element"

  Scenario: The social tab appears when the course has a link
    Given the following "format_ocmooc > social links" exist:
      | course | title        | url                         | type    |
      | C1     | Course video | https://www.example.com/v/1 | youtube |
    When I am on the "C1" "course" page logged in as "student1"
    Then I should see "Social" in the "#moocnav" "css_element"

  Scenario: Managers can add a link
    Given I am on the "C1" "format_ocmooc > Edit social" page logged in as "manager1"
    When I set the following fields to these values:
      | title | Course video                |
      | url   | https://www.example.com/v/1 |
      | type  | Youtube                     |
    And I press "Save changes"
    Then I should see "Success"
    And I am on the "C1" "format_ocmooc > Edit social" page
    And I should see "Course video" in the "region-main" "region"
    And I should see "https://www.example.com/v/1" in the "region-main" "region"

  Scenario: Managers see existing links in the overview
    Given the following "format_ocmooc > social links" exist:
      | course | title        | url                         | type    |
      | C1     | Course video | https://www.example.com/v/1 | youtube |
    When I am on the "C1" "format_ocmooc > Edit social" page logged in as "manager1"
    Then I should see "Course video" in the "region-main" "region"

  Scenario: Cancelling the form does not add a link
    Given I am on the "C1" "format_ocmooc > Edit social" page logged in as "manager1"
    And I set the field "title" to "Cancelled link"
    When I press "Cancel"
    And I am on the "C1" "format_ocmooc > Social" page
    Then I should not see "Cancelled link"

  Scenario: Teachers without the edit capability cannot open the social editor
    When I am on the "C1" "format_ocmooc > Edit social" page logged in as "teacher1"
    Then I should see "You do not have the capability to view this page"

  Scenario: Students cannot open the social editor
    When I am on the "C1" "format_ocmooc > Edit social" page logged in as "student1"
    Then I should see "You do not have the capability to view this page"
