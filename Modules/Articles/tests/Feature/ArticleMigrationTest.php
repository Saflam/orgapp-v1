<?php

namespace Modules\Articles\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ArticleMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_module_tables_are_created(): void
    {
        foreach ([
            'articles',
            'article_categories',
            'article_category_pivot',
            'article_audiences',
            'article_audience_snapshots',
            'article_revisions',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Expected [{$table}] table to exist.");
        }

        $this->assertTrue(Schema::hasColumn('articles', 'title'));
        $this->assertTrue(Schema::hasColumn('articles', 'title_english'));
        $this->assertTrue(Schema::hasColumn('articles', 'content_html'));
        $this->assertFalse(Schema::hasColumn('articles', 'publishing_location'));
    }
}
