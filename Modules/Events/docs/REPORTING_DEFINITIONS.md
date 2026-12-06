# Events reporting contract

This document records the metric definitions implemented by `EventReportService` and the filters exposed by `EventReportController`. It is a contract for API consumers and the Events management report panel; it does not introduce new database fields or change existing calculations.

## Report endpoints

All authenticated report endpoints require `events.reports.view` in the relevant organization or exact unit context. Unit-scoped users only receive events within units where they hold that permission. An inaccessible event is returned as not found rather than exposing its existence.

| Endpoint | Purpose |
|---|---|
| `GET /api/v1/events/{event}/report` | Event-level aggregate summary |
| `GET /api/v1/events/reports/summary` | Organization-wide aggregate summary |
| `GET /api/v1/events/reports/categories` | Aggregates grouped by event category |
| `GET /api/v1/events/{event}/reports/registrations` | Paginated participant/registration records |
| `GET /api/v1/events/{event}/reports/attendance` | Paginated attendance scan records |
| `GET /api/v1/events/{event}/reports/passes` | Paginated pass records and roster details |

Each JSON report has a corresponding CSV export endpoint ending in `/export`.

## Filters

### Organization and category summaries

- `from`, `to`: inclusive `Y-m-d` dates applied to event `starts_at`.
- `unit_id`: unit belonging to the active organization.
- `category_id`: category belonging to the active organization.
- `status`: `draft`, `published`, or `cancelled`.

The result is constrained by the caller's visible event IDs before these filters are applied. Supplying a unit or category filter cannot widen the caller's authorization scope.

### Event detail reports

All detail reports accept:

- `from`, `to`: inclusive `Y-m-d` dates.
- `per_page`: 1–100; default 25.

Additional filters:

- Registrations: `status` (`invited`, `registered`, `cancelled`, `no_show`) and `search` (name, email, or phone; maximum 120 characters). Dates apply to `registered_at`.
- Attendance: `action` (`entry` or `exit`). Dates apply to `scanned_at`.
- Passes: `status` (`active`, `revoked`, `expired`). Dates apply to `issued_at`.

## Metric definitions

### Events and registrations

- `registrations.total` is the count of all participant records for the selected events, including cancelled and no-show records. It is not the count of currently active registrations.
- `invited`, `registered`, `cancelled`, and `no_shows` are counts of records in those respective statuses. `by_status` retains any additional statuses present in the data.
- No-show and cancellation totals are based on the participant's current status. The report is not a historical status-transition ledger.

### Passes and capacity

- `passes.total` includes passes in all statuses.
- `active_capacity` is the sum of `capacity` for active passes only.
- `currently_inside` is the sum of `current_inside` for active passes only.
- `remaining_capacity` is `max(0, active_capacity - currently_inside)`.
- `never_scanned` counts active passes with no attendance scan records.
- `distinct_passes_scanned` counts distinct pass IDs with at least one scan.

### Attendance and unique attendees

- `entry_movements` and `exit_movements` count scan records, not people.
- `entry_quantity_total` and `exit_quantity_total` sum the `quantity` values. Entry totals include re-entry movements and must not be interpreted as unique attendees.
- Quantity-based scans (`event_pass_attendee_id` is null) and identity-based scans (attendee ID is present) are reported separately.
- `unique_individual_attendees_scanned` counts distinct attendee roster record IDs scanned within each event. Organization/category totals sum these per-event counts; the same human attending two events can therefore contribute once to each event. It is not a cross-event person deduplication metric.
- Quantity-only scans are excluded from unique individual attendee counts.

### Roster reconciliation

- `registered_individual_attendees` counts roster records.
- `individual_attendees_currently_inside` and `individual_attendees_outside` count roster records by their current state.
- `passes_with_occupancy_mismatch` compares each pass's `current_inside` value with the number of its roster records marked `inside`. It only evaluates passes that have an individual roster. A nonzero count sets `occupancy_reconciliation` to `review_required`; reports do not automatically repair operational records.

## CSV safety and privacy

- CSV text cells beginning with spreadsheet formula trigger characters (`=`, `+`, `-`, or `@`, including leading whitespace) are prefixed with an apostrophe to mitigate spreadsheet formula injection.
- Pass bearer tokens and token hashes are not included in report exports.
- CSV responses are UTF-8 with a BOM for spreadsheet compatibility and are sent with no-store cache headers.

## Deliberate limitations

- The management report panel currently presents event-level aggregate metrics and links to the existing CSV exports. Rich filtered detail tables and PDF export are deferred.
- Quantity-only historical scans cannot be converted into individual identities retroactively.
- These reports are operational summaries, not immutable financial or audit statements. Attendance scan and correction audit endpoints remain the source for detailed operational review.
