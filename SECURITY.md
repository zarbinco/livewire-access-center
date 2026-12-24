# Security policy

## Supported versions

Until 1.0, security fixes go into the latest 0.x release only.

| Version | Supported |
| --- | --- |
| 0.2.x | Yes |
| 0.1.x | No |

## Reporting a vulnerability

Please do not open a public issue. Report it privately through GitHub:
open the repository's **Security** tab, choose **Report a vulnerability**, and describe the problem,
the versions you use, and how to reproduce it.

You will get an answer within a week. Once a fix is released, the advisory is published with credit
to you, unless you prefer otherwise.

## What the package does to keep access safe

- Every change is checked on the server: the feature must be on, and the action's gate must pass for the
  person who makes it, with the role, permission or person it is about. The page hides what a viewer may not
  do, but never relies on that.
- Changes are applied in one database transaction with the affected rows locked. A change set based on an
  older state is refused, and nothing is saved when any part fails.
- Guardrails always apply: someone keeps a super role, super roles keep every permission, only super role
  holders give or take a super role, and protected roles keep their names.
- Contact details are masked by default, a masked contact is found only by the whole of it, and person search
  is limited per viewer and minute.
- Text from the database reaches the page as JSON and is shown as text, never as HTML. Role icons are limited
  to the names the app offers.
