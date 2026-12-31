# Migration consolidation report

This archive is a complete project copy based on the supplied `Saflivo.zip`.
The migration cleanup below consolidates schema changes into the canonical
`create_*` migrations where the canonical migration already contains the
same columns and indexes.

## Removed redundant migrations (28)

### Committee
- `Modules/Committee/database/migrations/2026_10_04_210000_add_scope_to_designations_table.php`
- `Modules/Committee/database/migrations/2026_10_22_110000_add_order_and_key_position_to_designations_table.php`
- `Modules/Committee/database/migrations/2026_10_22_120000_add_end_reason_to_committee_memberships_table.php`

The original `create_designations_table` already defines `scope`, `sort_order`,
`is_key_position`, and their indexes. The original `create_committee_memberships_table`
already defines `end_reason`.

### Core
- `Modules/Core/database/migrations/2026_10_04_023820_create_organization_identifications_table.php`
- `Modules/Core/database/migrations/2026_10_05_130000_add_expiry_notification_settings_to_organization_identifications.php`
- `Modules/Core/database/migrations/2026_10_17_000002_create_whatsapp_message_usages_table.php`
- `Modules/Core/database/migrations/2026_10_17_000007_add_whatsapp_cost_discrepancy_tracking.php`

The canonical organization-identifications migration already defines
`document_requirements`, `has_expiry`, and `expiry_reminder_days`.
The root WhatsApp usage migration is retained as the single canonical creator;
it includes `delivery_status`, which is absent from the duplicate module version.
The WhatsApp cost reconciliation create migration already defines the discrepancy
tracking fields.

### DataMigration
- `Modules/DataMigration/database/migrations/2026_12_03_130000_add_profile_photo_updated_at_to_users.php`

The root users migration already defines `profile_photo_updated_at`.

### Events
- `Modules/Events/database/migrations/2026_10_09_120003_add_registration_fields_to_events_table.php`
- `Modules/Events/database/migrations/2026_10_10_120000_add_delivery_tracking_to_event_passes_table.php`
- `Modules/Events/database/migrations/2026_10_10_120001_add_registration_capacity_and_cutoffs_to_events_table.php`
- `Modules/Events/database/migrations/2026_10_10_120002_add_attendee_details_to_attendance_corrections_table.php`
- `Modules/Events/database/migrations/2026_12_07_120000_add_qr_artifact_path_to_event_passes_table.php`
- `Modules/Events/database/migrations/2026_12_24_120000_add_event_completion_tracking.php`

The canonical events, event-passes, and attendance-corrections create migrations
already contain these fields. The removed registration-capacity migration also
created `event_attendance_corrections`, which is separately and more completely
created by the retained `2026_10_10_120001_create_event_attendance_corrections_table.php`.

The event invitation management migration is retained because it creates
independent tables, adds `invitee_type_id`, and seeds system invitee types.

### Finance
- `Modules/Finance/database/migrations/2026_10_08_000009_add_unique_source_to_finance_journals.php`
- `Modules/Finance/database/migrations/2026_11_09_000001_add_unit_attribution_to_finance_journals.php`
- `Modules/Finance/database/migrations/2026_11_10_000001_add_journal_reversal_fields.php`
- `Modules/Finance/database/migrations/2026_11_10_000002_add_cash_flow_classification_to_finance_accounts.php`

The canonical finance-journals and finance-accounts create migrations already
contain these columns and indexes. The cost-center migration is retained because
it creates a separate table and adds a foreign key from journal lines after the
cost-center table exists.

### Member
- `Modules/Member/database/migrations/2026_10_05_000002_add_member_id_to_membership_applications_table.php`
- `Modules/Member/database/migrations/2026_10_05_130001_add_expires_at_to_user_identifications.php`
- `Modules/Member/database/migrations/2026_10_16_000001_add_family_payment_policy_to_member_payment_items.php`
- `Modules/Member/database/migrations/2026_10_18_000001_make_membership_application_type_optional.php`
- `Modules/Member/database/migrations/2026_10_26_160000_add_status_reason_to_memberships_table.php`
- `Modules/Member/database/migrations/2026_11_18_000001_allow_shared_family_membership_numbers.php`
- `Modules/Member/database/migrations/2026_12_15_000001_add_membership_status_policy_to_member_payment_items.php`
- `Modules/Member/database/migrations/2026_12_15_000002_add_status_reason_code_to_memberships.php`

The original membership-application, user-identification, member-payment-item,
and memberships create migrations already contain the corresponding fields.
The original members migration already uses a non-unique organization/membership
number index, so the shared-family-number migration's attempt to drop a unique
index that does not exist is unnecessary.

### Root
- `database/migrations/2026_10_17_000003_repair_whatsapp_message_usages_table.php`
- `database/migrations/2026_12_03_180000_add_home_contact_country_iso2_to_user_details.php`

The canonical root WhatsApp usage migration is retained. The original
`create_user_details_table` already defines `home_contact_country_iso2`.

## Retained migrations

All independent table-creation migrations, permission/data/configuration migrations,
and schema changes not already present in the canonical create migrations are retained.
In particular, notification-channel permission/entitlement migrations, event invitation
management, finance cost centers, finance tax/settlement/supplier tables, and the
membership-number schema itself remain.

## Validation

All PHP migration files in this archive were syntax-checked with `php -l`.
A database-backed `php artisan migrate:fresh` was not run as part of packaging;
run it in your local environment to validate against your MySQL version and configuration.
