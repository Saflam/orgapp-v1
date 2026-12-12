# Articles module

The Articles module is a separate organization-scoped publishing module built on the same publishing, audience, media, revision, scheduling and notification architecture as the News module. It is independently enabled per organization and depends on `Core` and `Member`.

## Article fields

- `title`: display title; supports English, Malayalam or mixed-language text.
- `title_english`: required English search title. Management search matches both `title` and `title_english`; slugs are generated from `title_english`.
- `content_html`: HTML-editor content, sanitized on write and read using the dedicated UTF-8 Articles Purify profile.
- Featured image: uploaded through the private Media Library collection and delivered only through the publication- and audience-aware media endpoint.

There is no publishing-location field.

## Module activation and permissions

`Articles` is enabled at the package level in `modules_statuses.json` and remains optional per organization. It registers individual `articles.*` permissions through Core's PermissionRegistry and declares `Core` and `Member` dependencies. The organization Super Administrator automatically has access to all registered non-Finance permissions through Core's existing AuthorizationService behavior.

## Management and public routes

- Management page: `GET /organization/articles` (`articles.management`).
- Public feed: `GET /api/v1/articles`.
- Public detail: `GET /api/v1/articles/{article}`.
- Management API: `/api/v1/manage/articles`.
- Categories: `/api/v1/manage/articles/categories`.
- Featured image upload: `POST /api/v1/manage/articles/{article}/media/featured`.
- Inline image upload: `POST /api/v1/manage/articles/{article}/media/inline`.
- Public media delivery: `GET /api/v1/articles/{article}/media/{media}`.

Management APIs require their corresponding `articles.*` permission. Media management requires `articles.manage_media`. Public media delivery checks publication state and audience eligibility.

## Included behavior

- Draft creation and editing; publish, unpublish, schedule, cancel schedule, archive and restore.
- Organization-scoped categories, restricted audiences and publication-time audience snapshots.
- Member and optional Committee audience providers.
- Revision snapshots for content, audience, media and lifecycle changes.
- Featured and inline image upload using JPEG, PNG and WebP, private local storage and the existing Spatie Media Library integration.
- Organization-timezone-aware scheduled publishing.
- Optional publication notifications through Core NotificationService with channel preferences, deduplication and queue delivery.
- Public and restricted article visibility, organization isolation and permission-protected management APIs.

## Notes

The current browser management page uses a source HTML textarea for `content_html`; it is the editor surface to be replaced or enhanced with the chosen WYSIWYG HTML editor during the frontend editor phase.

The `articles:publish-scheduled --limit=100` command is scheduled every minute from `routes/console.php`; production must run Laravel's scheduler.
