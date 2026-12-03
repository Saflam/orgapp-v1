# Legacy Saradhi → Saflivo user identity synchronization

This integration extends the existing signed `/api/integration/v1` integration surface.
It synchronizes legacy login identity/profile data into Saflivo and reuses the existing
`data_migration_mappings` identity map.

## Scope of this stage

- Receives new legacy user registrations at `POST /api/integration/v1/users/events`.
- Authenticates requests with the existing timestamp + raw-body HMAC SHA-256 convention.
- Uses `(organization_id, source_connection, source_table, source_id)` to find the existing
  imported user mapping (`legacy`, `users`, legacy user ID).
- Reuses a mapped user; if no mapping exists, it may bind an exact email match or create a
  new Saflivo user.
- Creates organization access (`organization_memberships`) if absent.
- Uses `unit_sync_inbox` for idempotent event receipt.
- Does **not** create `members` or `memberships`. Those records are created by Saflivo's
  membership-application approval/confirmation workflow.
- Does not transfer passwords or authentication tokens.

## Environment configuration

Configure the same secret and key in both applications.

Saflivo `.env`:

```dotenv
LEGACY_SYNC_INTEGRATION_KEY=saradhi
LEGACY_SYNC_SHARED_SECRET=replace-with-a-long-random-secret
LEGACY_SYNC_TIMESTAMP_TOLERANCE=300
DATA_MIGRATION_LEGACY_CONNECTION=legacy
```

Old Saradhi `.env`:

```dotenv
NEW_PORTAL_SYNC=true
NEW_PORTAL_USER_SYNC_ENDPOINT=https://your-saflivo-domain.example/api/integration/v1/users/events
LEGACY_SYNC_INTEGRATION_KEY=saradhi
LEGACY_SYNC_SHARED_SECRET=replace-with-the-same-long-random-secret
# Only for local development with localhost/127.0.0.1/::1 endpoints
LEGACY_SYNC_ALLOW_HTTP_LOCAL=false
```

The organization code sent by Saradhi must match `organizations.code` in Saflivo. The
legacy connection name must match the connection value used by the completed import and
reconciliation runs so existing mappings are reused.

After changing environment values, clear configuration cache in both applications.

## Important operational limitation

The old portal persists user events in `integration_event_outbox` and delivers them with
`php artisan integration:process-outbox`. Configure the old portal scheduler to run this
command every minute. Failed deliveries remain pending with exponential backoff; the
existing `datamigration:reconcile-legacy-users {organization_id} --execute` command remains
the recovery/backfill mechanism.

The old `transferCreateMember()` direct call to the removed `/migration/createMember`
endpoint is disabled. Membership applications and their review/status history need a
separate event contract and must remain owned by Saflivo.
