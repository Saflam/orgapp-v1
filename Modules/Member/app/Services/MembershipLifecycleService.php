<?php

namespace Modules\Member\Services;

use DomainException;
use Modules\Member\Enums\MembershipStatus;
use Modules\Member\Models\Membership;

class MembershipLifecycleService
{
    public function activate(Membership $membership): Membership
    {
        $this->ensureStatus(
            $membership,
            MembershipStatus::IN_REVIEW,
            MembershipStatus::ACTIVE
        );

        $membership->status = MembershipStatus::ACTIVE;
        $membership->status_reason = null;
        $membership->status_reason_code = null;
        $membership->save();

        return $membership->refresh();
    }

    public function markDormant(
        Membership $membership,
        ?string $reasonCode = null,
        ?string $reason = null,
    ): Membership {
        $this->ensureStatus(
            $membership,
            MembershipStatus::ACTIVE,
            MembershipStatus::DORMANT
        );

        $membership->status = MembershipStatus::DORMANT;
        $membership->status_reason_code = $reasonCode;
        $membership->status_reason = $reason;
        $membership->save();

        return $membership->refresh();
    }

    /**
     * Reactivate only memberships made Dormant by the payment-delinquency process.
     * Administrative, expiry, suspended, and cancelled states are never cleared by payment.
     */
    public function reactivateFromPaymentOverdue(Membership $membership): Membership
    {
        if (
            $membership->status !== MembershipStatus::DORMANT
            || $membership->status_reason_code !== 'payment_overdue'
        ) {
            throw new DomainException('Only a membership made Dormant because of overdue payments can be reactivated by payment.');
        }

        $membership->status = MembershipStatus::ACTIVE;
        $membership->status_reason = null;
        $membership->status_reason_code = null;
        $membership->save();

        return $membership->refresh();
    }

    public function expire(Membership $membership): Membership
    {
        $this->ensureStatus(
            $membership,
            MembershipStatus::DORMANT,
            MembershipStatus::EXPIRED
        );

        $membership->status = MembershipStatus::EXPIRED;
        $membership->status_reason_code = 'membership_expired';
        $membership->save();

        return $membership->refresh();
    }

    public function cancel(Membership $membership): Membership
    {
        $allowedStatuses = [
            MembershipStatus::ACTIVE,
            MembershipStatus::DORMANT,
        ];

        if (! in_array($membership->status, $allowedStatuses, true)) {
            throw new DomainException(
                "Membership cannot be cancelled from status [{$membership->status->value}]."
            );
        }

        $membership->status = MembershipStatus::CANCELLED;
        $membership->status_reason_code = 'manual';
        $membership->save();

        return $membership->refresh();
    }

    private function ensureStatus(
        Membership $membership,
        MembershipStatus $expected,
        MembershipStatus $new
    ): void {
        if ($membership->status !== $expected) {
            throw new DomainException(
                "Membership cannot transition from "
                . "[{$membership->status->value}] to "
                . "[{$new->value}]."
            );
        }
    }
}