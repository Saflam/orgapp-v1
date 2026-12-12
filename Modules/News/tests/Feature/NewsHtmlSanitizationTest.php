<?php

namespace Modules\News\Tests\Feature;

use Modules\News\Models\News;
use Modules\News\Services\NewsHtmlSanitizer;
use Tests\TestCase;

class NewsHtmlSanitizationTest extends TestCase
{
    public function test_news_sanitizer_preserves_malayalam_and_english_unicode_text(): void
    {
        $html = '<p>കേരളത്തിലെ വാർത്തകൾ — News from Kerala</p>';

        $clean = app(NewsHtmlSanitizer::class)->sanitize($html);

        $this->assertStringContainsString('കേരളത്തിലെ വാർത്തകൾ', $clean);
        $this->assertStringContainsString('News from Kerala', $clean);
    }

    public function test_news_sanitizer_preserves_permitted_rich_text_formatting(): void
    {
        $html = '<h2>പ്രധാന വാർത്ത</h2><p><strong>Important</strong> <em>update</em></p>'
            . '<ul><li>ഒന്നാമത്</li><li>Second</li></ul>'
            . '<blockquote>വാർത്താ കുറിപ്പ്</blockquote>'
            . '<a href="https://example.com" title="Read more">കൂടുതൽ വായിക്കുക</a>';

        $clean = app(NewsHtmlSanitizer::class)->sanitize($html);

        $this->assertStringContainsString('<h2>', $clean);
        $this->assertStringContainsString('<strong>', $clean);
        $this->assertStringContainsString('<em>', $clean);
        $this->assertStringContainsString('<ul>', $clean);
        $this->assertStringContainsString('<blockquote>', $clean);
        $this->assertStringContainsString('കൂടുതൽ വായിക്കുക', $clean);
        $this->assertStringContainsString('https://example.com', $clean);
    }

    public function test_news_sanitizer_removes_scripts_event_handlers_and_unsafe_urls(): void
    {
        $html = '<p onclick="alert(1)">സുരക്ഷിതം</p>'
            . '<script>alert("xss")</script>'
            . '<a href="javascript:alert(1)">അപകടകരമായ ലിങ്ക്</a>'
            . '<img src="x" onerror="alert(1)">'
            . '<iframe src="https://example.com"></iframe>';

        $clean = app(NewsHtmlSanitizer::class)->sanitize($html);

        $this->assertStringContainsString('സുരക്ഷിതം', $clean);
        $this->assertStringNotContainsString('<script', strtolower($clean));
        $this->assertStringNotContainsString('onclick', strtolower($clean));
        $this->assertStringNotContainsString('onerror', strtolower($clean));
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
        $this->assertStringNotContainsString('<img', strtolower($clean));
        $this->assertStringNotContainsString('<iframe', strtolower($clean));
    }

    public function test_news_model_sanitizes_content_when_assigned(): void
    {
        $news = new News();
        $news->content_html = '<p>കേരളം</p><script>alert(1)</script>';

        $this->assertStringContainsString('കേരളം', $news->getAttributes()['content_html']);
        $this->assertStringNotContainsString('<script', strtolower($news->getAttributes()['content_html']));
    }

    public function test_news_model_sanitizes_legacy_content_when_read(): void
    {
        $news = new News();
        $news->setRawAttributes([
            'content_html' => '<p>പഴയ വാർത്ത</p><script>alert(1)</script>',
        ]);

        $content = $news->content_html;

        $this->assertStringContainsString('പഴയ വാർത്ത', $content);
        $this->assertStringNotContainsString('<script', strtolower($content));
    }
}
