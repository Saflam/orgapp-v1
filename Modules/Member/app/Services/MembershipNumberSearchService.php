<?php

namespace Modules\Member\Services;

use Illuminate\Database\Eloquent\Builder;

/** Applies consistent membership-number and member identity search rules. */
class MembershipNumberSearchService
{
    public function matches(?string $membershipNumber, string $term): bool
    {
        $membershipNumber = trim((string) $membershipNumber);
        $term = trim($term);

        if ($membershipNumber === '' || $term === '') {
            return false;
        }

        if (preg_match('/^[0-9][0-9,]*$/', $term) === 1) {
            $digits = str_replace(',', '', $term);
            $suffix = str_contains($membershipNumber, '-')
                ? substr($membershipNumber, strrpos($membershipNumber, '-') + 1)
                : $membershipNumber;
            $suffix = str_replace(',', '', $suffix);
            $sequence = strlen($digits) <= 4
                ? str_pad($digits, 4, '0', STR_PAD_LEFT)
                : $digits;

            return $suffix === $digits || $suffix === $sequence;
        }

        return str_contains(mb_strtolower($membershipNumber), mb_strtolower($term));
    }

    public function apply(Builder $query, string $term, string $column = 'membership_number'): void
    {
        $term = trim($term);

        if (preg_match('/^[0-9][0-9,]*$/', $term) === 1) {
            $digits = str_replace(',', '', $term);
            $sequence = strlen($digits) <= 4
                ? str_pad($digits, 4, '0', STR_PAD_LEFT)
                : $digits;

            $query->where(function (Builder $numbers) use ($digits, $sequence, $column): void {
                $numbers->where($column, $digits)
                    ->orWhere($column, 'like', '%-'.$digits);

                if ($sequence !== $digits) {
                    $numbers->orWhere($column, 'like', '%-'.$sequence);
                }
            });

            return;
        }

        if (preg_match('/^[A-Za-z]{2,}-[0-9,]+$/', $term) === 1) {
            $query->whereRaw('LOWER('.$column.') = ?', [mb_strtolower($term)]);

            return;
        }

        $pattern = '%'.mb_strtolower($term).'%';
        $query->whereRaw('LOWER('.$column.') LIKE ?', [$pattern]);
    }
}
