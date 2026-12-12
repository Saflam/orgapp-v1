<?php

namespace Modules\Articles\Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Modules\Articles\Http\Requests\StoreArticleRequest;
use Tests\TestCase;

class ArticleRequestValidationTest extends TestCase
{
    public function test_malayalam_title_and_english_search_title_are_accepted(): void
    {
        $validator = Validator::make([
            'title' => 'കേരളത്തിലെ വാർത്തകൾ',
            'title_english' => 'News from Kerala',
            'content_html' => '<p>Article content</p>',
            'visibility' => 'public',
        ], (new StoreArticleRequest())->rules());

        $this->assertTrue($validator->passes(), $validator->errors()->toJson());
    }

    public function test_english_search_title_is_required(): void
    {
        $validator = Validator::make([
            'title' => 'കേരളത്തിലെ വാർത്തകൾ',
            'content_html' => '<p>Article content</p>',
            'visibility' => 'public',
        ], (new StoreArticleRequest())->rules());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey('title_english', $validator->errors()->toArray());
    }
}
