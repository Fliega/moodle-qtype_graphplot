# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 4.5 to 5.3, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `question/type/graphplot` (from Moodle 5.1 on `public/question/type/graphplot`) and installed under
  *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.
- Chrome or Firefox with a mouse, and a phone or tablet for drawing with a finger

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php question/type/graphplot/tests/real/seed.php --students=300 --password=choose-one
```

The script takes about half a minute. It prints the addresses of the quizzes and the names of the people. Delete the
course afterwards to remove everything except the people.

## Test data

| Data | Content |
|---|---|
| Students | 300 with names such as `<b>Ann</b>`, D'Arcy, 李 and Мария in six separate groups; every fiftieth is in no group |
| `...teacher`, `...tutor`, `...nogroup` | teacher; non-editing teacher in one group; non-editing teacher without a group |
| Quiz "Graph plot: all kinds" | 16 questions, deferred feedback, one finished attempt per student |
| Quiz "Graph plot: several tries" | the same questions, "Interactive with multiple tries" |
| Answers | for each question about 40 % right, 30 % partly right, 20 % wrong, 10 % empty |

| Question | Content |
|---|---|
| 1 to 3 | point and vector with a random value, parabola with sliders for h and k, sketch of a derivative |
| 4 to 6 | bars, shaded region, parabola marked by rules |
| 7 to 9 | segment and ray, box plot, pie chart |
| 10 | "Dose and response": sketch of 1000/x, both axes logarithmic |
| 11 | "Parabola that leaves the graph": sketch of x² - 4, y from -10 to 10 |
| 12 | "Falling line": sketch marked by rules, start at 3, zero at 6 |
| 13 | "Ages A & B: p<0.05": bars with the labels `<18`, `18-30`, `>30` |
| 14 | "Strip between two lines": x <= y <= x + 1 |
| 15 | "Two quarters": x > 0 and y > 0, or x < 0 and y < 0 |
| 16 | "Exact place": the point (pi/3, sqrt(2)) without snapping |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qtype_graphplot_testsuite` | no failures, no deprecations |
| One test | `vendor/bin/phpunit --filter test_edges_of_tolerances` | no failures |
| JavaScript tests, in the folder of the plugin, Node.js 22.15 or later | `node --test 'tests/js/*.test.mjs'` | `fail 0` |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qtype_graphplot` | all scenarios pass |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 question/type/graphplot` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit or browser test.

## Short round

- [ ] TP-01 Preview question 1. Add the point (1, a) with the value from the text and the vector to (2, 3) with the mouse.
  100 %. (automatic)
- [ ] TP-02 Press *Undo* and *Redo*. The vector goes and comes back.
- [ ] TP-03 Question 2: drag the vertex to (2, -1). The sliders and the text fields follow.
- [ ] TP-04 Question 3: draw 2x + 1 freehand. A slightly shaky line is accepted.
- [ ] TP-05 Question 4: type the three heights into the data table. The bars follow. (automatic)
- [ ] TP-06 Question 8: submit a wrong median. The review shows the answer and the right box plot. (automatic)
- [ ] TP-07 Question 9: drag a boundary of the pie. Only the two slices beside it change.
- [ ] TP-08 Question 5: draw the boundary and shade. The boundary can be made dashed with the space key.
- [ ] TP-09 Edit questions 4, 8 and 9. The preview in the form draws bars, box plot and pie. (automatic)
- [ ] TP-10 Open the review of one attempt as the student. The numbers on the graph are the numbers of the feedback.
- [ ] TP-11 The same review with 390 pixels width and in dark mode. Numbers in the markers can be read, nothing is cut off.
- [ ] TP-12 Look at the browser console on the attempt, the review and the form. No errors of the plugin.
- [ ] TP-13 Box plot with all five values at 1: drag upwards from there, then again, then downwards. Max, then Q3, then Min
      follows. (automatic)
- [ ] TP-14 Pie: drag a boundary clockwise past 12 o'clock. It stops at the top, the last slice is empty. Drag it back.
      (automatic)
- [ ] TP-15 Curve: type `2` into a parameter and drag the curve without leaving the field first. The drag starts at 2. Turn a
      phone while typing: the text stays. (automatic)
- [ ] TP-16 Curve on a grid: drag by whole squares. The fields show whole numbers, never 1.99998. (automatic)
- [ ] TP-17 Draw, go to the next page, then use the back button of the browser. What is handed in is what the graph shows.
- [ ] TP-70 On Moodle 4.5, open an attempt and a review with 390 and with 1366 pixels width. The numbers next to the
  feedback are white on red, and tools and sliders do not touch.

## Drawing, as a student

- [ ] TP-20 Points, vectors, segments and rays with a finger on a phone. Putting down a second finger draws nothing.
- [ ] TP-21 Keyboard only: focus the graph in question 1, move with the arrow keys, place with Enter, select the point, move
  it, remove it with Delete.
- [ ] TP-22 Question 3: scribble for a minute with one long stroke, then draw more than 20 short ones. The page stays quick, a
  message tells the limit, *Undo* goes back to the empty graph.
- [ ] TP-23 Data table in question 4: `3,5` becomes 3.5, `1/3` becomes 0.333333, `-7` and `99999999999` stop at the edge of
  the graph, `abc` and `1e999` are ignored.
- [ ] TP-24 Question 10: draw the straight line from the top left to the bottom right corner. 100 %. (automatic)
- [ ] TP-25 Go to the next page and back, then reload. All drawings are as they were.
- [ ] TP-28 Question 5: draw one boundary and shade nothing. Go to the next page and back. The line is still there, and the
  quiz navigation shows the question as not yet answered. Hand in without shading: no marks, the line is in the review.
  (automatic)
- [ ] TP-29 Question 5 again: remove the line, go to the next page and back. The graph is empty. Do the same with a point in
  question 1, a stroke in question 3 and *Reset* in question 4. Nothing that was removed comes back. (automatic)
- [ ] TP-19 Open every page of the quiz and leave it without drawing. The summary lists all questions as not yet
  answered. (automatic)
- [ ] TP-18 A points question with the starting point (1, 1): remove the point, go to the next page and back. The point stays
  away. *Reset* brings it back. (automatic)
- [ ] TP-26 End the session in a second tab, change a bar and press *Next page*. After the login the last saved answer is
  there.
- [ ] TP-27 Quiz "several tries", question 1: *Check*, *Try again*. The drawing stays and can be corrected.

## Marking

Expected marks in the preview of the question named.

- [ ] TP-30 Question 16: type `1.05` and `1.41`. 100 %. With `1.2` and `1.41` less than 100 %, with `2` and `1.41` 0 %.
- [ ] TP-31 A point exactly as far away as the tolerance allows has full marks, also when the place is a fraction such as
  1/3. (automatic)
- [ ] TP-32 Question 11: draw only what fits on the graph, from about x = -3.7 to 3.7. 100 %. Only the right half gives about
  half of the marks. (automatic)
- [ ] TP-33 Question 12: start a few pixels right of the y axis at 3 and fall through 6. 100 %. (automatic)
- [ ] TP-34 Question 14: the lines y = x and y = x + 1, shaded between them. 100 %. Shaded above the upper line: only the
  30 % for the lines. (automatic)
- [ ] TP-35 Question 15: both axes as dashed lines and both quarters shaded. 100 %; with one quarter only the 30 %
  for the lines, because less than the required part of the area is covered. (automatic)
- [ ] TP-36 Question 5 with a solid line in place of a dashed one. About 7 % are lost, the feedback names
  the line.
- [ ] TP-37 Question 6: move the parabola by 1 and by 2 to the right. Only the asked distance has full marks. (automatic)
- [ ] TP-38 Question 1 with an additional point. The penalty for extra elements is taken off and explained. (automatic)
- [ ] TP-39 Fill in the model answer in the preview, for each question except 12, which has only rules. 100 % each. For
  regions with a curved boundary the text of the answer key is shown and nothing is filled in.
- [ ] TP-71 Sketch, *x* from -3 to 3, *y* from -3 to 5, rule `minimum at 0` with automatic limits: x² - 1 gets full marks, also drawn with a shaky hand. The same curve moved
  to 1.5, a rising line and a nearly flat line get none. *Automatic: test_wide_extremum*
- [ ] TP-72 Edit an exported XML file: tolerance `1e999`, weight `1e30`, unknown kind of graph. The import gives a question
      and no database error. (automatic)

## Review options

- [ ] TP-40 Switch off "Right answer". No dashed target on the graph, and neither the answer key nor the random values are in
  the source of the page. (automatic)
- [ ] TP-41 Switch off "Whether correct" and "Specific feedback". No colours, markers or messages. (automatic)
- [ ] TP-42 Draw a point, go on, come back, reset, go on, hand in. The history lists each step without a placeholder.
      (automatic)

## Authoring, as a teacher

- [ ] TP-50 Edit and save each of the 16 questions without a change. The XML export is the same as before. Moodle itself cuts
  the name of question 13 at the `<`.
- [ ] TP-51 Bar labels `<18, 18-30, >30`, axis label `Age (n<30, p<0.05)`, feedback `Too many if n<3.`, answer key `<18 = 2`.
  All texts are kept and shown as typed. (automatic)
- [ ] TP-52 Type `<b>Age</b>` as an axis label. The graph shows "Age" and no markup. (automatic)
- [ ] TP-53 Answer key `(1, 2` and a tolerance of `100000`. Both are refused beside the field. (automatic)
- [ ] TP-54 Logarithmic axis from 0. The form asks for a positive minimum. (automatic)
- [ ] TP-55 Click and drag on the preview in the form. Points, vectors and bar heights are added to the answer key.
- [ ] TP-56 Open the editing form as `...tutor` and as a student. It is refused.
- [ ] TP-57 Form, curve question: correct value `1,5`, step `0,5`. Saved as 1.5 and 0.5; `about one` and `1,000` are refused.
      (automatic)
- [ ] TP-58 Form, bars with the y-axis from 0 to 5,000,000 in steps of 1,000,000 and empty tolerances: save, open again, save
      again. (automatic)
- [ ] TP-59 Form, preview: drag the head of an existing vector. It follows the mouse, and the answer key gets the new
      numbers; the word "free" stays. (automatic)

## Reports, regrading and copies, as a teacher

- [ ] TP-60 Reports Grades, Responses and Statistics. 300 attempts, `<b>Ann</b>` appears as text.
- [ ] TP-61 As `...tutor` the reports list only the own group. As `...nogroup` they show no students.
- [ ] TP-62 Regrade all attempts without a change. No mark changes.
- [ ] TP-63 Question 13: correct the label `18-30` to `18 to 30` and add a fourth bar at the end, then regrade. The heights
  stay with their bars. (automatic)
- [ ] TP-64 Insert a bar at the front, or change the interaction mode, and regrade. It is refused with an explanation.
  (automatic)
- [ ] TP-69 Allow one more tool in question 1 and remove a tool from another points question, then regrade the whole quiz. The first
  is regraded, the second keeps its marks and is named with the reason, all other questions are regraded. No error page.
- [ ] TP-65 Duplicate the quiz. The copy has 16 questions and no attempts.
- [ ] TP-66 Back up the course with users and restore it twice as a new course. Attempts, marks and drawings are the same.
  (automatic)
- [ ] TP-67 Reset the course with "Remove all quiz attempts". No attempts are left, the questions work.
- [ ] TP-68 Export and delete the data of one student under *Data requests*. The attempts of this student are gone, all others
  remain.

## Real test

300 students, 16 questions, 300 attempts per quiz.

1. Run the script. Open every report of both quizzes as teacher, tutor and the teacher without a group.
2. Answer both quizzes yourself, once with a mouse and once with a finger.
3. For each marking method place answers just inside, exactly on and just outside of the tolerance and compare the marks
   with your own calculation. Do the same on logarithmic axes.
4. Install the previous release, make attempts, then update. Marks of finished attempts stay as they are. Regrade: only
   the kinds of answers named in the change log differ.
5. Back up the course, restore it twice and compare attempts, marks and answers.

| Measured with version 0.5.4-beta on 26 December 2026 | Result | Limit for a pass |
|---|---|---|
| Marks compared with an own calculation | 1,275, of these 14 differ, see known limits | no other difference |
| Expressions read by browser and server | 4,093, of these 2 kinds differ, see known limits | no other difference |
| Update from 0.5.3-beta with 600 attempts | all marks and stored answers the same | no change without a regrade |
| Regrade of 9,600 answers after the update | marks rise in questions 11, 12, 14 and 15, none falls | no other change |
| One stroke with 5,000 movements | stored as 8 points | page stays usable |
| Review with 16 questions | 0.5 s, 81 database reads | 2 s |
| Editing form | 0.6 s, 227 database reads | 2 s |
| Reports Grades and Responses with 300 attempts | 0.8 s | 3 s |
| Backup with users, 32 questions and 600 attempts | 37 s, 2.6 MB | 2 min |
| Restore | 61 s, 42,100 stored values the same | 5 min |

Moodle 5.3, PHP 8.3, PostgreSQL 18 in a container on a laptop that was busy with other work.

Known limits: values are stored with six decimals, so an axis narrower than about 0.001 cannot be marked. Regions with a
curved boundary and regions without an area have no model answer to fill in. An empty expression and the sign of an undefined
value are read differently by the preview in the form; the marks come from the server.

## Tracing a bug

- An answer gets the wrong mark: preview the question, submit the answer and look at the response history. The stored answer
  is the JSON text in the field `answer` of the table `question_attempt_step_data`.
- Marks differ between two students: the random values are those of the variant, see *Technical information* in the preview.
- The definition of a question: tables `qtype_graphplot_options` and `qtype_graphplot_targets`. Coordinates of the answer key
  are expressions and are calculated for each variant.
- Where things are marked: `classes/grading`, one class per method. The shape a student drew is read in
  `classes/local/graph.php`.
- The graph stays empty: look at the console first, then purge all caches. The drawing code is in `amd/src/graph_engine.js`
  and `amd/src/local`.
- "Failed to execute 'querySelector'" in `theme_boost/aria` while drawing comes from the theme of Moodle 5.3 and has no effect
  on the answer.
- Error in the statistics of one question after it was edited: a fault of the report for every question type; regrade the
  attempts.
- A report needs: version of the plugin and of Moodle, the XML export of the question, the variant, the stored answer, what
  was expected and what appeared.
