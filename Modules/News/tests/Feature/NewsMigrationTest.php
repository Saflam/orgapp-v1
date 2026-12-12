<?php

namespace Modules\News\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NewsMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_news_module_tables_are_created(): void
    {
        foreach ([
            'news',
            'news_categories',
            'news_category_pivot',
            'news_audiences',
            'news_audience_snapshots',
            'news_revisions',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected [{$table}] table to exist.");
        }
    }
}
