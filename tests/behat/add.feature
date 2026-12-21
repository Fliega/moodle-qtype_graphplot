@qtype @qtype_graphplot
Feature: Create a graph plot question
  As a teacher
  In order to test my students
  I need to be able to create graph plot questions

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

  Scenario: Create a points question with one point in the answer key
    When I am on the "Course 1" "core_question > course question bank" page logged in as teacher
    And I add a "Graph plot" question filling the form with:
      | Question name    | graphplot-001                   |
      | Question text    | Plot the point (1, 2).          |
      | Interaction mode | Points and vectors              |
      | Grading method   | Coordinate and vector tolerance |
      | targetdef[0]     | (1, 2)                          |
    Then I should see "graphplot-001"

  Scenario: The answer key is checked before the question is saved
    When I am on the "Course 1" "core_question > course question bank" page logged in as teacher
    And I add a "Graph plot" question filling the form with:
      | Question name    | graphplot-002              |
      | Question text    | Shape the bars.            |
      | Interaction mode | Bars and distributions     |
      | Grading method   | Bar heights and statistics |
      | targettype[0]    | Bar                        |
      | targetdef[0]     | A = 2                      |
    Then I should see "Enter at least one bar label."
    And I set the following fields to these values:
      | Bar labels | A, B |
    And I press "id_submitbutton"
    And I should see "graphplot-002"
