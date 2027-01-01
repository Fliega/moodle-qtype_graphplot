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
      | Test questions   | graphplot | graphplot-box | boxplot  |
      | Test questions   | graphplot | graphplot-pie | pie      |
      | Test questions   | graphplot | graphplot-bar | bars     |
      | Test questions   | graphplot | graphplot-cur | curve    |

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

  @javascript
  Scenario Outline: The preview in the form draws every kind of chart
    When I am on the "<question>" "core_question > edit" page logged in as teacher
    Then "//*[name()='svg']//*[contains(@class, '<shape>')]" "xpath_element" should exist
    And I should not see "is not a function"

    Examples:
      | question      | shape                         |
      | graphplot-box | qtype_graphplot-box-median    |
      | graphplot-pie | qtype_graphplot-slice         |
      | graphplot-bar | qtype_graphplot-bar           |

  @javascript
  Scenario: Labels and feedback keep their comparison signs
    When I am on the "graphplot-bar" "core_question > edit" page logged in as teacher
    And I set the following fields to these values:
      | Question name     | Ages               |
      | x-axis label      | Age (n<30, p<0.05) |
      | Bar labels        | <18, B, C          |
      | targetdef[0]      | <18 = 1            |
      | targetfeedback[0] | Too high if n<30.  |
    And I press "id_submitbutton"
    And I am on the "Ages" "core_question > edit" page
    Then the following fields match these values:
      | x-axis label      | Age (n<30, p<0.05) |
      | Bar labels        | <18, B, C          |
      | targetdef[0]      | <18 = 1            |
      | targetfeedback[0] | Too high if n<30.  |

  @javascript
  Scenario: Numbers with a decimal comma are kept, and a text is refused
    When I am on the "graphplot-cur" "core_question > edit" page logged in as teacher
    And I set the following fields to these values:
      | Question name  | Moved parabola |
      | paramstep[0]   | 0,5            |
      | paramanswer[0] | about one      |
      | targettol[0]   | 0,25           |
    And I press "id_submitbutton"
    Then I should see "Correct: enter a number such as 0.5"
    And I set the field "paramanswer[0]" to "1,5"
    And I press "id_submitbutton"
    And I am on the "Moved parabola" "core_question > edit" page
    And the following fields match these values:
      | paramstep[0]   | 0.5  |
      | paramanswer[0] | 1.5  |
      | targettol[0]   | 0.25 |
