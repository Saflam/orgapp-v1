<?php

namespace Modules\Banners\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BannersMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_banners_module_tables_and_link_fields_are_created(): void
    {
        foreach ([
            'banners',
            'banner_categories',
            'banner_category_pivot',
            'banner_audiences',
            'banner_audience_snapshots',
            'banner_revisions',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected [{$table}] table to exist.");
        }

        $this->assertTrue(Schema::hasColumns('banners', [
            'title', 'summary', 'link_type', 'link_url', 'status', 'visibility',
        ]));
        $this->assertFalse(Schema::hasColumn('banners', 'content_html'));
        $this->assertFalse(Schema::hasColumn('banners', 'publishing_location'));
    }
}
