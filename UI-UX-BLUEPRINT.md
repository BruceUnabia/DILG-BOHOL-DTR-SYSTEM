# DILG Bohol DTR | UI/UX delivery blueprint

**Planning draft · 28 December 2026**

**Scope** — Corrections, Official Business, employee navigation and reviewer navigation on phones, tablets and desktops.

## Goal

An employee can find any past request, understand who has it and see the outcome. A Cluster Head or HR officer can open one queue, identify the oldest request they can act on, inspect the evidence and record a decision without losing their place.

The first release covers both request modules from submission through final review. The second release applies the proven interaction patterns to navigation and shared controls. Keep the current attendance rules, permissions, DTR calculations, authentication and visual identity throughout.

## How we will measure success

Use the same sample records and tasks before and after implementation. Record elapsed time, wrong turns and whether each person needed help. The targets below are proposed usability goals. Establish the baseline before treating any improvement as measured.

| Task | Acceptance target |
| --- | --- |
| Employee finds a rejected request older than the latest 30 using its work month | Within 30 seconds, with the outcome and any employee-facing reason visible |
| Employee opens a missing time-out alert | The form opens with the correct record and request type selected |
| Reviewer opens Corrections or Official Business from navigation | The first view contains only actionable requests, oldest submission first |
| Reviewer finds one employee by name or ID | Within 20 seconds, with the office and work date visible for verification |
| Reviewer completes a decision | One recorded decision, immediate feedback and the next actionable list in the same context |
| Reviewer checks an in-progress Field Officer trip | The current reviewer and the effect on DTR credit are clear before any action |

## Approval rules that every screen must follow

| Request | Who acts first | What completes it |
| --- | --- | --- |
| Field Officer correction | Assigned Cluster Head | Cluster Head approves or rejects |
| Field Officer Official Business | Assigned Cluster Head accepts and sends to HR, or rejects | HR approves or rejects accepted requests. HR can return one to the Cluster Head with a reason |
| PC (Program Coordinator) correction | HR | HR approves or rejects |
| PC Official Business | HR | HR approves or rejects |
| Existing general Employee accounts | Assigned office Administrator | Preserve the existing endorsement and HR decision path, including returns |

Use the existing server authorization rules for every list, count, attachment, detail and decision. Keep read-only roles in the authorized history view. Cluster Heads can only access employees within their assignment. Apply these limits before searching, counting or paginating.

**Awaiting** describes an unfinished request. **Needs my review** means the signed-in reviewer can take action now. Show **Awaiting**, **Approved** and **Rejected** as the three Official Business statuses. Use a second line for the stage, such as “With Cluster Head”, “With HR for final approval” or “Returned to Cluster Head”. Preserve existing correction status meanings.

For example, when a Cluster Head accepts a Field Officer's trip, remove it from that Cluster Head's queue, add it to HR's queue and show the employee “Awaiting · With HR for final approval”. Only final HR approval credits the DTR. A return moves responsibility back to the assigned Cluster Head. A rejection ends review.

## Release 1 — Request management

### 1. Make the full history searchable

**Current gap** — Both employee lists stop at 30 entries. The reviewer pages already paginate 25 entries and expose different review filters. Build on the existing Attendance History filters and shared pagination controls.

| Feature | Employee | Cluster Head | HR |
| --- | --- | --- | --- |
| Default view | My requests | Needs my review | Needs my review |
| Alternative view | New request | All requests in scope | All requests in scope |
| Page size | 10 | 25 | 25 |
| Status and work date range | Yes | Yes | Yes |
| Correction type | Corrections only | Corrections only | Corrections only |
| Employee name or ID | — | Assigned employees | Authorized employees |
| Workplace filter | — | Fixed by assignment | Yes |

- [ ] Filter on the server and remove the 30-entry history limit. Keep the separate eligibility rules for selecting an attendance record when filing a correction.
- [ ] Sort personal and reviewer history by submission time, newest first. Sort the actionable queue by original submission time, oldest first. Use the record ID as a stable tie-breaker.
- [ ] Start with all dates. Label the filter **Work date** and show **Filed** separately. Use the affected DTR workday for corrections. Include any Official Business period overlapping the selected dates, including boundary days. Use Philippine local dates.
- [ ] Keep **Needs my review** and **All requests** visible to reviewers. Place the status filter in All requests. Show the actionable count independently of search filters and use the same eligibility rules for notification badges.
- [ ] Keep filters and page in the URL. Reset to page one when criteria change. Restore the list, scroll position and focus after closing a detail view. When the final row on a page leaves the queue, return to the nearest valid page.
- [ ] Display “Showing 11–20 of 48”. Use Previous and Next on narrow screens. Distinguish an empty history, a cleared queue and zero search results. Provide **Clear filters** when criteria exclude every record.

**Exit check** — Seed 65 requests per module across multiple offices, including duplicate names, tied timestamps, a cross-month trip and an old unresolved request. Verify page boundaries, counts, date matches, deep links and office isolation.

### 2. Make reviewing consistent and safe

Use the Corrections dialog as the reference. Replace the Official Business expandable decision row with the same review structure. Keep each module's evidence specific to the decision.

1. **List** — Show employee name, ID, office, request type or activity, work date, filed date, status and stage. Use **Review** when action is allowed and **View** for read-only details.
2. **Header** — Identify the employee, office, request and current review stage. Keep the close control visible.
3. **Evidence** — For corrections, compare recorded and requested times side by side, including paired entries where relevant. Label missing times explicitly. For Official Business, show activity, location, dates, period, purpose and authorized attachments.
4. **Decision** — Put the employee's reason and prior review context before a labeled notes field. Keep a consistent action order. Show **Return** only where permitted, **Reject** as a destructive action and **Approve** or **Accept and send to HR** as the primary action.
5. **Result** — Disable repeated decisions while saving. On success, refresh the queue and badges and announce the result. On validation or network failure, retain the notes and show the error beside the relevant control. If another reviewer acted first, show the recorded outcome and refresh eligibility.

- [ ] Use a full-height review surface on small screens and a bounded dialog on desktop. Keep long evidence scrollable and the decision controls reachable with the keyboard open.
- [ ] Enforce the existing 255-character notes limit consistently. Require a reason for returns. Validate authorization and the current request stage again when saving.
- [ ] Test double taps, two reviewers acting concurrently, retry after interruption and a decision on the last item of page two. Verify a single DTR effect and audit entry for each successful transition.

### 3. Put employee history and feedback first

**Desktop** — Place the page title and **New request** above a full-width searchable list. Open the form in a dedicated panel or dialog. Keep the work date and status visible without expanding a row.

**Mobile** — Place **New request** near the heading, followed by a compact filter control and stacked entries. Each entry shows the request, work date and status. Open a full-screen form or detail view. Keep the bottom navigation clear of submit controls.

- [ ] Open the form directly for existing History and missing time-out links. Keep the selected record, AM/PM checks, supporting-file rules and validation messages.
- [ ] Show a submission receipt with the request type, work date and next reviewer. Provide a link to the submitted request even when it falls outside the current filters.
- [ ] Show the filed date, submitted information, current stage, decision date when available and employee-facing feedback. Label the employee's reason separately. For older rejections without feedback, show “No reason was recorded.”
- [ ] For first use, show one concise explanation and a **New request** action. For a reviewer with no work, show “You’re caught up” and a link to authorized history.

**Policy decision for HR** — I recommend requiring a short employee-facing reason for future rejections. Current notes are optional for rejection and required for return. Confirm the requirement and who may read each type of note before exposing review text. Keep internal endorsements and return instructions private. Until HR confirms, preserve current validation and show only feedback explicitly designated for the employee. Record the decision before releasing employee feedback.

## Release 2 — Navigation and visual consistency

| Area | Proposed treatment |
| --- | --- |
| HR sidebar | Overview — Dashboard. Attendance — Attendance Records, Daily Time Record, Employee Monitoring, Geofence Map. Requests — Access Codes, Corrections, Official Business. Management — Accounts, Workplaces. System — Access Code Monitoring, Google Drive, Audit Log |
| Cluster Head | Keep Requests and Workplace groups. Make Users and Workplace QR code easy to reach. Use the same queue defaults as HR |
| Employee | Keep Home, History, DTR, Official Business and Corrections. Test long labels and double-digit badges before shortening labels |
| Active navigation | Keep the parent selected on detail pages, after filters and after returning from a decision. Use the neutral selected background and visible keyboard focus |
| Shared controls | Use charcoal primary actions, neutral hover backgrounds, red for destructive actions and gold for institutional branding. Pair status colors with text. Verify light and dark mode separately |

Keep **Accounts** because the current directory also manages office accounts. Test whether staff can distinguish Access Codes from Access Code Monitoring. If they struggle, label the queue **Access Code Requests** and the reporting page **Access Code Monitoring**.

Use 24–28 px desktop titles, 20–24 px mobile titles, 16–18 px section headings, 14–16 px body text and 12–14 px supporting text. Aim for 44 px touch targets and 44–48 px primary actions. Preserve reduced-motion behavior. Verify status and focus contrast on actual backgrounds.

## Verification and rollout

| Check | Evidence required before release |
| --- | --- |
| Authorization | Automated tests for each role, cross-office searches, direct detail URLs, attachment access, badge counts and unauthorized decision attempts |
| Workflow | Automated tests for each route in the approval matrix, including HR return, renewed acceptance, final rejection and DTR credit |
| History | Automated tests for old records, missing legacy notes, date overlap, combined filters, stable paging and empty results |
| Responsive layout | Check 320, 375, 768, 1024 and 1440 px widths. Include long names, long notes, multiple files, open keyboard, large counts and 200% zoom |
| Accessibility | Complete a review using keyboard only. Verify focus return, visible labels, announced errors and status updates, readable contrast and reduced motion |
| Usability | Run the opening tasks with a Field Officer, PC, Cluster Head and HR representative. Record failures and repeat affected tasks after fixes |

**Delivery order** — Establish the baseline and confirm feedback policy. Deliver searchable lists and queues, then review decisions, then employee history and feedback. Run Release 1 checks before applying the navigation and visual changes. Repeat the affected checks after Release 2.

**Release gate** — Block deployment for any unauthorized disclosure, wrong reviewer, duplicate decision, incorrect DTR credit, unreachable historical record or blocked submission. Record test results, unresolved usability issues and the final HR policy decision. Update UPDATES.MD as each change ships.
