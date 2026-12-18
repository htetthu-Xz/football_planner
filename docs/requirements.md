# UCSH Football Planner — functional requirements

Status: working specification for a thesis demonstration. The user's workflow is the current request; the supplied data dictionary is background material. Decisions in this document are practical defaults for building and demonstrating the application, and can be revised if a supervisor later supplies requirements.

## 1. Outcome and scope

The application demonstrates one school football competition from setup through fixtures and results, with related team management, training, and private coach–admin reports. It uses sample data and three authenticated roles: admin, coach, and player. There is no public fan role in this version.

**Success condition:** an examiner can follow [the demo walkthrough](demo-walkthrough.md) using the running application, see correct results after each action, and verify that private information stays with the intended role and team.

## 2. Domain decisions

| ID | Decision |
| --- | --- |
| D01 | A team is a reusable school football team. A competition registers existing teams. A player belongs to one team in the demonstration; a coach is assigned to one team. This avoids separate, conflicting “club team” and “competition team” identities. |
| D02 | The demonstrated competition format is single round robin: every pair of registered teams plays once. Groups and knockout stages are later extensions. |
| D03 | A draw preview contains rounds and pairings. Saving it creates draft fixtures. Admin supplies kickoff and venue to schedule a draft fixture. Only scheduled fixtures appear as upcoming to coach/player. |
| D04 | Admin owns official scores. A coach may view results but cannot alter the official score. Results may include simple goal-minute and injury-minute details for viewing; standings use the official score. |
| D05 | Standings award 3 points for a win, 1 for a draw, and 0 for a loss. Sort by points, goal difference, goals scored, then team name for a deterministic final tie. Cancelled and draft fixtures do not count. |
| D06 | A report is a private conversation between the submitting coach and admins. It can contain multiple messages. Each recipient's unread state follows new messages, not a single reply field. |
| D07 | A coach/player sees an upcoming-match banner when their team has a scheduled match starting within 24 hours. It auto-hides after 60 seconds or can be dismissed. It does not contain a “View Match” action. The banner is not shown again for that match and kickoff time after dismissal or auto-hide; rescheduling to a new kickoff can show it again. Admin does not receive this banner. |
| D08 | A training badge represents unread training notices. Opening the relevant plan marks that notice read. Training and match alerts are separate from the brief on-screen match banner. |
| D09 | Myanmar and English interface text, a persistent light/dark preference, and a usable responsive layout apply to all three authenticated roles. |

## 3. Roles and permissions

| Action or information | Admin | Coach | Player |
| --- | --- | --- | --- |
| Competition, team, and account setup | Manage | View own team's participation | View own team's participation |
| Draw and fixture scheduling | Manage | View own matches | View own matches |
| Official scores and standings | Record/edit; view all | View relevant results and standings | View relevant results and standings |
| Team profile, roster, and captain | Manage all | Manage assigned team | View assigned team |
| Training plans | Manage all | Manage assigned team | View assigned plans |
| Coach reports | View and reply to all | Create/read only own reports and replies | No access |
| Match-start banner | None | Assigned team only | Assigned team only |

Permissions must apply to direct requests for records as well as navigation. A coach who changes a record ID must not obtain another team's private roster management or another coach's report. Disabled accounts cannot sign in.

## 4. Functional requirements

### Authentication, accounts, and preferences

- **FR-01:** A user can sign in and sign out. Sign-in takes them to their role's dashboard.
- **FR-02:** Admin can create, disable, and edit coach/player accounts. A player account is linked to an existing player selected through one searchable player control. One player cannot be linked to two active accounts.
- **FR-03:** Admin can assign a coach to a team. A coach's team scope takes effect across dashboards, rosters, fixtures, training, and reports.
- **FR-04:** Users can change their language and light/dark mode. Those choices persist after navigation and a new sign-in.

### Teams, squads, and dashboards

- **FR-05:** Admin can create/edit teams and team profiles, add players, set position and shirt number, and designate or change a captain. Team lists have a stable ID-ascending order and an explicit add-team action.
- **FR-06:** Coach can maintain the roster, captain, lineup role, and team profile for the assigned team. A player sees team information but cannot edit the roster.
- **FR-07:** Admin overview shows summary counts, upcoming scheduled matches, and squad status. It contains no random-draw action.
- **FR-08:** Coach/player dashboards show only their team's relevant upcoming fixtures, results, training, and team information.

### Competitions, draw, fixtures, and results

- **FR-09:** Admin can create a competition with name, season, dates, status, and participating teams. Titles and match lists identify the competition being viewed.
- **FR-10:** Admin can generate a draw preview, reshuffle it, inspect the rounds and pairings, and save one accepted draw. Preview and reshuffle never change saved fixtures. Repeated save requests cannot create duplicate fixtures.
- **FR-11:** For `n` teams, a single round robin contains `n(n-1)/2` unique matches. Every team plays each other once, at most once per round. An odd number of teams gives one bye per round, distributed once to each team. The draw randomizes team order without seeding or favoring a named team, then applies the same scheduling rules to every team. Home/away assignment should be as balanced as the format permits.
- **FR-12:** Admin can set or change kickoff and venue for draft/scheduled fixtures, schedule them, or cancel them. A fixture cannot contain the same team twice. A team cannot have overlapping scheduled matches; a venue cannot be double-booked for the same time slot.
- **FR-13:** Scheduling or changing a fixture updates the affected team's views and alerts. Cancelling a fixture removes it from upcoming lists and clears its active alerts.
- **FR-14:** Admin can record or correct the official score of a completed match. The result appears in fixture history and recalculates standings. A match result may show goal-minute and injury-minute details; injury notes are visible only to authorized team staff and admin.
- **FR-15:** Standings show matches played, wins, draws, losses, goals for, goals against, goal difference, and points using D05. Correcting a score recalculates these values from current completed matches.

### Training and reports

- **FR-16:** Admin can create/edit/delete a training plan for a team. Coach can do the same only for the assigned team. A plan includes title, start time, location, and notes. Scheduled plans appear as compact cards.
- **FR-17:** Assigned players see upcoming training plans and an unread badge for new or updated plans. Reading a plan clears that player's unread state without affecting other players.
- **FR-18:** Coach can create a private report with title, category, priority, description, and optional quantity. Admin sees new coach messages as unread and can reply or change report status. The submitting coach sees admin replies as unread. Each side can continue the thread; player has no access.

### Match banner

- **FR-19:** Coach/player can receive the D07 banner only for their team's scheduled match. It disappears after 60 seconds or dismissal, and the dismissal is remembered for that match and kickoff time. It has no “View Match” action. Admin never receives it.

## 5. Data and state rules

- Team names are unique within a competition; shirt numbers are unique within a team when provided.
- A team may have zero or one captain, and that captain must be on its roster.
- A competition cannot save a draw with fewer than two participating teams.
- Saved fixtures remain linked to their competition and teams even if display names change.
- A scheduled fixture has a kickoff and venue. A completed fixture has two nonnegative scores. Cancelled fixtures have no standings effect.
- Dates and times use one declared local timezone in the interface and sample data; the selected timezone must be documented in setup instructions.
- A training plan deleted or cancelled by staff disappears from upcoming player plans and its unread notice is cleared.
- Report messages retain author and time. Opening a thread clears only the current viewer's unread messages.
- Sample names and profiles are fictional. No real student personal or health data is required for the thesis demonstration.

## 6. Demonstration acceptance scenarios

1. **Four-team draw:** with four registered teams, preview shows three rounds and six unique matches. Reshuffle changes the preview while saved fixtures remain unchanged. Saving once creates six draft fixtures; saving again does not duplicate them.
2. **Result and correction:** schedule a match, record 2–1, and show the winner with 3 points, goals for 2, goals against 1. Change it to 1–1 and show both teams with 1 point and updated goal totals.
3. **Team isolation:** sign in as Team A coach and player. They can see Team A's fixtures and training; neither can manage Team B's roster. Coach cannot open Team B's private report, even by direct request.
4. **Training notice:** create a Team A session. Team A player gets an unread badge; Team B player does not. Reading the plan clears only the Team A player's badge.
5. **Report thread:** Team A coach sends a report; admin sees it as unread and replies; only the submitting coach sees the reply as unread. A second reply remains in the same thread.
6. **Match banner:** a Team A match within 24 hours produces a coach/player banner, not an admin banner. It hides after one minute or dismissal and does not reappear for the same kickoff. A changed kickoff can produce a new banner.
7. **Preferences:** switch language and theme, navigate, and sign in again; the choices remain in effect.

## 7. Delivery order

1. Prepare the application folder, source control, setup instructions, and sample accounts.
2. Build sign-in, roles, teams, players, and account linking.
3. Build competition setup, draw preview/save, fixture scheduling, results, and standings.
4. Build training, reports, and role-scoped alerts.
5. Complete Myanmar/English coverage, theme persistence, responsive screens, sample-data reset, and the full demo rehearsal.

The public fan portal, group/knockout formats, advanced match statistics, messaging beyond the coach–admin report, and real deployment operations are outside this version's acceptance criteria.
