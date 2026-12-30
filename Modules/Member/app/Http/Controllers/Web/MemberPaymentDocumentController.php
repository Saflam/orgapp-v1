<?php

namespace Modules\Member\Http\Controllers\Web;

use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\Organization\CurrentOrganization;
use App\Support\Mail\EmailDeliveryPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Data\AuthorizationContext;
use Modules\Core\Services\AuthorizationService;
use Modules\Member\Models\Member;
use Modules\Member\Models\MemberPayment;
use Modules\Member\Models\MemberPaymentObligation;

class MemberPaymentDocumentController extends Controller
{
    public function statement(int $member, CurrentOrganization $currentOrganization, AuthorizationService $authorization)
    {
        [$organization, $memberRecord] = $this->authorizedMember($member, $currentOrganization, $authorization, 'membership.payment.view');
        $obligations = MemberPaymentObligation::query()
            ->where('organization_id', $organization->id)
            ->where('member_id', $memberRecord->id)
            ->whereIn('status', ['pending', 'partially_paid', 'overdue'])
            ->with('discounts')
            ->orderBy('due_at')->get()
            ->filter(fn ($row) => (float) $row->payable_amount > (float) $row->paid_amount)
            ->values();

        abort_if($obligations->isEmpty(), 404, 'There are no outstanding obligations for this member.');
        $document = $this->statementData($organization, $memberRecord, $obligations);

        return Pdf::loadView('member::documents.payment-statement', $document)
            ->setPaper('a4')->stream('membership-payment-statement-' . $memberRecord->id . '.pdf');
    }

    public function sendStatement(int $member, Request $request, CurrentOrganization $currentOrganization, AuthorizationService $authorization, EmailDeliveryPolicy $emailDeliveryPolicy): RedirectResponse
    {
        [$organization, $memberRecord] = $this->authorizedMember($member, $currentOrganization, $authorization, 'membership.payment.receive');
        $obligations = MemberPaymentObligation::query()
            ->where('organization_id', $organization->id)->where('member_id', $memberRecord->id)
            ->whereIn('status', ['pending', 'partially_paid', 'overdue'])->with('discounts')->orderBy('due_at')->get()
            ->filter(fn ($row) => (float) $row->payable_amount > (float) $row->paid_amount)->values();
        abort_if($obligations->isEmpty(), 404, 'There are no outstanding obligations for this member.');
        $recipient = $memberRecord->user?->email;
        abort_unless($recipient, 422, 'The member does not have an email address.');
        if (! $emailDeliveryPolicy->allows($recipient)) {
            $emailDeliveryPolicy->logSuppressed($recipient, 'membership-payment-statement');
            return back()->with('status', 'Payment statement email suppressed by the current email testing policy.');
        }

        $document = $this->statementData($organization, $memberRecord, $obligations);
        $pdf = Pdf::loadView('member::documents.payment-statement', $document)->setPaper('a4')->output();
        Mail::send('member::emails.payment-document', ['document' => $document, 'heading' => 'Your membership payment statement', 'intro' => 'Please find your current membership payment statement attached.'], function ($message) use ($recipient, $pdf, $memberRecord): void {
            $message->to($recipient)->subject('Membership payment statement')
                ->attachData($pdf, 'membership-payment-statement-' . $memberRecord->id . '.pdf', ['mime' => 'application/pdf']);
        });

        return back()->with('status', 'Payment statement emailed to ' . $recipient . '.');
    }

    public function receipt(int $member, int $payment, CurrentOrganization $currentOrganization, AuthorizationService $authorization)
    {
        [$organization, $memberRecord] = $this->authorizedMember($member, $currentOrganization, $authorization, 'membership.payment.view');
        $paymentRecord = $this->paymentForMember($organization->id, $memberRecord->id, $payment);
        $document = $this->receiptData($organization, $memberRecord, $paymentRecord);

        return Pdf::loadView('member::documents.payment-receipt', $document)
            ->setPaper('a4')->stream('receipt-' . $paymentRecord->receipt_number . '.pdf');
    }

    public function emailReceipt(int $member, int $payment, CurrentOrganization $currentOrganization, AuthorizationService $authorization, EmailDeliveryPolicy $emailDeliveryPolicy): RedirectResponse
    {
        [$organization, $memberRecord] = $this->authorizedMember($member, $currentOrganization, $authorization, 'membership.payment.receive');
        $paymentRecord = $this->paymentForMember($organization->id, $memberRecord->id, $payment);
        $recipient = $memberRecord->user?->email;
        abort_unless($recipient, 422, 'The member does not have an email address.');
        if (! $emailDeliveryPolicy->allows($recipient)) {
            $emailDeliveryPolicy->logSuppressed($recipient, 'membership-payment-receipt');
            return back()->with('status', 'Payment receipt email suppressed by the current email testing policy.');
        }
        $document = $this->receiptData($organization, $memberRecord, $paymentRecord);
        $pdf = Pdf::loadView('member::documents.payment-receipt', $document)->setPaper('a4')->output();

        Mail::send('member::emails.payment-document', ['document' => $document, 'heading' => 'Your membership payment receipt', 'intro' => 'Thank you. Your payment has been recorded. Your receipt is attached for your records.'], function ($message) use ($recipient, $pdf, $paymentRecord): void {
            $message->to($recipient)->subject('Payment receipt ' . $paymentRecord->receipt_number)
                ->attachData($pdf, 'receipt-' . $paymentRecord->receipt_number . '.pdf', ['mime' => 'application/pdf']);
        });

        return back()->with('status', 'Receipt emailed to ' . $recipient . '.');
    }

    private function authorizedMember(int $memberId, CurrentOrganization $currentOrganization, AuthorizationService $authorization, string $permission): array
    {
        $organization = $currentOrganization->get();
        $member = Member::query()->where('organization_id', $organization->id)->with('user')->findOrFail($memberId);
        $organizationContext = new AuthorizationContext((int) $organization->id);
        $unitContext = $member->unit_id !== null
            ? new AuthorizationContext((int) $organization->id, (int) $member->unit_id)
            : null;
        $allowed = $authorization->can(auth()->user(), $permission, $organizationContext)
            || ($unitContext !== null && $authorization->can(auth()->user(), $permission, $unitContext));
        abort_unless($allowed, 403);
        return [$organization, $member];
    }

    private function paymentForMember(int $organizationId, int $memberId, int $paymentId): MemberPayment
    {
        return MemberPayment::query()->where('organization_id', $organizationId)->where('member_id', $memberId)
            ->with(['lines.obligation', 'receivedBy'])->findOrFail($paymentId);
    }

    private function statementData($organization, Member $member, $obligations): array
    {
        $gross = $obligations->sum(fn ($row) => (float) $row->amount);
        $discount = $obligations->sum(fn ($row) => (float) $row->discount_amount);
        $net = $obligations->sum(fn ($row) => (float) $row->payable_amount);
        $paid = $obligations->sum(fn ($row) => (float) $row->paid_amount);
        return ['organization' => $organization, 'member' => $member, 'title' => 'Membership Payment Statement', 'number' => 'MPS-' . $member->id . '-' . now()->format('Ymd'), 'issued_at' => now(), 'lines' => $obligations->map(fn ($row) => ['title' => $row->item_title, 'due_at' => $row->due_at, 'rate' => (float) $row->amount, 'discount' => (float) $row->discount_amount, 'net' => (float) $row->payable_amount, 'paid' => (float) $row->paid_amount, 'balance' => max(0, (float) $row->payable_amount - (float) $row->paid_amount), 'currency' => $row->currency])->all(), 'currency' => $obligations->first()->currency, 'gross' => $gross, 'discount' => $discount, 'net' => $net, 'paid' => $paid, 'balance' => max(0, $net - $paid)];
    }

    private function receiptData($organization, Member $member, MemberPayment $payment): array
    {
        $lines = $payment->lines->map(function ($line) use ($payment): array {
            $obligation = $line->obligation;
            $net = (float) $line->amount;
            $discount = (float) ($obligation?->discount_amount ?? 0);
            $payable = (float) ($obligation?->payable_amount ?? 0);
            $discountShare = $payable > 0 ? round($net * ($discount / $payable), 2) : 0;
            return ['title' => $obligation?->item_title ?? 'Membership payment', 'rate' => $net + $discountShare, 'discount' => $discountShare, 'net' => $net, 'currency' => $payment->currency];
        })->all();
        return ['organization' => $organization, 'member' => $member, 'title' => 'Payment Receipt', 'number' => $payment->receipt_number, 'issued_at' => $payment->received_at, 'lines' => $lines, 'currency' => $payment->currency, 'gross' => array_sum(array_column($lines, 'rate')), 'discount' => array_sum(array_column($lines, 'discount')), 'net' => (float) $payment->total_amount, 'paid' => (float) $payment->total_amount, 'balance' => null, 'payment' => $payment];
    }
}
