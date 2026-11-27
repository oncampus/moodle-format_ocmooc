@format @format_ocmooc @javascript
Feature: Lazy loading of embedded H5P content in the edit mode of the OC MOOC course format
  In order to edit large courses quickly
  As a manager
  I need embedded H5P content to load only on request

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email                |
      | manager1 | Max       | Manager  | manager1@example.com |
    And the following "courses" exist:
      | fullname | shortname | idnumber | format | numsections |
      | Course 1 | C1        | C1       | ocmooc | 2           |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | manager1 | C1     | manager |
    And the following "format_ocmooc > lections" exist:
      | course | section | chapter |
      | C1     | 2       | 1       |

  Scenario: An embedded H5P content is replaced by a placeholder
    Given the following "activities" exist:
      | activity | name        | course | section | intro                                                  |
      | label    | H5P content | C1     | 2       | <iframe src="/mod/hvp/embed.php?id=1"></iframe>        |
    When I am on the "C1" "course" page logged in as "manager1"
    And I turn editing mode on
    Then I should see "Load H5P preview"
    And I should see "Interactive H5P content"
    And "iframe.h5p-lazy-frame" "css_element" should not be visible

  Scenario: The placeholder loads the H5P content on request
    Given the following "activities" exist:
      | activity | name        | course | section | intro                                                  |
      | label    | H5P content | C1     | 2       | <iframe src="/mod/hvp/embed.php?id=1"></iframe>        |
    And I am on the "C1" "course" page logged in as "manager1"
    And I turn editing mode on
    When I click on "Load H5P preview" "button"
    Then "iframe.h5p-lazy-frame" "css_element" should be visible
    And I should not see "Load H5P preview"

  Scenario: Other embedded content is not replaced
    Given the following "activities" exist:
      | activity | name          | course | section | intro                                                 |
      | label    | Other content | C1     | 2       | <iframe src="https://www.example.com/video"></iframe> |
    When I am on the "C1" "course" page logged in as "manager1"
    And I turn editing mode on
    Then "iframe[src='https://www.example.com/video']" "css_element" should exist
    And "iframe.h5p-lazy-frame" "css_element" should not exist
    And I should not see "Load H5P preview"
