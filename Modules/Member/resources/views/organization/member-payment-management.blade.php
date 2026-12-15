@component('core::layouts.organization-admin', ['layoutOrganization' => $organization])
<div class="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Membership payments</h1>
            <p class="mt-1 text-sm text-slate-600">Review outstanding dues, record collections, and access payment receipts within your authorized organization and unit scope.</p>
        </div>
        <a href="{{ route('member.directory') }}" class="inline-flex items-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Member directory</a>
    </div>

    @if(session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800" role="status">{{ session('status') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
            <p class="font-semibold">Please review the following:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="GET" action="{{ route('member.payments.index') }}" class="flex flex-wrap gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
        <label class="min-w-[16rem] flex-1">
            <span class="mb-1 block text-sm font-medium text-slate-700">Search member, MID, payment category or receipt</span>
            <input name="search" value="{{ $search }}" class="w-full rounded-lg border-slate-300 text-sm shadow-sm focus:border-emerald-600 focus:ring-emerald-600" placeholder="Name, MID, category, receipt number">
        </label>
        <div class="flex items-end gap-2">
            <button class="rounded-lg bg-emerald-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">Search</button>
            <a href="{{ route('member.payments.index') }}" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Clear</a>
        </div>
    </form>

    <section class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Member payments</h2>
                <p class="text-sm text-slate-500">Browse dues by payment status. Results are loaded 25 at a time.</p>
            </div>
            <span class="text-sm text-slate-500">{{ number_format($tab === 'history' ? $paymentsHistory->total() : $obligations->total()) }} records</span>
        </div>
        <nav class="flex flex-wrap gap-2 border-b border-slate-200" aria-label="Payment status">
            @foreach(['outstanding' => 'All outstanding payments', 'grace' => 'All in grace period', 'history' => 'Payment History'] as $key => $label)
                <a href="{{ route('member.payments.index', array_filter(['tab' => $key, 'search' => $search ?: null])) }}"
                   class="rounded-t-lg border px-4 py-2 text-sm font-semibold {{ $tab === $key ? 'border-emerald-700 bg-emerald-50 text-emerald-800' : 'border-transparent text-slate-600 hover:bg-slate-50' }}">
                    {{ $label }} <span class="ml-1 rounded-full bg-white px-2 py-0.5 text-xs">{{ number_format($tabCounts[$key] ?? 0) }}</span>
                </a>
            @endforeach
        </nav>
        @if($tab !== 'history')
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Member</th><th class="px-4 py-3">MID / Unit</th><th class="px-4 py-3">Payment item</th><th class="px-4 py-3">Due date</th><th class="px-4 py-3 text-right">Balance</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-center">Action</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @forelse($obligations as $obligation)
                    @php
                        $member = $obligation->member;
                        $balance = max(0, (float) $obligation->payable_amount - (float) $obligation->paid_amount);
                        $isGrace = $obligation->due_at && $obligation->due_at->lt(today()) && $obligation->paymentItem?->grace_period_days !== null && $obligation->due_at->copy()->addDays((int) $obligation->paymentItem->grace_period_days)->gte(today());
                    @endphp
                    <tr>
                        <td class="px-4 py-3 font-medium text-slate-900">{{ $member?->user?->name ?? 'Member' }}</td>
                        <td class="px-4 py-3 text-slate-600"><div>{{ $member?->display_membership_number ?? '—' }}</div><div class="text-xs">{{ $member?->unit?->name ?? 'No unit' }}</div></td>
                        <td class="px-4 py-3">{{ $obligation->item_title }}</td>
                        <td class="px-4 py-3 whitespace-nowrap">{{ $obligation->due_at?->format('d M Y') ?? '—' }}</td>
                        <td class="px-4 py-3 text-right font-semibold whitespace-nowrap">{{ $obligation->currency }} {{ number_format($balance, 2) }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $isGrace ? 'bg-amber-50 text-amber-800' : ($obligation->due_at && $obligation->due_at->lt(today()) ? 'bg-red-50 text-red-800' : 'bg-amber-50 text-amber-800') }}">{{ $isGrace ? 'In grace period' : ($obligation->due_at && $obligation->due_at->lt(today()) ? 'Overdue' : 'Outstanding') }}</span></td>
                        <td class="px-4 py-3 text-center"><button type="button" onclick="openPaymentObligation({{ $obligation->id }})" class="inline-flex items-center gap-1 rounded-lg border border-emerald-700 px-3 py-1.5 text-xs font-semibold text-emerald-800 hover:bg-emerald-50"><span aria-hidden="true">↗</span> View</button></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">No payments found in this tab.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-500">Showing {{ $obligations->firstItem() ?? 0 }}–{{ $obligations->lastItem() ?? 0 }} of {{ number_format($obligations->total()) }}</p>
            {{ $obligations->onEachSide(1)->links() }}
        </div>
    </section>

    <div id="payment-obligation-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4" role="dialog" aria-modal="true" aria-labelledby="payment-obligation-modal-title">
        <div class="max-h-[90vh] w-full max-w-3xl overflow-y-auto rounded-xl bg-white shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                <h3 id="payment-obligation-modal-title" class="font-bold text-slate-900">Payment details</h3>
                <button type="button" onclick="closePaymentObligation()" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100" aria-label="Close">✕</button>
            </div>
            <div id="payment-obligation-modal-content" class="p-5"><p class="text-sm text-slate-500">Loading payment details…</p></div>
        </div>
    </div>
    <script>
        async function openPaymentObligation(id) {
            const modal = document.getElementById('payment-obligation-modal');
            const content = document.getElementById('payment-obligation-modal-content');
            modal.classList.remove('hidden'); modal.classList.add('flex');
            content.innerHTML = '<p class="text-sm text-slate-500">Loading payment details…</p>';
            try {
                const response = await fetch(@json(url('/organization/member-payments/obligations')) + '/' + id + '/modal', {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html'}});
                if (!response.ok) throw new Error('Unable to load this payment. Please refresh and try again.');
                content.innerHTML = await response.text();
            } catch (error) { content.innerHTML = '<p class="text-sm text-red-700"></p>'; content.querySelector('p').textContent = error.message; }
        }
        function closePaymentObligation() {
            const modal = document.getElementById('payment-obligation-modal');
            modal.classList.add('hidden'); modal.classList.remove('flex');
        }
        document.getElementById('payment-obligation-modal')?.addEventListener('click', function (event) { if (event.target === this) closePaymentObligation(); });
    </script>
        @else
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Received</th><th class="px-4 py-3">Member</th><th class="px-4 py-3">Receipt number</th><th class="px-4 py-3">Method / reference</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Collected by</th><th class="px-4 py-3">Items</th><th class="px-4 py-3">Receipt actions</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($paymentsHistory as $payment)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $payment->received_at?->format('d M Y, h:i A') ?? '—' }}</td>
                            <td class="px-4 py-3"><div class="font-medium text-slate-800">{{ $payment->member?->user?->name ?? 'Member' }}</div><div class="text-xs text-slate-500">{{ $payment->member?->display_membership_number ?? 'No MID' }}</div></td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-700">{{ $payment->receipt_number }}</td>
                            <td class="px-4 py-3"><div>{{ str($payment->payment_method ?? '—')->replace('_', ' ')->title() }}</div><div class="text-xs text-slate-500">{{ $payment->reference ?: 'No reference' }}</div></td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold tabular-nums">{{ $payment->currency }} {{ number_format((float) $payment->total_amount, 2) }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $payment->receivedBy?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $payment->lines->map(fn ($line) => $line->obligation?->item_title)->filter()->unique()->implode(', ') ?: '—' }}</td>
                            <td class="px-4 py-3"><div class="flex items-center gap-2">
                                <a target="_blank" href="{{ route('member.profile.payment-receipt', [$payment->member_id, $payment->id]) }}" title="Download receipt" aria-label="Download receipt" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-300 text-slate-700 hover:bg-slate-50"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v3h16v-3"/></svg></a>
                                <form method="POST" action="{{ route('member.profile.payment-receipt.email', [$payment->member_id, $payment->id]) }}">@csrf<button title="Email receipt" aria-label="Email receipt" class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-emerald-700 text-emerald-800 hover:bg-emerald-50"><svg viewBox="0 0 24 24" class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></button></form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-8 text-center text-slate-500">No payment records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs text-slate-500">Showing {{ $paymentsHistory->firstItem() ?? 0 }}–{{ $paymentsHistory->lastItem() ?? 0 }} of {{ number_format($paymentsHistory->total()) }}</p>
            {{ $paymentsHistory->onEachSide(1)->links() }}
        </div>
        @endif
    </section>
</div>
@endcomponent
