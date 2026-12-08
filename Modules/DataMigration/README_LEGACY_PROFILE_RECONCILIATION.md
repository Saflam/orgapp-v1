# Legacy member profile reconciliation

This command updates profile data for already-imported members using the existing `data_migration_mappings` records. It does not create users, members, organization memberships, membership records, or dependants.

## Dry run

```powershell
php artisan datamigration:reconcile-legacy-member-profiles 1
```

Dry run is the default. It creates a migration-run audit row but does not write profile data or issue rows.

## Execute

```powershell
php artisan datamigration:reconcile-legacy-member-profiles 1 --execute
```

Optionally set the source-member chunk size:

```powershell
php artisan datamigration:reconcile-legacy-member-profiles 1 --chunk=200
```

## Reconciliation policy

- Only existing mappings for the selected organization and configured legacy connection are used.
- Missing/invalid member, user, or dependant targets are reported; no identity records are created.
- Existing non-empty profile values are preserved. Missing values may be populated from legacy.
- Conflicting phone and identification values are preserved and reported for review.
- Legacy local and permanent addresses are reconciled by `user_id` and `address_type`.
- Civil ID and passport numbers are reconciled separately. Passport expiry is copied only when present and parseable. No Civil ID expiry is invented because the legacy `member_details` source has no Civil ID expiry field.
- PACI, SNDP, and legacy document-image references are retained under `members.metadata.legacy_profile` without copying media files.
- Dependants are matched through their existing `member_dependents` mapping; their IDs are written to `member_dependant_identifications`.
- Re-running the command is designed not to create duplicate phone/address/identification rows when the prior run completed successfully.

Review the migration run summary and `data_migration_issues` before relying on the results. Take a database backup before executing against production.
