<?php

namespace Modules\Articles\Services;

use Stevebauman\Purify\Facades\Purify;

class ArticleHtmlSanitizer
{
    /**
     * Sanitize rich-text HTML using the dedicated UTF-8 Article profile.
     */
    public function sanitize(string $html): string
    {
        return Purify::config('articles')->clean($html);
    }
}
