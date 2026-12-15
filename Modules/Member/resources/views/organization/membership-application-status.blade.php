@extends('layouts.app')
@section('title', 'Membership application status — ' . $organization->name)
@section('content')
<div class="min-h-screen bg-stone-50">
    @include('organization.partials.header')
    <main class="mx-auto max-w-2xl px-5 py-12 sm:px-8">
        <section class="rounded-3xl border border-stone-200 bg-white p-6 shadow-sm sm:p-9">
            @if($application->status === \Modules\Member\Enums\MembershipApplicationStatus::REJECTED)
                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-red-50 text-red-700" aria-hidden="true">!</div>
                <h1 class="mt-5 text-2xl font-bold tracking-tight text-slate-950">Your membership application was rejected</h1>
                <p class="mt-3 text-sm leading-6 text-slate-600">The organization has reviewed your application and recorded the following reason.</p>
                <div class="mt-5 rounded-2xl border border-red-200 bg-red-50 p-4" role="status">
                    <h2 class="text-sm font-bold text-red-900">Rejection reason</h2>
                    <p class="mt-2 whitespace-pre-line text-sm leading-6 text-red-900">{{ filled($rejectionReason ?? null) ? $rejectionReason : 'No reason was provided. Please contact the organization for clarification.' }}</p>
                </div>
            @else
                <div class="flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-800">✓</div>
                <h1 class="mt-5 text-2xl font-bold tracking-tight text-slate-950">Your membership application is already on file</h1>
                <p class="mt-3 text-sm leading-6 text-slate-600">We have received your application. You do not need to submit another one. The organization will notify you when its status changes.</p>
            @endif
            <dl class="mt-6 grid gap-4 rounded-2xl bg-stone-50 p-4 sm:grid-cols-2"><div><dt class="text-xs text-slate-500">Application reference</dt><dd class="mt-1 font-semibold">#{{ $application->id }}</dd></div><div><dt class="text-xs text-slate-500">Current status</dt><dd class="mt-1 font-semibold">{{ str($application->status->value)->replace('_', ' ')->title() }}</dd></div></dl>
            @if(in_array($application->status, [
                \Modules\Member\Enums\MembershipApplicationStatus::PENDING_PAYMENT,
                \Modules\Member\Enums\MembershipApplicationStatus::PENDING_CONFIRMATION,
            ], true) && ($paymentQuote ?? collect())->isNotEmpty())
                <section class="mt-6 rounded-2xl border border-stone-200 p-4 sm:p-5">
                    <h2 class="text-base font-bold text-slate-950">Membership payment quote</h2>
                    <p class="mt-1 text-sm text-slate-600">
                        @if($application->status === \Modules\Member\Enums\MembershipApplicationStatus::PENDING_PAYMENT)
                            The following payment items are awaiting collection.
                        @else
                            Payment details recorded for this application.
                        @endif
                    </p>
                    @foreach(($paymentQuote ?? collect())->groupBy('currency') as $currency => $currencyObligations)
                        <div class="mt-4 overflow-x-auto">
                            <table class="w-full min-w-[34rem] text-left text-sm">
                                <thead class="border-b border-stone-200 text-xs text-slate-500">
                                    <tr>
                                        <th class="py-2 pr-3 font-semibold">Payment item</th>
                                        <th class="py-2 pr-3 text-right font-semibold">Rate</th>
                                        <th class="py-2 pr-3 text-right font-semibold">Discount</th>
                                        <th class="py-2 pr-3 text-right font-semibold">Payable</th>
                                        <th class="py-2 pr-3 text-right font-semibold">Paid</th>
                                        <th class="py-2 text-right font-semibold">Balance</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-stone-100">
                                    @foreach($currencyObligations as $obligation)
                                        <tr>
                                            <td class="py-3 pr-3">
                                                <div class="font-medium text-slate-900">{{ $obligation->item_title }}</div>
                                                <div class="text-xs text-slate-500">
                                                    Due {{ $obligation->due_at?->format('d M Y') ?? '—' }}
                                                    · {{ str($obligation->status->value)->replace('_', ' ')->title() }}
                                                </div>
                                            </td>
                                            <td class="py-3 pr-3 text-right tabular-nums">{{ number_format((float) $obligation->amount, 2) }} {{ $currency }}</td>
                                            <td class="py-3 pr-3 text-right tabular-nums">{{ number_format((float) $obligation->discount_amount, 2) }} {{ $currency }}</td>
                                            <td class="py-3 pr-3 text-right tabular-nums">{{ number_format((float) $obligation->payable_amount, 2) }} {{ $currency }}</td>
                                            <td class="py-3 pr-3 text-right tabular-nums">{{ number_format((float) $obligation->paid_amount, 2) }} {{ $currency }}</td>
                                            <td class="py-3 text-right font-semibold tabular-nums">{{ number_format(max(0, (float) $obligation->payable_amount - (float) $obligation->paid_amount), 2) }} {{ $currency }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot class="border-t border-stone-200 text-sm font-semibold text-slate-900">
                                    <tr>
                                        <td class="py-3 pr-3">Total ({{ $currency }})</td>
                                        <td class="py-3 pr-3 text-right">{{ number_format((float) $currencyObligations->sum('amount'), 2) }}</td>
                                        <td class="py-3 pr-3 text-right">{{ number_format((float) $currencyObligations->sum('discount_amount'), 2) }}</td>
                                        <td class="py-3 pr-3 text-right">{{ number_format((float) $currencyObligations->sum('payable_amount'), 2) }}</td>
                                        <td class="py-3 pr-3 text-right">{{ number_format((float) $currencyObligations->sum('paid_amount'), 2) }}</td>
                                        <td class="py-3 text-right">{{ number_format((float) $currencyObligations->sum(fn ($row) => max(0, (float) $row->payable_amount - (float) $row->paid_amount)), 2) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    @endforeach
                </section>
            @endif

            @if(($spouseRequest ?? null) && $spouseRequest->status === 'pending')
                <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <p class="text-sm font-semibold text-amber-950">Spouse request pending acceptance</p>
                    <p class="mt-1 text-sm text-amber-900">The selected member has not accepted your spouse request. No relationship has been created.</p>
                    <form method="post" action="{{ route('organization.member.spouse-requests.cancel', $spouseRequest->id) }}" class="mt-3" onsubmit="return confirm('Cancel this spouse request?')">
                        @csrf
                        <button class="rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm font-semibold text-amber-950">Cancel spouse request</button>
                    </form>
                </div>
            @endif
            <div class="mt-7 flex flex-wrap gap-3">
                @if($application->status === \Modules\Member\Enums\MembershipApplicationStatus::REJECTED && ($canReapply ?? false))
                    <a href="{{ route('organization.membership.apply', ['reapply' => 1]) }}" class="inline-flex min-h-12 items-center rounded-full px-5 text-sm font-semibold text-white" style="background: {{ $primaryColor }}">Re-apply for membership</a>
                @endif
                <a href="{{ route('organization.home') }}" class="inline-flex min-h-12 items-center rounded-full border border-stone-300 px-5 text-sm font-semibold text-slate-700">Return to home</a>
            </div>
        </section>
    </main>
</div>
@endsection
