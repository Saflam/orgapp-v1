# Banners module

Organization-scoped image banner publishing for Saflivo. This module follows the News module's publishing, audience, category, scheduling, media, revision, notification, and authorization patterns.

## Banner fields

- Title
- Short description (maximum 500 characters)
- Link type: `internal` or `external`
- Destination URL
- One featured image (JPEG, PNG, or WebP; maximum 10 MB)
- Visibility: public or restricted audience
- Categories
- Publication notification setting

News article body and publishing location are intentionally not included.

## Link validation

- External destinations must be valid HTTPS URLs.
- Internal destinations must be site-relative paths beginning with one `/`; protocol-relative URLs (`//host`) are rejected.

## Publishing behavior

- Banners are saved as drafts first.
- A featured image is required before publishing or scheduling.
- Immediate publication and scheduled publication create revision records.
- Scheduled banners are processed by `banners:publish-scheduled`.
- Public and restricted visibility follow the News audience snapshot model.
- If publication notifications are enabled, Core notification delivery is used with deduplication.

## Module dependencies

`Banners` depends on `Core` and `Member`. Committee audiences are available when the Committee module is enabled.

## Organization administration

- Page: `/organization/banners`
- Navigation route: `banners.management`
- Management API: `/api/v1/manage/banners`
- Public feed: `/api/v1/banners`

## Main permissions

- `banners.view`
- `banners.create`
- `banners.update`
- `banners.delete`
- `banners.publish`
- `banners.schedule`
- `banners.unpublish`
- `banners.archive`
- `banners.manage_categories`
- `banners.manage_media`
- `banners.manage_audiences`
- `banners.reorder`
- `banners.pin`
- `banners.view_revisions`

Additional permission definitions mirror the News module's registry.

## Installation

1. Copy the `Modules/Banners` directory into the application.
2. Add `"Banners": true` to `modules_statuses.json` (already included in this patch).
3. Run `composer dump-autoload`.
4. Run `php artisan migrate`.
5. Enable the Banners module for the target organization.
6. Assign the relevant `banners.*` permissions to organization roles.
7. Ensure the Laravel scheduler runs the scheduled publication command.

## Scheduled publication

The module registers the command:

```bash
php artisan banners:publish-scheduled
```

Schedule it using the application's existing Laravel scheduler configuration.


## Installation note: module activation status

This package intentionally does not include the project-level `modules_statuses.json` file. Do not overwrite that file when installing a module. If Banners is not already listed, add `"Banners": true` to your existing JSON object, preserving all other module entries.
