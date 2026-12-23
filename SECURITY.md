# Security policy

## Supported versions

Security fixes are made for the latest release. Graph plot supports Moodle 4.5 LTS and later; see the README for the tested
versions.

## Reporting a vulnerability

Do not report security problems in public issues, discussions or pull requests. Use
[private vulnerability reporting](https://github.com/Fliega/moodle-qtype_graphplot/security/advisories/new) instead (**Security** tab, **Report a vulnerability**).

Include the plugin version, the Moodle version, the steps to reproduce the problem and the impact you see. Leave out
personal data, passwords and tokens.

## Scope

Two kinds of problems matter most for this question type: anything that lets a student see the answer key before the
quiz review options allow it, and any response that makes the server grade it differently from what the graph shows
(for example by sending values the interface would not allow).

## Process

1. Reports are acknowledged within 5 working days.
2. The problem is confirmed and fixed, and a new version is released.
3. The advisory is published after the fixed release is available (coordinated disclosure). Reporters are credited unless
   they prefer to stay anonymous.
