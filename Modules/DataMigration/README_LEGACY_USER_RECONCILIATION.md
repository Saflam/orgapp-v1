# Legacy user reconciliation

This addition checks for old-portal users referenced by either `members` or `membership_requests` that do not have a valid `data_migration_mappings` entry in Saflivo.

It reuses the existing legacy mapping convention:

- `source_connection`: the configured legacy connection (normally `legacy`)
- `source_table`: `users`
- `source_id`: old portal `users.id`
- `target_table`: `users`
- `target_id`: Saflivo `users.id`

The command does not overwrite an already-mapped user's profile. It repairs a missing mapping only when it can identify an existing Saflivo user by exact email, or creates a new Saflivo user when no exact email match exists. A phone-only match is deliberately treated as a conflict because legacy family accounts may share phone numbers.

## Prerequisites

1. Saflivo migrations must be up to date.
2. The `legacy` database connection must point to the old Saradhi database and be read-accessible.
3. Confirm the correct Saflivo organization ID.
4. Back up the Saflivo database before running with `--execute`.

## 1. Dry run

```bash
php artisan datamigration:reconcile-legacy-users 1
```

Replace `1` with the destination organization ID. The command reports how many users are already mapped, can be mapped by exact email, need to be created, or require manual conflict review. A dry run does not create users or mappings; it does create a migration-run record and issue records for conflicts.

## 2. Execute reconciliation

After reviewing the dry-run result:

```bash
php artisan datamigration:reconcile-legacy-users 1 --execute
```

Review issues in `data_migration_issues` if the command reports conflicts or failures. Do not resolve a phone-only conflict by automatically merging accounts; verify the person's identity first.

## 3. Import member records that were added after the original import

After user mappings are reconciled, run the existing member importer again:

```bash
php artisan datamigration:import-members 1 --execute
```

The importer skips members that already have valid member mappings and imports newly-added legacy member rows using the user mappings created by the reconciliation command. Confirm its summary and review any migration issues.

If units were added after the initial unit import, run the existing unit importer first and review its dry-run output:

```bash
php artisan datamigration:import-units 1
php artisan datamigration:import-units 1 --execute
```

## 4. Feature test

```bash
php artisan test Modules/DataMigration/tests/Feature/ReconcileLegacyUsersTest.php
```

The feature tests cover creation of a missing user, repairing a missing mapping by exact email without creating a duplicate, dry-run safety, and refusing an unsafe phone-only merge.

## Scope note

This is the legacy-user reconciliation step only. It does not yet implement live bidirectional profile events or membership-application lifecycle synchronization. Those require the paired old-portal outbox/receiver and Saflivo receiver/outbox changes; do not treat this command as a substitute for that live integration.
