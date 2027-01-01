@qtype @qtype_graphplot @_switch_window
Feature: Preview graph plot questions
  As a teacher
  In order to check my graph plot questions will work for students
  I need to preview them

  Background:
    Given the following "users" exist:
      | username |
      | teacher  |
    And the following "courses" exist:
      | fullname | shortname | category |
      | Course 1 | C1        | 0        |
    And the following "course enrolments" exist:
      | user    | course | role           |
      | teacher | C1     | editingteacher |
    And the following "question categories" exist:
      | contextlevel | reference | name           |
      | Course       | C1        | Test questions |
    And the following "questions" exist:
      | questioncategory | qtype     | name          | template |
      | Test questions   | graphplot | graphplot-pts | points   |
      | Test questions   | graphplot | graphplot-bar | bars     |
      | Test questions   | graphplot | graphplot-box | boxplot  |
      | Test questions   | graphplot | graphplot-cur | curve    |

  @javascript
  Scenario: Answer a bars question through the data table
    When I am on the "graphplot-bar" "core_question > preview" page logged in as teacher
    And I should see "Data table"
    And I set the field with xpath "//input[@aria-label='A, Height']" to "1"
    And I set the field with xpath "//input[@aria-label='B, Height']" to "3"
    And I set the field with xpath "//input[@aria-label='C, Height']" to "2"
    And I press "Submit and finish"
    Then the state of "Set A to 1" question is shown as "Correct"
    And I should see "Mark 1.00 out of 1.00"

  @javascript
  Scenario: A wrong bar is marked and explained in the review
    When I am on the "graphplot-bar" "core_question > preview" page logged in as teacher
    And I set the field with xpath "//input[@aria-label='A, Height']" to "1"
    And I set the field with xpath "//input[@aria-label='B, Height']" to "4"
    And I set the field with xpath "//input[@aria-label='C, Height']" to "2"
    And I press "Submit and finish"
    Then the state of "Set A to 1" question is shown as "Partially correct"
    And I should see "Check bar B."
    And I should see "The bars should add up to 6."
    And I should not see "Check bar A."

  @javascript
  Scenario: Place a point and a vector by typing their coordinates
    When I am on the "graphplot-pts" "core_question > preview" page logged in as teacher
    And I press "Preview options"
    And I set the field "Question variant" to "1"
    And I press "Save preview options and start again"
    And I should see "Plot the point (1, 2)"
    And I press "Add a point"
    And I set the field with xpath "//input[@aria-label='Point 1, x']" to "1"
    And I set the field with xpath "//input[@aria-label='Point 1, y']" to "2"
    And I press "Add a vector"
    And I set the field with xpath "//input[@aria-label='Vector 1, Start x']" to "0"
    And I set the field with xpath "//input[@aria-label='Vector 1, Start y']" to "0"
    And I set the field with xpath "//input[@aria-label='Vector 1, End x']" to "2"
    And I set the field with xpath "//input[@aria-label='Vector 1, End y']" to "3"
    And I press "Submit and finish"
    Then the state of "Plot the point" question is shown as "Correct"

  @javascript
  Scenario: The review of a box plot shows the right values beside the answer
    When I am on the "graphplot-box" "core_question > preview" page logged in as teacher
    And I set the field with xpath "//input[@aria-label='Median, Value']" to "6"
    And I press "Submit and finish"
    Then the state of "Draw the box plot" question is shown as "Partially correct"
    And I should not see "is not a function"
    And "//*[name()='svg']//*[contains(@class, 'qtype_graphplot-box-median')]" "xpath_element" should exist
    And "//*[name()='svg']//*[contains(@class, 'qtype_graphplot-target')]" "xpath_element" should exist

  @javascript
  Scenario: A typed number with a decimal comma is kept, and the history names each step
    When I am on the "graphplot-cur" "core_question > preview" page logged in as teacher
    And I expand all fieldsets
    And I set the field "history" to "Shown"
    And I press "Save preview options and start again"
    And I set the field "h =" to "1,5"
    And I press "Save"
    Then the field "h =" matches value "1.5"
    And I press "Reset"
    And I press "Save"
    And the field "h =" matches value "0"
    And I press "Submit and finish"
    And I should see "Saved: Parameters: h = 1.5"
    And I should not see "{$a}"
