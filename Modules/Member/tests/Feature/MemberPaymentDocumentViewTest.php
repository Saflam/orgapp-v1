<?php

namespace Modules\Member\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class MemberPaymentDocumentViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_payment_statement_pdf_and_email_show_the_same_itemized_amounts(): void
    {
        $organization = (object) ['name' => 'Saradhi Association'];
        $member = (object) ['user' => (object) ['name' => 'Test Member'], 'display_membership_number' => 'MID-001'];
        $document = [
            'organization' => $organization,
            'member' => $member,
            'title' => 'Membership Payment Statement',
            'number' => 'MPS-001',
            'issued_at' => Carbon::parse('2026-12-15'),
            'lines' => [[
                'title' => 'Annual Subscription', 'due_at' => Carbon::parse('2026-12-01'),
                'rate' => 100, 'discount' => 10, 'net' => 90, 'paid' => 20,
                'balance' => 70, 'currency' => 'KWD',
            ]],
            'currency' => 'KWD', 'gross' => 100, 'discount' => 10,
            'net' => 90, 'paid' => 20, 'balance' => 70,
        ];

        $pdfHtml = view('member::documents.payment-statement', $document)->render();
        $emailHtml = view('member::emails.payment-document', [
            'document' => $document,
            'heading' => 'Your membership payment statement',
            'intro' => 'Please review the attached statement.',
        ])->render();

        foreach (['Annual Subscription', 'KWD 100.00', 'KWD 10.00', 'KWD 90.00', 'KWD 70.00'] as $expected) {
            $this->assertStringContainsString($expected, $pdfHtml);
            $this->assertStringContainsString($expected, $emailHtml);
        }
        $this->assertStringContainsString('Net rate', $pdfHtml);
        $this->assertStringContainsString('Net rate', $emailHtml);
        $this->assertStringNotContainsString('<th class="right">Paid</th>', $pdfHtml);
        $this->assertStringNotContainsString('<th align="right">Paid</th>', $emailHtml);
    }

    public function test_payment_receipt_pdf_and_email_show_receipt_number_and_amount_received(): void
    {
        $organization = (object) ['name' => 'Saradhi Association'];
        $member = (object) ['user' => (object) ['name' => 'Test Member'], 'display_membership_number' => 'MID-001'];
        $payment = (object) ['payment_method' => 'bank_transfer', 'reference' => 'TXN-001', 'receivedBy' => (object) ['name' => 'Treasurer']];
        $document = [
            'organization' => $organization, 'member' => $member,
            'title' => 'Payment Receipt', 'number' => 'RCPT-001',
            'issued_at' => Carbon::parse('2026-12-15 10:00:00'),
            'lines' => [[ 'title' => 'Annual Subscription', 'rate' => 100, 'discount' => 10, 'net' => 90, 'currency' => 'KWD' ]],
            'currency' => 'KWD', 'gross' => 100, 'discount' => 10,
            'net' => 90, 'paid' => 90, 'balance' => null, 'payment' => $payment,
        ];

        $pdfHtml = view('member::documents.payment-receipt', $document)->render();
        $emailHtml = view('member::emails.payment-document', [
            'document' => $document,
            'heading' => 'Your membership payment receipt',
            'intro' => 'Your payment has been recorded.',
        ])->render();

        foreach (['RCPT-001', 'Annual Subscription', 'KWD 100.00', 'KWD 10.00', 'KWD 90.00'] as $expected) {
            $this->assertStringContainsString($expected, $pdfHtml);
            $this->assertStringContainsString($expected, $emailHtml);
        }
    }
}
