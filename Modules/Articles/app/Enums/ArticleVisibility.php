<?php

namespace Modules\Articles\Enums;

enum ArticleVisibility: string
{
    case PUBLIC = 'public';
    case RESTRICTED = 'restricted';
}
