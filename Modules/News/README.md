# News module

The module follows the Saflivo `Modules/{Module}/app` layout and Laravel Modules v13 metadata/autoload conventions.

## Activation

`News` is enabled at the package level in the root `modules_statuses.json` so its service provider and routes are loaded. It remains optional per organization through the existing `OrganizationModuleService`. The module declares `Core` and `Member` as organization-level dependencies. Committee targeting is registered as an optional audience provider and is rejected unless Committee is enabled for the organization.

## Implemented in this delivery

- Module metadata, Composer PSR-4 mapping, service provider, web route provider and API route provider.
- Organization sidebar navigation entry under the News group, shown only when the organization has News enabled and the user has at least one News management permission.
- News management landing page at `GET /organization/news` (`news.management`); the full browser-based editor remains a later UI phase.
- News permissions registered through Core's `PermissionRegistry`.
- News dependency registration through Core's `ModuleDependencyRegistry`.
- Organization-scoped news and category persistence.
- Draft creation, editing, soft deletion, immediate publishing, unpublishing, archiving and restoring.
- Public and restricted visibility.
- Category assignment.
- Generic audience-provider contract and registry.
- Member all-member and unit audience providers.
- Optional Committee audience provider without a PHP dependency on Committee classes.
- Publication-time audience snapshots. Snapshot eligibility uses active organization access and active membership/unit/committee membership as of the publication instant. Previously captured users are retained on later publication/audience changes.
- News revision snapshots for create, edit, audience change, publish, unpublish, archive, restore, pin and ordering-related actions.
- Public feed and detail APIs plus permission-protected management APIs.
- UTF-8 HTML sanitization for English, Malayalam and mixed-language rich text.
- Featured and inline News image uploads using the existing Spatie Media Library integration. News images are stored on the private `local` disk and streamed through an organization- and audience-aware endpoint. JPEG, PNG and WebP are accepted; SVG and other formats are rejected.
- Organization-timezone-aware scheduled publishing. Local `datetime-local` values are converted to UTC, and the scheduled UTC instant is unaffected by later organization timezone changes.
- Optional publication notifications through Core NotificationService, respecting organization channel configuration, user channel preferences, and Core queue delivery. Public news targets active organization members; restricted news targets its publication-time audience snapshot intersected with current active organization access.

## Not yet implemented

The backend is not yet the complete finalized News roadmap. Tags, revision comparison/restoration endpoints, analytics, SEO sharing metadata, comments/reactions, and the full browser-based editor remain follow-up work. Manual ordering and pinning endpoints are included. `content_html` is sanitized on write and read; the frontend must still render it only through the agreed sanitized HTML boundary.

## Web navigation route

- News sidebar entry: `GET /organization/news` (`news.management`).
- The landing page confirms that the backend APIs are available; the full browser-based editor is not part of this backend increment.

## API route groups

- Public feed: `GET /api/v1/news`
- Public detail: `GET /api/v1/news/{news}`
- Management: `/api/v1/manage/news`
- Categories: `/api/v1/manage/news/categories`

Management endpoints require the corresponding `news.*` permission. Media uploads and deletion require `news.manage_media`. All routes require the organization context and organization-level News activation; management routes additionally require authentication and organization access.


## News media API

- `POST /api/v1/manage/news/{news}/media/featured` — upload or replace the featured image (`image` file field).
- `POST /api/v1/manage/news/{news}/media/inline` — upload 1–10 inline images (`images[]` file fields).
- `DELETE /api/v1/manage/news/{news}/media/{media}` — remove an image belonging to that News record.
- `GET /api/v1/news/{news}/media/{media}` — stream an image only when the News item is currently published and the requester is eligible to view it.

Each image is limited to 10 MB and 6000 × 6000 pixels. Each News item can have up to 30 inline images. The private `local` disk is used even though the application's default Media Library disk may be public. No new media table is introduced; the existing Spatie `media` table is reused.

## Scheduled publishing

- Schedule an article with `POST /api/v1/manage/news/{news}/schedule` and the `news.schedule` permission.
- Send `scheduled_at` as a local organization date/time in `YYYY-MM-DDTHH:MM` format (the standard HTML `datetime-local` value). The API interprets it using `organizations.timezone` and stores the equivalent UTC instant.
- The schedule response includes `scheduled_at_local` and `timezone` for display. The persisted `scheduled_at` remains the same UTC instant if the organization timezone is changed later.
- Cancel a pending schedule with `DELETE /api/v1/manage/news/{news}/schedule`; the article returns to `draft`.
- The `news:publish-scheduled` Artisan command publishes due records and captures restricted-audience snapshots at actual publication time. It is scheduled to run every minute from `routes/console.php`.
- Production must run Laravel's scheduler (normally with the standard once-per-minute `schedule:run` cron entry) for automatic publishing to occur.


## Publication notifications

- Set `notification_enabled` to `true` when creating or updating an article to request a notification when it is published. It defaults to `false`.
- Notifications are queued after the publication transaction commits. The News job delegates delivery to Core's `NotificationService`, which applies organization channel settings, user channel preferences, deduplication, and channel delivery queues.
- Public articles notify users with an active membership in the publishing organization. Restricted articles notify only users in the publication-time audience snapshot who still have active organization access.
- The event is `news.published` and the source module is `News`. The service category is `marketing`, so WhatsApp delivery additionally requires the organization's marketing-channel permission and matching configured template.
- A queue worker must be running for publication notifications to be delivered. A failed/retried job does not create duplicate notifications for the same publication instant.
