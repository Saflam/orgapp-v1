# Legacy member import — Stage 1

## Target

Saflivo `Modules/DataMigration`.

This command imports legacy users, member profiles, membership records and the generic `member_details` fields into the selected Saflivo organization. It uses the existing `data_migration_mappings`, `data_migration_runs` and `data_migration_issues` tables.

It does **not** import dependent records or member-to-member relationship rows in this stage. Those require a separate mapping pass and relationship-enum reconciliation. Do not treat the migration as complete until those stages are added and reconciled.

## Important safeguards

- Run only against a local copy of `saradhi_legacy`.
- Run dry-run first.
- Never run `migrate:fresh`, `migrate:refresh`, or truncate tables.
- The command does not dispatch member domain events; initial import does not generate synchronization events.
- Existing mapped source rows are skipped, so rerunning the command is idempotent for rows with mappings.
- Legacy passwords are copied as existing password hashes so mobile users can retain their current credentials. Do not expose the archive or database dump.
- If an email conflicts with an existing Saflivo user, a placeholder `legacy-{id}@import.invalid` is assigned. If a phone conflicts, it is left null. Review these conflicts before enabling login.
- Civil ID, passport values, and legacy document paths are preserved in `members.metadata.legacy_profile`; document files themselves are not copied by this command.
- Legacy `memberships.mid` is normalized using the organization's configured membership number series. Null mids remain null; no new number is invented.
- Legacy statuses `inactive` and `rejected` are mapped to Saflivo `cancelled`, with the original status preserved in metadata.
- 783 legacy primary member profiles without a membership row remain members without a membership row.

## Install

Copy the `Saflivo/Modules/DataMigration` files into the existing Saflivo module, preserving paths. Merge the provider registration change if it is supplied separately. Do not replace the existing DataMigration module folder wholesale.

## Commands

From the Saflivo project root:

```powershell
php artisan datamigration:check-legacy
php artisan datamigration:import-units 1
php artisan datamigration:import-members 1
```

The last command is a dry-run unless `--execute` is supplied.

After reviewing the dry-run and confirming the organization ID:

```powershell
php artisan datamigration:import-members 1 --execute
```

## Verify

```powershell
php artisan tinker --execute="dump(DB::table('members')->where('organization_id', 1)->count()); dump(DB::table('memberships')->count()); dump(DB::table('data_migration_issues')->latest('id')->limit(20)->get());"
```

Compare with the legacy source:

```powershell
php artisan tinker --execute="dump(DB::connection('legacy')->table('members')->count()); dump(DB::connection('legacy')->table('memberships')->count()); dump(DB::connection('legacy')->table('member_details')->count());"
```

This stage is an initial import only. It is not the live bidirectional synchronization implementation.
