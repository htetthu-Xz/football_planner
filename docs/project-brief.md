# UCSH Football Planner — project brief

## Purpose

Build a working web application that demonstrates how UCSH could organize football competitions, teams, fixtures, results, training, and coach reports in one place. The thesis deliverable is a reliable demonstration with realistic sample data. Deployment for real events is a possible later decision, not an acceptance condition.

## Problem and goal

When schedules, rosters, training plans, and requests are kept separately, organizers and teams can end up working from different information. The application should give each role one relevant view of the same competition and make it easy to trace a match from scheduling through its result.

The central demonstration is: **create competition → add teams and players → preview and save fixtures → record results → show the right updates to admin, coach, and player**.

## Users and responsibilities

| Role | Main responsibilities |
| --- | --- |
| Admin | Manage competitions, teams, accounts, fixtures, results, training plans, and coach reports. |
| Coach | View their team, maintain its squad and training plans, inspect fixtures and results, and send private reports to admin. |
| Player | View their own team, fixtures, assigned training plans, and relevant alerts. |

## Scope for the thesis demonstration

1. Sign in and present role-specific navigation and data.
2. Manage teams, player profiles, coaches, captains, and team profiles.
3. Create a school competition and assign participating teams.
4. Generate a fixture draw, preview it, reshuffle it, and save only the accepted version. The admin overview shows upcoming fixtures but does not trigger a draw.
5. Schedule or change matches, record scores, and show completed results and standings.
6. Create and manage team training sessions; show assigned sessions to players with an unread indicator.
7. Let a coach submit a report visible only to that coach and admin; let admin reply and show the reply to the submitting coach with an unread indicator.
8. Show a participating team's upcoming-match alert to its coach and players. The on-screen alert can be dismissed and hides after one minute. Admin receives no match-start alert. The alert has no “View Match” action.
9. Support Myanmar and English interface text and a persistent light/dark preference.

## Working business rules

- Team and report access must be enforced by role and team membership, including when someone requests data directly rather than using the interface.
- A saved draw must contain valid pairings for the chosen competition. Previewing or reshuffling must not alter saved fixtures.
- A match cannot involve the same team twice, and a team cannot play two matches at the same time.
- Changing or cancelling a fixture must update what affected coaches and players see.
- A result belongs to one match. Standings must reflect saved results and update if a result is corrected.
- Hiding a one-minute banner is a display behavior. It does not by itself decide whether an unread notification badge is cleared; that rule must be specified separately.
- Seeded demo accounts and data must make every role and the full central workflow demonstrable without manual database edits.

## Agreed working rules

The [functional requirements](requirements.md) define the working rules for the demonstration: one single round-robin competition, reusable teams, admin-owned official scores, a multi-message coach–admin report, and role-scoped alerts. They also define how an unscheduled draw becomes scheduled fixtures and how standings are calculated.

## Outside the current demonstration scope

The supplied workbook describes a public fan portal, public player profiles, coach news notices, group-stage competitions, and advanced match statistics. These are **source proposals**, not agreed requirements. They can be considered after the central workflow is complete. Public player information would also need a publication decision, especially if participants are minors.

## Acceptance criteria

- An examiner can complete the central workflow using sample accounts and data.
- Admin, coach, and player each see the correct team-scoped information.
- Draw preview, reshuffle, and save have visibly different outcomes and do not create duplicate matches.
- Saved results produce correct standings; correcting a result updates them.
- Training and report alerts reach only intended recipients.
- The key screens work in both languages and light/dark mode.
- Setup instructions, sample credentials, and the demonstration script are included with the finished application.

## Basis for this brief

The user's workflow diagram is the current direction. The supplied “UCSH Football Planner - Database Design (Data Dictionary).xlsx” provides additional background, but its embedded technology choices and feature requests are not instructions for this project. Existing school competition products demonstrate the relevance of shared fixtures, results, and communication; scheduling research shows that a fair round-robin draw requires explicit constraints.

- [Clipboard Compete — competition management](https://www.clipboard.app/compete)
- [Ribeiro et al., round-robin scheduling review](https://onlinelibrary.wiley.com/doi/10.1111/itor.13290)
- [The FA — running websites and social media platforms](https://www.thefa.com/-/media/thefacom-new/files/rules-and-regulations/safeguarding/21-10-2025/61-running-websites-and-social-media-platforms.ashx#page=3)
