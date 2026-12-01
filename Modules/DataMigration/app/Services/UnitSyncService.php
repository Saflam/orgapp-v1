<?php

namespace Modules\DataMigration\Services;

use Illuminate\Support\Str;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Unit;
use Modules\Core\Services\OrganizationSettingsService;
use Modules\DataMigration\Models\UnitSyncOutbox;

class UnitSyncService
{
    public const SETTING_ENABLED = 'sync.units.enabled';

    public function __construct(
        private readonly OrganizationSettingsService $settings,
    ) {
    }

    public function isEnabled(Organization $organization): bool
    {
        $value = $this->settings->get($organization, self::SETTING_ENABLED, false);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    public function setEnabled(Organization $organization, bool $enabled): void
    {
        $this->settings->set(
            $organization,
            self::SETTING_ENABLED,
            $enabled ? '1' : '0',
        );
    }

    /**
     * Call inside the same database transaction as the Unit change.
     * Records an event only; it does not perform an HTTP request.
     */
    public function recordOutgoingChange(
        Unit $unit,
        string $operation,
        array $payload,
        string $originSystem = 'saflivo',
        string $destinationSystem = 'saradhi',
    ): ?UnitSyncOutbox {
        $organization = $unit->organization;

        if (! $organization || ! $this->isEnabled($organization)) {
            return null;
        }

        return UnitSyncOutbox::query()->create([
            'organization_id' => $unit->organization_id,
            'event_id' => (string) Str::uuid(),
            'entity_type' => 'unit',
            'entity_id' => (string) $unit->getKey(),
            'operation' => $operation,
            'origin_system' => $originSystem,
            'destination_system' => $destinationSystem,
            'payload' => $payload,
            'status' => 'pending',
            'attempts' => 0,
            'available_at' => now(),
        ]);
    }
}
