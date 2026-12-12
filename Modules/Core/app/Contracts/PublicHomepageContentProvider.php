<?php

namespace Modules\Core\Contracts;

use Modules\Core\Models\Organization;

interface PublicHomepageContentProvider
{
    /** Return null when this provider has no public content for the organization. */
    public function provide(Organization $organization): ?array;
}
