<div class="space-y-8">
    <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        <p class="text-xs font-bold uppercase tracking-widest text-blue-600">Organization administration</p>
        <h1 class="mt-2 text-2xl font-semibold text-slate-900">{{ $organization->name }}</h1>
        <p class="mt-2 text-sm text-slate-500">Open the organization areas available to your account.</p>
    </section>

    <section class="space-y-4">
        <h2 class="text-lg font-semibold text-slate-900">Available management areas</h2>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($navigationItems as $item)
                <a href="{{ route($item['route']) }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition hover:border-blue-300 hover:shadow-md">
                    <span class="text-xl" aria-hidden="true">{{ $item['icon'] ?: '▦' }}</span>
                    <h3 class="mt-2 font-semibold text-slate-900">{{ $item['label'] }}</h3>
                    <p class="mt-2 text-sm text-slate-500">Open {{ $item['label'] }}</p>
                </a>
            @empty
                <p class="text-sm text-slate-500">You have organization access, but no management pages are currently registered for your assigned permissions.</p>
            @endforelse
        </div>
    </section>
</div>
