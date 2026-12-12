<?php

namespace Modules\Articles\Contracts;

use Carbon\CarbonInterface;
use Modules\Core\Models\Organization;

interface ArticleAudienceProvider
{
    public function providerKey(): string;

    public function requiredModule(): ?string;

    /** @return array<int, string> */
    public function audienceTypes(): array;

    public function validateTarget(
        Organization $organization,
        string $audienceType,
        ?int $audienceId,
    ): void;

    /** @return array<int, int> User IDs eligible at the publication instant. */
    public function eligibleUserIds(
        Organization $organization,
        string $audienceType,
        ?int $audienceId,
        CarbonInterface $publishedAt,
    ): array;
}
