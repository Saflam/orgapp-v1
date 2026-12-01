<?php

namespace Modules\Core\Events;

use Modules\Core\Models\Unit;

class UnitChanged
{
    public function __construct(
        public readonly Unit $unit,
        public readonly string $operation,
        public readonly string $originSystem = 'saflivo',
    ) {
    }

    public function payload(): array
    {
        return [
            'id' => (string) $this->unit->getKey(),
            'name' => $this->unit->name,
            'code' => $this->unit->code,
            'parent_id' => $this->unit->parent_id,
            'is_active' => (bool) $this->unit->is_active,
            'updated_at' => $this->unit->updated_at?->toISOString(),
        ];
    }
}
