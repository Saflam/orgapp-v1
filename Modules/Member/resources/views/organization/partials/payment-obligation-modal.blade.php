<div class="space-y-5">
    @php
        $gross = (float) $record->amount;
        $discount = (float) $record->discount_amount;
        $net = (float) $record->payable_amount;
        $paid = (float) $record->paid_amount;
    @endphp
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><p class="font-semibold text-slate-900">{{ $record->member?->user?->name ?? 'Member' }}</p><p class="text-xs text-slate-500">{{ $record->member?->display_membership_number ?? '—' }} · {{ $record->member?->unit?->name ?? 'No unit' }}</p></div>
        <div class="text-right"><p class="text-xs uppercase text-slate-500">Due date</p><p class="font-semibold">{{ $record->due_at?->format('d M Y') ?? '—' }}</p></div>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
            <thead class="border-b border-slate-200 text-left text-xs uppercase text-slate-500"><tr><th class="py-3 pr-4">Payment item</th><th class="py-3 px-3 text-right">Rate</th><th class="py-3 px-3 text-right">Discount</th><th class="py-3 pl-3 text-right">Net rate</th></tr></thead>
            <tbody><tr class="border-b border-slate-100"><td class="py-3 pr-4 font-medium">{{ $record->item_title }}</td><td class="px-3 py-3 text-right">{{ $record->currency }} {{ number_format($gross, 2) }}</td><td class="px-3 py-3 text-right">{{ $record->currency }} {{ number_format($discount, 2) }}</td><td class="py-3 pl-3 text-right font-semibold">{{ $record->currency }} {{ number_format($net, 2) }}</td></tr>
            <tr class="font-bold"><td class="py-3 pr-4">Total</td><td class="px-3 py-3 text-right">{{ $record->currency }} {{ number_format($gross, 2) }}</td><td class="px-3 py-3 text-right">{{ $record->currency }} {{ number_format($discount, 2) }}</td><td class="py-3 pl-3 text-right">{{ $record->currency }} {{ number_format($net, 2) }}</td></tr></tbody>
        </table>
    </div>
    <div class="ml-auto max-w-sm space-y-3 border-t border-slate-200 pt-4 text-sm">
        <div class="flex justify-between"><span>Total amount</span><strong>{{ $record->currency }} {{ number_format($gross, 2) }}</strong></div>
        <div class="flex justify-between"><span>Total discount</span><strong>{{ $record->currency }} {{ number_format($discount, 2) }}</strong></div>
        <div class="flex justify-between"><span>Net payable</span><strong>{{ $record->currency }} {{ number_format($net, 2) }}</strong></div>
        <div class="flex justify-between"><span>Already paid</span><strong>{{ $record->currency }} {{ number_format($paid, 2) }}</strong></div>
        <div class="flex justify-between border-t border-slate-200 pt-3 text-base font-bold"><span>Outstanding balance</span><span class="text-emerald-800">{{ $record->currency }} {{ number_format($balance, 2) }}</span></div>
    </div>
    @if($balance > 0)
        <form method="POST" action="{{ route('member.payments.collect', $record->member_id) }}" class="space-y-3 border-t border-slate-200 pt-4">
            @csrf
            <input type="hidden" name="obligation_ids[]" value="{{ $record->id }}">
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="text-sm"><span class="mb-1 block font-medium">Payment method</span><select name="payment_method" required class="w-full rounded-lg border-slate-300 text-sm"><option value="">Select method</option><option value="cash">Cash</option><option value="bank_transfer">Bank transfer</option><option value="card">Card</option><option value="cheque">Cheque</option><option value="online">Online</option><option value="other">Other</option></select></label>
                <label class="text-sm"><span class="mb-1 block font-medium">Transaction reference (optional)</span><input name="reference" maxlength="150" class="w-full rounded-lg border-slate-300 text-sm"></label>
            </div>
            <button type="submit" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white" onclick="return confirm('Record payment for this obligation?')">Record payment</button>
        </form>
    @else
        <p class="rounded-lg bg-emerald-50 p-3 text-sm font-medium text-emerald-800">This obligation has been fully paid.</p>
    @endif
</div>
