@qtype @qtype_graphplot
Feature: Edit a graph plot question
  As a teacher
  In order to be able to update my graph plot questions
  I need to edit them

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
      | Test questions   | graphplot | graphplot-001 | points   |

  Scenario: Edit a graph plot question and keep its answer key
    When I am on the "graphplot-001" "core_question > edit" page logged in as teacher
    Then the following fields match these values:
      | Question name    | graphplot-001      |
      | Interaction mode | Points, vectors and lines |
      | targetdef[0]     | (1, a)             |
      | targetdef[1]     | (0, 0) -> (2, 3)   |
      | targettol[0]     | 0.25               |
      | varname[0]       | a                  |
    And I set the following fields to these values:
      | Question name | |
      | targetdef[0]  | (1, a |
    And I press "id_submitbutton"
    And I should see "You must supply a value here."
    And I should see "The brackets do not match."
    And I set the following fields to these values:
      | Question name | Edited graphplot-001 |
      | targetdef[0]  | (1, a + 1)           |
    And I press "id_submitbutton"
    And I should see "Edited graphplot-001"
