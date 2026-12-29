# DILG Bohol Daily Time Record

**Project handoff and remaining phases · 30 December 2026 · Asia/Manila**

| Checkpoint | Status |
| --- | --- |
| Repository | `C:\Users\User\Internship\dtr-system` on local `main` |
| Application baseline | `f905d6b5a02a2410eeded82d3ade759a81131355` through Phase 9.2 |
| Next decision | Review and approve Phase 9.3. Implementation has not started. |
| Open acceptance work | Phase 8.3C has 48 outstanding physical-phone cases. Live Google sign-in and recovery email delivery are unverified. |
| Release state | Local commits only. No push or deployment was requested for this checkpoint. |

## Start the next conversation

Open the repository in Codex and paste the block below. If switching computers, make the local commits available there first. A report alone does not include the application source.

> Continue the DILG Bohol DTR project. Read DTR-HANDOFF.md, AGENTS.md, the latest entries in UPDATES.MD and the approval rules in UI-UX-BLUEPRINT.md. Check the branch, working tree and recent commits against the baseline in this report. Phase 9.2 is complete. Summarize Phase 9.3 only, including existing safeguards, proposed checks, affected workflows, exclusions, tests and what I can verify manually. Wait for my approval before editing. Execute one approved phase or subphase at a time. After each, update UPDATES.MD, report exactly what changed, give role-specific verification steps and test results, disclose limitations and stop. Do not push, deploy, remove legacy roles or change approval policies without my direction.

## How to use this plan

The remaining sequence is a recommendation. Phase 11 comes before Phase 10 so the team can establish correct DTR totals before optimizing queries. The numbers preserve the previous discussion. Each numbered part below can be reviewed separately. Physical-phone testing can run alongside these phases and must be reconciled before release.

| Order | Work | Completion evidence |
| --- | --- | --- |
| Open | 8.3C · Physical devices | Android and iPhone results, failures and retests |
| 1 | 9.3 · Attendance and access codes | Repeated submissions and interrupted requests produce consistent records |
| 2 | 9.4 · Photos and attachments | Authorized access, recoverable transfers and approved retention rules |
| 3 | 9.5 · Audit history | Sample actions can be traced without revealing secrets |
| 4 | 11 · DTR accuracy | Independently checked daily and monthly results across formats |
| 5 | 10 · Performance | Comparable before-and-after measurements with unchanged results |
| 6 | 12 · Cleanup | Verified dependencies, preserved history and reversible changes |
| 7 | 13 · Railway readiness and deployment | Staging evidence, recovery rehearsal and explicit release approval |
| 8 | 14 · Turnover | Role-based acceptance, operating instructions and named owners |

## Decisions the next conversation must preserve

| Account | Normal responsibility | Review and privacy boundary |
| --- | --- | --- |
| Field Officer (FO) | Record attendance, view own history and DTR, submit requests | Assigned Cluster Head decides corrections and code requests. Official Business requires HR final approval after acceptance. |
| Program Coordinator (PC, formerly OPD) | Employee workflows | HR directly reviews corrections, Official Business and access codes, even when the PC shares an office with a Cluster Head. |
| Cluster Head (CH) | Search assigned FOs, view their details, manage assigned requests and use the active workplace QR | Users is view-only. No direct code grant. CH may reject FO Official Business or accept and send it to HR. |
| HR | Manage accounts, workplaces, Drive, monitoring and authorized reviews | Can approve, reject or return accepted FO Official Business with a reason. Only final approval earns credit. No second approval for FO corrections. |
| Provincial Director (PD) | Read authorized attendance, geofence, audit and office records | No review decisions, account changes or Drive administration. The separate Employee Monitoring page is HR-only. Preserve existing export limits. |

- Official Business displays **Awaiting**, **Approved** and **Rejected**. Show who acts next separately. A return routes back to the assigned CH. Keep internal workflow states and correction meanings distinct.
- Legacy **Administrator** and **Employee** remain supported. General Employee requests retain office Administrator endorsement and HR decision paths. Preserve legacy code-review exceptions until a migration is approved. Never infer live account counts from seed data.
- FO and PC screens and responses must exclude staff-only geofence results, radius, distance and internal review notes. Preserve permission prompts, location disclosures and employee-facing reasons. Access-code replies are intentionally visible to the requester.
- Keep mobile-first layouts usable on desktop. Use the charcoal and warm light theme, red for critical actions, no yellow navigation accent, clear active navigation and readable History. Keep normal page scrolling on Home and leave visible margins around mobile detail dialogs. Preserve stable table columns, filters, pagination and return position. Unread counts and outstanding work have different meanings.
- Google sign-in is for existing verified accounts. Passkey UI was removed. Keep password login, two-factor challenges and one current session per account. Local demo aliases are not production credentials.

## What has already been completed

- The repository contains the redesigned login, employee and reviewer screens, request filtering and paging, notification changes, PC rename, approval routing and responsive UI work. See the dated changelog for individual changes.
- **8.2** added camera recovery, scan expiration and stale attendance checks, transaction safeguards and employee-only receipt lookup after uncertain submissions. Review these before adding any new retry or duplicate-prevention logic.
- **8.3A–B** covered responsive layout and keyboard checks in Chromium. **8.3C** prepared a tracker only. Browser emulation does not establish phone acceptance.
- **9.1** restricted CH directory punches and photos, suppressed archived-office QR actions and code-ready alerts, and tested changes to review access after transfers and role changes.
- **9.2** invalidated old sessions after HR credential edits, renewed the current session after self-service password changes, retired outstanding recovery links on account changes and required an unambiguous Google account match. Existing timeout settings were retained.
- **Recorded baseline** — 288 PHP tests passed, 2 registration tests skipped, 4,408 assertions. Google responses and mail were simulated. Vue type checking and production build passed in 9.1. No live deployment or physical-device pass is claimed.

## Open work · Phase 8.3C — Physical phone acceptance

1. Use the existing `DEVICE-ACCEPTANCE.html` with the demo application on an HTTPS test environment. Use Android Chrome and iPhone Safari. Record model, OS, browser and build for each run.
2. Complete all 24 cases on each platform. Include camera and location permission changes, resume after backgrounding, weak connectivity, keyboard and dialog behavior, navigation, request review and recovery after a lost response.
3. Export results from each browser before clearing local storage. Record expected and actual results, severity, reproduction steps, fix reference and retest. Use synthetic data and redact evidence.

**Exit** — Account for all 48 results. Unrun cases stay open. Resolve release-blocking failures and record any explicitly accepted limitations.

## Phase 9.3 — Attendance and access-code integrity

**Goal** — One intended action produces one correct attendance outcome, including when the response is delayed or lost. Inspect before changing behavior.

| Check | Practical test | Expected result |
| --- | --- | --- |
| Sequence | Exercise FO and PC start, finish, missing prior time-out, duplicate tap and reversed times | Only allowed transitions succeed. Preserve role-specific rules and the correction path. |
| Concurrency | Submit the same eligible action from two tabs against isolated test data | At most one accepted punch and associated capture. The other response gives a useful recovery path. |
| Access codes | Compare valid, expired, revoked, previously used, transferred and inactive assignments | Only the intended employee and eligible workplace can use a personal code. A permanent workplace QR remains reusable while active. |
| Timing | Check the exact expiration instant, Manila midnight, browser clock differences and a changed last punch | Server time and current attendance state govern eligibility. |
| Interruption | Check failure before upload, after save and before receiving confirmation | Recover an existing receipt when available. Never show a false success or require a duplicate punch. |
| Privacy | Compare employee responses, receipts and history with authorized monitoring | FO and PC receive their own outcome without internal location findings or another employee’s data. |

**Starting points** — `app/Actions/Attendance/RecordAttendance.php`, `app/Services/Attendance/AttendanceTicket.php`, `AccessCodeService.php`, `AccessCodeRedemption.php`, `app/Http/Controllers/Employee/AttendanceController.php`, `resources/js/pages/employee/Dashboard.vue` and `config/dtr.php`. Configuration defaults are 12 hours for temporary codes and 5 minutes for scan tickets. Verify the actual test configuration and distinguish redemption from saving a punch.

**Verification** — Start with AttendanceTest, AttendanceHierarchyTest, AccessCodeTest, AccessCodeRequestTest and AttendancePhotoTest. Use FODemo and PCDemo for employee checks, CHDemo and HRDemo for review and monitoring. Compare saved counts, timestamps, receipt ownership and error messages. Repeat concurrency checks against an isolated database matching the intended deployment engine. Record any untested differences from SQLite.

**Exit** — Report each confirmed failure, fix and regression result. Leave schedule redesign, retention policy, live deployment and the later phases out of scope.

## Phase 9.4 — Photos, attachments and retention

1. **Access.** Trace attendance captures, profile images and Official Business attachments separately. Verify ownership, reviewer assignment, staff permissions, private downloads, cache behavior, replacement while pending and access after transfer. Include denied access and missing-file behavior.
2. **Drive.** Preserve automatic coverage of all workplaces and employees. HR needs **Failed transfer**, **Not transferred** and **Transferred**. Verify retry after failure, duplicate jobs, disconnection, reconnection and accurate totals. Keep local files recoverable until a transfer is confirmed.
3. **Retention.** Inventory storage locations, temporary files, archive references, backup coverage and existing cleanup schedules. Present any proposed retention duration, deletion conditions and recovery procedure for explicit approval. Use disposable files for tests.

**Exit** — Reconcile a synthetic batch against the three HR totals, demonstrate recovery after failure and document unresolved retention decisions. Start with AttendancePhotoStorage, OutsideWorkAttachments, GoogleDriveArchiveTest, OfficialBusinessAttachmentsTest and `routes/console.php`.

## Phase 9.5 — Audit history

1. Map existing events for sign-in, account and workplace edits, attendance, codes, correction decisions, Official Business returns and final decisions, attachment access and Drive operations. Identify gaps before adding events.
2. Check actor, role at the time, subject, office, timestamp, outcome and relevant before/after values. Preserve historical context when people move offices. Exclude passwords, tokens, raw codes, private file contents and unnecessary location data.
3. Follow one FO request through acceptance, return, renewed acceptance and HR decision. Verify filters, pagination, viewer permissions and readable labels. Confirm retries and rolled-back transactions do not create misleading successful actions.

**Exit** — HR and PD can reconstruct authorized sample histories. Provide an event coverage table and clear exceptions. Start with AuditLog, AuditMessage and the admin Audit Logs screen.

## Phase 11 — DTR accuracy and business rules

1. **11.1 · Confirm rules.** Obtain HR-approved examples for FO and PC schedules, incomplete pairs, rest days, holidays, late arrivals, undertime, overnight work and exceptions. List unresolved rules instead of inventing formulas. Use Asia/Manila work dates.
2. **11.2 · Reconcile daily records.** Build a small synthetic month with normal shifts, missing punches, duplicate corrections, voids, partial-day and multi-day Official Business, overlaps and month boundaries. Calculate expected outcomes independently. Count days with recorded punches separately from credited days where applicable.
3. **11.3 · Reconcile reports.** Compare employee DTR, HR DTR, printable output, CSV and Form 48 workbook where permitted. Check totals, dates, names, signatories, labels, blank days and export restrictions. Confirm corrections apply once and pending, returned or rejected Official Business adds no credit.

**Exit** — Attach expected and actual results for each case. Resolve unexplained differences before optimization. Start with DailyTimeRecord, CorrectionSchedule, Form48Sheet, Form48Workbook, DailyTimeRecordTest and RequestHierarchyTest.

## Phase 10 — Performance and scalability

1. **10.1 · Baseline.** Use a repeatable synthetic dataset and record its size, environment and role. Measure response time, query count, payload size and memory for Home, history, review queues, notifications, monitoring, map, DTR and exports. Measure queue delays separately.
2. **10.2 · Focused changes.** Prioritize measured bottlenecks. Evaluate repeated queries, eager loading, indexes, pagination, filter requests, image loading and export batching. Preserve workplace isolation and avoid stale approval counts.
3. **10.3 · Repeat measurements.** Reuse the same dataset, filters and device conditions. Compare typical and slow responses. Confirm identical row counts, totals, order, visibility and report contents. Agree on targets using baseline evidence.

**Exit** — Provide a before-and-after table, regression results and remaining bottlenecks. Avoid speculative caching and dependency changes.

## Phase 12 — Cleanup and maintainability

1. **12.1 · Inventory.** Classify legacy roles, old OPD strings, passkey remnants, design previews, unused dependencies, duplicate components, obsolete configuration and demo-only paths. Check runtime references, migrations, scheduled tasks, tests and saved data before labeling anything unused.
2. **12.2 · Legacy decision.** Report account counts only from authorized data. Identify outstanding reviews, historical role references, permissions and audit implications. Propose mappings, a dry run, reconciliation and rollback. Obtain approval before changing any roles, data or dependencies.
3. **12.3 · Cleanup.** Remove only approved items in small commits. Preserve applied migrations, tests, audit history and demo fixtures needed for acceptance. Run affected tests, full regression, type checks and production build.

**Exit** — Provide an itemized kept/removed list, rationale, rollback instructions and confirmation that historical requests and reports still render.

## Phase 13 — Railway readiness and deployment

1. **13.1 · Access and architecture.** Confirm the repository owner’s GitHub and Railway permissions, deployment branch and approval process. The project owner and current contributor may differ. Plan the Laravel web process with built Vue assets, database, durable private storage, queue worker and scheduler. Check current Railway documentation when executing this phase.
2. **13.2 · Staging.** Use separate test credentials. Verify HTTPS, canonical URL, app key management, disabled debug mode, database, sessions, queue, mail, Google login and Drive callbacks. Check native PHP extensions and build requirements. Never commit real environment values. Review the three migrations for PC rename, employee rejection reasons and notification reads.
3. **13.3 · Rehearsal.** Back up and restore a disposable database and private files. Test migrations, persistent storage after restart, real test-account OAuth, reset email delivery, Drive transfer, queue retries and scheduled tasks. Check the Sunday 01:00 transfer and daily 02:00 maintenance schedules in Manila time. Complete phone acceptance and verify rollback.
4. **13.4 · Release.** Present the exact commit, outstanding risks, maintenance window, backup reference and rollback owner for explicit approval. After authorization, deploy, smoke-test each role, verify logs and queues, and monitor errors. Stop and follow the agreed rollback plan if critical workflows fail.

**Exit** — Record staging and release results separately. A successful build does not establish production readiness. Never use demo seeders against production.

## Phase 14 — Turnover and acceptance

1. **14.1 · Role walkthroughs.** Have FO, PC, CH, HR and PD representatives complete their normal tasks. Include lost connectivity, missing punches, returned requests and transfer failures. Capture unresolved issues with owners and dates.
2. **14.2 · Operations.** Prepare short role guides, a troubleshooting guide, deployment and rollback procedure, backups and restore checks, integration renewal steps, worker and scheduler checks and escalation contacts. Transfer secrets through an approved secure channel.
3. **14.3 · Sign-off.** Record the release version, acceptance results, known limitations, approved exceptions, responsibility for support and maintenance, and sign-off by the designated owner. Confirm access ownership before handover.

**Exit** — The receiving team can operate the system and recover from a documented failure without relying on this conversation.

## Engineering checklist for the next assistant

- Read `AGENTS.md` and check `.ai/rules` before editing. Confirm installed versions with `composer show --direct` and `package.json`. The checkpoint uses PHP 8.5, Laravel 13, Fortify 1.43, Inertia 3, Vue 3 and Pest 5.
- Check `git status --short` and `git log -3 --oneline`. Preserve newer work. Read the relevant local skills and version-specific documentation. Use existing code conventions and tests.
- Use isolated test data. Verify the testing database configuration before running tests. Begin with the smallest relevant Pest files. Run the full suite for broad changes. Run Pint on modified PHP, Vue lint and type checks for frontend edits, and build when relevant.
- At completion, update `UPDATES.MD`. State what changed, what remained unchanged, how each affected role can verify it, which tests passed or were skipped, any outstanding risks and the proposed next scope. Wait for approval before starting the next phase.
