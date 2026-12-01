# Legacy dependant and relationship import

This stage follows the completed Stage 1 member import. It imports legacy `member_dependents` records and all supported relationship endpoint patterns into one Saflivo organization.

## Preconditions

1. Stage 1 member import must have completed successfully.
2. The destination organization must be the same organization used for Stage 1.
3. The legacy connection configured by `DATA_MIGRATION_LEGACY_CONNECTION` must point to the local Saradhi database. The default connection name is `legacy`.
4. The new `dependant_relationships` migration must have been applied.
5. Review the Stage 1 member mappings before proceeding.

## What this stage imports

| Legacy source pattern | Saflivo destination |
|---|---|
| Member ↔ member | `member_relationships` |
| Member ↔ dependant | `member_dependant_relationships` |
| Dependant ↔ dependant | `dependant_relationships` |

Reciprocal legacy rows are consolidated into one destination relationship. For dependant-to-dependant relationships, endpoint IDs are stored in canonical ascending order.

Some legacy `member_relations` rows contain more than one populated endpoint pair. The importer extracts each supported pair independently. To preserve a source row that contributes to more than one relationship, it uses separate mapping streams:

- `member_relations_member_member`
- `member_relations_member_dependant`
- `member_relations_dependant_dependant`

The original legacy row ID is retained in each stream's mapping.

## Dependant duplicate handling

Legacy dependants are grouped using:

1. `parent_user_id + normalized civil_id`, when civil ID is present.
2. Otherwise, `parent_user_id + normalized name + date of birth`.
3. If the parent or fallback identity fields are insufficient, the source row is kept separate.

Duplicate rows are merged field-by-field; later non-empty values win. Every legacy dependant ID receives its own `data_migration_mappings` row pointing to the shared Saflivo dependant.

`parent_mid` is retained as legacy metadata only. It is not treated as a member foreign key.

## Relationship handling

- Parent/child types are normalized when reciprocal direction is reversed.
- Spouse, sibling and in-law types are treated as symmetric.
- Other relationship types retain their source type when no inverse enum exists.
- When reciprocal rows disagree after normalization, the canonical-direction row is preferred and a migration issue is recorded.
- A relationship with an unmapped endpoint is not imported; it remains eligible for a later rerun after its endpoint mapping is corrected.
- A source row may map to more than one destination relationship through the separate mapping streams described above.
- Legacy active state and source timestamps are preserved in destination columns/metadata where available.

## Media and identification data

This command does not copy image/document files into Spatie Media Library. Legacy avatar and civil/passport document paths and identification values are preserved in dependant metadata for a separate media/identification migration stage. Do not expose the legacy archive or source document paths publicly.

## Run the import

From the Saflivo project root, first run a dry-run:

```powershell
php artisan datamigration:import-dependants 1
```

Replace `1` with the destination organization ID.

Review the run summary and `data_migration_issues`. The dry-run creates a migration run and issue records, but does not write dependants, relationships or source mappings.

After reviewing the dry-run:

```powershell
php artisan datamigration:import-dependants 1 --execute
```

The command is designed to be rerunnable. Existing source mappings are checked and validated; incomplete or conflicting mappings are reported instead of silently overwritten.

## Verify

```powershell
php artisan tinker --execute="dump(DB::table('member_dependants')->where('organization_id', 1)->count()); dump(DB::table('member_relationships')->count()); dump(DB::table('member_dependant_relationships')->count()); dump(DB::table('dependant_relationships')->count());"
```

Inspect the latest run and issues:

```powershell
php artisan tinker --execute="dump(DB::table('data_migration_runs')->where('organization_id', 1)->latest('id')->first()); dump(DB::table('data_migration_issues')->latest('id')->limit(30)->get());"
```

Never run `migrate:fresh`, `migrate:refresh`, or truncate destination tables for this import.
