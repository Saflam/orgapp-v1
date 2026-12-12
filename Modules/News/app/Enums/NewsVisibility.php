<?php

namespace Modules\News\Enums;

enum NewsVisibility: string
{
    case PUBLIC = 'public';
    case RESTRICTED = 'restricted';
}
