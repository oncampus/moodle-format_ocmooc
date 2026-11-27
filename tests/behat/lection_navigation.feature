@format @format_ocmooc
Feature: Chapters and lections in the OC MOOC course format
  In order to work through a MOOC step by step
  As a student, teacher or manager
  I need to navigate between chapters and lections

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Tina      | Teacher  | teacher1@example.com |
      | student1 | Sam       | Student  | student1@example.com |
      | manager1 | Max       | Manager  | manager1@example.com |
    And the following "courses" exist:
      | fullname | shortname | idnumber | format | numsections | enablecompletion |
      | Course 1 | C1        | C1       | ocmooc | 4           | 1                |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | manager1 | C1     | manager        |
    And the following "format_ocmooc > lections" exist:
      | course | section | chapter |
      | C1     | 2       | 1       |
      | C1     | 3       | 1       |
    And the following "activities" exist:
      | activity | name         | course | section | completion |
      | page     | Welcome page | C1     | 2       | 1          |
      | page     | Reading page | C1     | 3       | 1          |

  Scenario: The course page shows the first lection of the first chapter
    When I am on the "C1" "course" page logged in as "student1"
    Then I should see "Welcome page" in the "region-main" "region"
    And I should not see "Reading page" in the "region-main" "region"

  Scenario: A lection can be opened by its chapter and lection number
    When I am on the "C1 > 1 > 2" "format_ocmooc > Lection" page logged in as "student1"
    Then I should see "Reading page" in the "region-main" "region"
    And I should not see "Welcome page" in the "region-main" "region"

  Scenario: Students move between lections with the footer links
    Given I am on the "C1 > 1 > 1" "format_ocmooc > Lection" page logged in as "student1"
    When I click on "Next lesson" "link"
    Then I should see "Reading page" in the "region-main" "region"
    And I click on "Previous lesson" "link"
    And I should see "Welcome page" in the "region-main" "region"

  Scenario: A chapter without lections shows no activities
    When I am on the "C1 > 2 > 1" "format_ocmooc > Lection" page logged in as "student1"
    Then I should not see "Welcome page" in the "region-main" "region"
    And I should not see "Reading page" in the "region-main" "region"

  Scenario: The MOOC navigation links to all course areas
    When I am on the "C1" "course" page logged in as "student1"
    Then I should see "Course content" in the "#moocnav" "css_element"
    And I should see "Participants" in the "#moocnav" "css_element"
    And I should see "Badges" in the "#moocnav" "css_element"
    And I should see "Forum list" in the "#moocnav" "css_element"

  Scenario: The MOOC navigation links lead to the course areas
    Given I am on the "C1" "course" page logged in as "student1"
    When I click on "Badges" "link" in the "#moocnav" "css_element"
    Then I should see "All Badges"

  @javascript
  Scenario: The lection bar lists the lections of the chapter and their progress
    When I am on the "C1" "course" page logged in as "student1"
    Then I should see "Lection 1" in the "#oc-section-navigation" "css_element"
    And I should see "Lection 2" in the "#oc-section-navigation" "css_element"
    And I should see "0%" in the "#oc-section-navigation" "css_element"

  @javascript
  Scenario: Students open a lection from the lection bar
    Given I am on the "C1" "course" page logged in as "student1"
    When I click on "Lection 2" "link" in the "#oc-section-navigation" "css_element"
    Then I should see "Reading page" in the "region-main" "region"

  @javascript
  Scenario: Teachers see all lections in edit mode
    Given I am on the "C1" "course" page logged in as "teacher1"
    When I turn editing mode on
    Then I should see "Welcome page" in the "region-main" "region"
    And I should see "Reading page" in the "region-main" "region"

  @javascript
  Scenario: Managers can add a chapter in edit mode
    Given I am on the "C1" "course" page logged in as "manager1"
    And I turn editing mode on
    When I click on "Add an chapter" "link"
    Then I should see "Chapter 3"
