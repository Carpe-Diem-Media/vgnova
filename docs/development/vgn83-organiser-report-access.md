# VGN-83 organiser report access boundary

The owner-approved policy under I-04/F-116 and EV-05/F-78/F-79 restricts organisers to assigned events and read-only aggregates. Tickera check-in credentials allow writes. Its general sales reader uses an event-independent order query and cache. Neither supports this organiser delegation. Reporting definitions and the EventSales integration remain with F-82 and VGN-63.

The candidate uses the current WordPress actor, the ungranted primitive capability `vg_read_assigned_event_reports`, and current assignments. There is no HTTP route, report implementation, capability grant, assignment UI or live audit storage. Synthetic inputs establish the privacy contract. The sole candidate output is a nonnegative integer `attendance_count`; this does not define how attendance is calculated.

## Assignment and request lifecycle

The proposed assignment authority is site-prefixed WordPress user meta, `vg_event_report_assignments`, with exactly one row containing a list of positive integer event IDs. The native all-values read fails closed for missing, empty, duplicate, conflicting or malformed records. Editorial and commerce relationships confer no assignments. The future administrator writer must preserve the one-row invariant, verify authority and event scope, invalidate metadata caches through native APIs, and prevent writes through general profile, REST, metadata and delegated administration paths. This candidate only reads assignments.

Every request checks the current actor, dedicated capability, semantic `read_report` action, canonical event ID, current assignment, and published Tickera event before invoking the reader or its cache. A future route must independently enforce its HTTP method and map only the approved action to this contract. Exports, refunds, check-in changes, and ticket mutations are outside the read action. The trusted reader accepts only the validated event ID. Key any shared report cache by validated event and report scope. Do not cache authorised responses ahead of this boundary.

Suspension or revocation removes the capability or relevant assignment. Subsequent requests check the current state even in the same session. The boundary does not cancel an already authorised in-flight request.

The required private audit callback receives actor, requested event, semantic action or a generic unsupported action, scope, outcome, and UTC time. An identity, assignment, event validation, or reader exception records `dependency_failure` where the sink is available. Invalid report shape records `invalid_report`. No failing path returns data or includes raw exceptions, credentials or report contents. A throwing audit sink denies both authorised and denied requests without disclosing the exception. The writer must separately audit prior and new scope. The sink and retention await separate review.

## Staff and runtime limits

Reuse native editorial object capabilities only for the approved content scope. Do not delegate broad Woo order edit, PMPro member edit, global Masteriyo enrolment or Tickera event administration where the responsibility requires a narrower permission. No existing staff role is changed by this candidate.

Before any route or assignment provisioning, independently review the data contract, private audit sink and admin writer. Separately authorise two disposable users and two owned synthetic events. Verify assigned read, unassigned and direct API denial, absence of mutation/export and personal data, revocation in the existing session, and exact cleanup under PE-007. Financial definitions stay outside this slice.
