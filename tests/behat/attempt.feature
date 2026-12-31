@qtype @qtype_graphplot
Feature: Keep unfinished graphs in a quiz
  As a student
  In order to finish a graph later
  I need my drawing to be there when I come back to its page

  Background:
    Given the following "users" exist:
      | username |
      | student  |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role    |
      | student | C1     | student |
    And the following "activities" exist:
      | activity | name        | course | idnumber | preferredbehaviour |
      | quiz     | Graphs quiz | C1     | quiz1    | deferredfeedback   |
      | quiz     | Lines quiz  | C1     | quiz2    | deferredfeedback   |
    And the following "question categories" exist:
      | contextlevel    | reference | name           |
      | Activity module | quiz1     | Test questions |
      | Activity module | quiz2     | More questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name        | template |
      | Test questions   | graphplot | Half plane  | region   |
      | Test questions   | graphplot | Three bars  | bars     |
      | More questions   | graphplot | Segment     | lines    |
      | More questions   | graphplot | Sketch      | sketch   |
      | More questions   | graphplot | More bars   | bars     |
    And quiz "Graphs quiz" contains the following questions:
      | question   | page |
      | Half plane | 1    |
      | Three bars | 2    |
    And quiz "Lines quiz" contains the following questions:
      | question  | page |
      | Segment   | 1    |
      | Sketch    | 2    |
      | More bars | 3    |

  @javascript
  Scenario: A boundary without a shaded area survives a page change
    Given I am on the "Graphs quiz" "mod_quiz > View" page logged in as "student"
    And I press "Attempt quiz"
    And I press "Add a boundary line"
    And I set the field with xpath "//input[@aria-label='Boundary 1, Start x']" to "-2"
    When I press "Next page"
    And I should see "Set A to 1"
    And I press "Previous page"
    Then the field with xpath "//input[@aria-label='Boundary 1, Start x']" matches value "-2"
    # Removing the line again is a change too.
    And I press "Reset"
    And I press "Next page"
    And I should see "Set A to 1"
    And I press "Previous page"
    And I should see "Shade y"
    And "//input[@aria-label='Boundary 1, Start x']" "xpath_element" should not exist
    # Pages that were only looked at hold no answer.
    And I press "Next page"
    And I press "Finish attempt ..."
    And I should see "Not yet answered" in the "1" "table_row"
    And I should see "Not yet answered" in the "2" "table_row"

  @javascript
  Scenario: Elements that a student removed do not come back
    Given I am on the "Lines quiz" "mod_quiz > View" page logged in as "student"
    And I press "Attempt quiz"
    # The teacher has drawn the first segment.
    And I press "Delete Segment 1"
    And I press "Next page"
    And I press "Add a line"
    And I press "Next page"
    And I set the field with xpath "//input[@aria-label='A, Height']" to "4"
    When I press "Previous page"
    Then "Delete Line 1" "button" should exist
    And I press "Delete Line 1"
    And I press "Previous page"
    And "Add a segment" "button" should exist
    And "Delete Segment 1" "button" should not exist
    And I press "Reset"
    And "Delete Segment 1" "button" should exist
    And I press "Next page"
    And "Add a line" "button" should exist
    And "Delete Line 1" "button" should not exist
    And I press "Next page"
    And the field with xpath "//input[@aria-label='A, Height']" matches value "4"
    And I press "Reset"
    And I press "Finish attempt ..."
    And I should see "Not yet answered" in the "1" "table_row"
    And I should see "Not yet answered" in the "2" "table_row"
    And I should see "Not yet answered" in the "3" "table_row"
