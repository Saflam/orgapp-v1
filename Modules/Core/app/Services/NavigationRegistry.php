<?php

namespace Modules\Core\Services;

/**
 * Collects organization navigation definitions contributed by individual modules.
 */
class NavigationRegistry
{
    /** @var array<string, array<int, array<string, mixed>>> */
    private array $items = [];

    /**
     * @param array<int, array{label:string,route:string,permissions:array<int,string>,group?:string,group_order?:int,icon?:string}> $items
     */
    public function register(string $module, array $items): void
    {
        $this->items[$module] = $items;
    }

    /** @return array<string, array<int, array<string, mixed>>> */
    public function all(): array
    {
        return $this->items;
    }
}
