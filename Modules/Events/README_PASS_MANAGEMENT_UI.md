# Events pass management UI update

This batch completes the pass-delivery and group-attendee management workflow in the organization Events page.

## Pass email delivery

- The Invitees list now shows event-level counts for queued, sending, sent, failed, not-requested and cancelled notifications.
- Failed deliveries are listed with the invitee display name, failure time and retry availability. The delivery API continues to omit email addresses and bearer tokens.
- Failed-delivery results use the existing paginated API response.
- Retry is shown only when the pass is active, nobody is inside, the event is still published and not ended, the participant is eligible, and a recipient email is available.
- Retrying continues to rotate the token hash. The old QR token is invalidated and the replacement QR is delivered by the queued email only; it is never shown in the browser.

## Group attendee roster

- Group passes expose a Manage roster action from the Invitees list.
- The roster UI shows attendee name, email, category, attendance state and entry count.
- Authorized invitation managers can add, edit and remove named attendees before attendance scanning begins.
- Roster mutation endpoints lock the pass row and reject changes after any attendance scan, while a person is inside, or when the pass is inactive.
- Roster reads and mutations are scoped to the current organization, event and pass. Existing event authorization middleware and `events.invitations.send` permission are retained.

## Files

- `Modules/Events/app/Http/Controllers/Api/EventParticipantController.php`
- `Modules/Events/app/Http/Controllers/Api/EventPassAttendeeController.php`
- `Modules/Events/app/Services/EventPassService.php`
- `Modules/Events/resources/views/index.blade.php`
- `Modules/Events/routes/api.php`
- `Modules/Events/tests/Feature/EventPassAttendeeApiTest.php`
- `Modules/Events/tests/Feature/EventManagementPageTest.php`

No database migration or new package is required.
