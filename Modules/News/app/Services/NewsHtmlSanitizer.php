<?php

namespace Modules\News\Services;

use Stevebauman\Purify\Facades\Purify;

class NewsHtmlSanitizer
{
    /**
     * Sanitize rich-text HTML using the dedicated UTF-8 News profile.
     */
    public function sanitize(string $html): string
    {
        return Purify::config('news')->clean($html);
    }
}
