# VGN-83 organiser report access boundary

The owner-approved policy under I-04/F-116 and EV-05/F-78/F-79 restricts organisers to assigned events and read-only aggregates. Tickera check-in credentials allow writes. Its general sales reader uses an event-independent order query and cache. Neither supports this organiser delegation. Reporting definitions and the EventSales integration remain with F-82 and VGN-63.

The candidate uses the current WordPress actor, the ungranted primitive capability `vg_read_assigned_event_reports`, and current assignments. There is no HTTP route, report implementation, capability grant, assignment UI or live audit storage. Synthetic inputs establish the privacy contract. The sole candidate output is a nonnegative integer `attendance_count`; this does not define how attendance is calculated.

## Assignment and request lifecycle

The proposed assignment authority is an explicitly administered list of positive event IDs under site-prefixed WordPress user meta `vg_event_report_assignments`. No existing editorial or commerce relationship provides a security assignment. The per-user list needs no registry or new table. The approved administrator must establish the eventual writer with capability, scope validation and private audit. The candidate only reads it. Empty or absent metadata denies access. Invalid metadata fails closed. Suspension removes the reporting capability or all assignments. Revocation removes the event from the list. It does not depend on terminating the session.

Each invocation checks current actor, reporting capability, GET, a canonical event ID, assignment and a published Tickera event before it calls the reader. Revocation is checked on subsequent requests through native WordPress metadata APIs. This version does not cancel an in-flight request after access has been granted. Keep any future shared report cache inside the reader and key it by the validated event and report scope. Do not cache organiser responses ahead of the guard.

The private audit callback is mandatory and receives actor, resource, action, scope, outcome and time. A failing sink prevents returning a successful result. Assignment writes must separately record prior and new scope, approver and outcome. Audit retention and a suitable private sink remain runtime prerequisites. A missing or invalid report cannot return a partial payload. An exception propagates to the future caller, which must provide a private error and avoid returning report data.

## Staff and runtime limits

Reuse native editorial object capabilities only for the approved content scope. Do not delegate broad Woo order edit, PMPro member edit, global Masteriyo enrolment or Tickera event administration where the responsibility requires a narrower permission. No existing staff role is changed by this candidate.

Before any route or assignment provisioning, independently review the data contract, private audit sink and admin writer. Separately authorise two disposable users and two owned synthetic events. Verify assigned read, unassigned and direct API denial, absence of mutation/export and personal data, revocation in the existing session, and exact cleanup under PE-007. Financial definitions stay outside this slice.
