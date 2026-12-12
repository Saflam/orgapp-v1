<!doctype html
@php
    $layoutUser = auth()->user();
    $brandingOrganization = $layoutOrganization ?? null;
    if (! $brandingOrganization && $layoutUser && ! $layoutUser->is_system_admin) {
        $currentOrganization = app(\App\Support\Organization\CurrentOrganization::class);
        $brandingOrganization = $currentOrganization->check() ? $currentOrganization->get() : null;
    }
    $organizationSettings = app(\Modules\Core\Services\OrganizationSettingsService::class);
    $organizationLogoPath = $brandingOrganization ? $organizationSettings->get($brandingOrganization, 'branding.logo') : null;
    $organizationFaviconPath = $brandingOrganization ? $organizationSettings->get($brandingOrganization, 'branding.favicon') : null;
    $organizationLogoUrl = is_string($organizationLogoPath) && $organizationLogoPath !== '' ? \Illuminate\Support\Facades\Storage::disk('public')->url($organizationLogoPath) : null;
    $organizationFaviconUrl = is_string($organizationFaviconPath) && $organizationFaviconPath !== '' ? \Illuminate\Support\Facades\Storage::disk('public')->url($organizationFaviconPath) : null;
    $organizationTheme = $brandingOrganization ? $organizationSettings->get($brandingOrganization, 'ui.theme', 'system') : 'light';
    if (! in_array($organizationTheme, ['light', 'dark', 'system'], true)) { $organizationTheme = 'system'; }

    // Temporary Saradhi organization palette. Organization-specific palette
    // configuration will replace this fallback when multi-tenant theming is added.
    $isSaradhiBranding = $brandingOrganization
        && strcasecmp(trim((string) $brandingOrganization->name), 'Saradhi') === 0;
    if (! $organizationLogoUrl && $isSaradhiBranding) {
        $organizationLogoUrl = asset('images/organizations/saradhi-logo.webp');
    }

    $organizationNavigationItems = [];
    $canAccessOrganizationDashboard = false;
    if ($layoutUser && ! $layoutUser->is_system_admin && $brandingOrganization) {
        $organizationNavigation = app(\Modules\Core\Services\OrganizationNavigationService::class);
        $organizationNavigationItems = $organizationNavigation->itemsFor($layoutUser, $brandingOrganization);
        $canAccessOrganizationDashboard = $organizationNavigation->canAccessDashboard($layoutUser, $brandingOrganization);
    }
    $organizationNavigationGroups = collect($organizationNavigationItems)->groupBy('group');
@endphp
<html lang="en" data-theme="{{ $organizationTheme }}" @if ($isSaradhiBranding) style="--ink:#18344a;--muted:#60788a;--line:#d8e5ed;--panel:#ffffff;--canvas:#f3f8fb;--sidebar:#176da8;--sidebar-muted:#e3f2fb;--sidebar-hover:#0f568b;--brand:#1678b9;--brand-soft:#e5f4fc;--danger:#a12626;--ok:#176b45;--saradhi-yellow:#ffdf00;" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    @if ($organizationFaviconUrl)<link rel="icon" href="{{ $organizationFaviconUrl }}">@endif
    <title>{{ $pageTitle ?? 'Admin' }} · {{ $brandingOrganization?->name ?? 'Saflivo' }}</title>
    @vite(['resources/css/app.css', 'Modules/Core/resources/css/organization-admin.css', 'resources/js/app.js'])
    @if ($isSaradhiBranding)
        <style>
            .sidebar .brand { color: #fff; }
            .sidebar .brand-logo { max-width: 174px; max-height: 62px; }
            .sidebar .nav-link.active,
            .sidebar .nav-group-toggle.active { background: #0f568b; border-color: #ffdf00; color: #fff; }
            .sidebar .nav-link:hover,
            .sidebar .nav-group-toggle:hover { background: #0f568b; color: #fff; }
            .btn:not(.secondary):not(.danger) { background: #1678b9; }
            .btn:not(.secondary):not(.danger):hover { background: #0f6199; }
            input:focus, select:focus { border-color: #1678b9; box-shadow: 0 0 0 3px rgb(22 120 185 / 14%); }
            ::selection { background: #ffdf00; color: #12324a; }
        </style>
    @endif
    @livewireStyles

</head>
<body class="saradhi-admin">
<div class="app-shell">
    <input id="nav-toggle" type="checkbox" aria-label="Toggle navigation">
    <aside class="sidebar" aria-label="Admin navigation">
        <a class="brand" href="{{ auth()->user()?->is_system_admin ? route('core.organizations.index') : ($canAccessOrganizationDashboard ? route('core.organization.dashboard') : route('organization.home')) }}">
            @if ($organizationLogoUrl)
                <img class="brand-logo" src="{{ $organizationLogoUrl }}" alt="{{ $brandingOrganization?->name ?? 'Organization' }} logo">
            @else
                <span class="brand-mark" aria-hidden="true">S</span><span>{{ $brandingOrganization?->name ?? 'Saflivo' }}</span>
            @endif
        </a>

        @if (auth()->user()?->is_system_admin)
            <div class="nav-caption">System administration</div>
            <nav class="nav-list">
                <a class="nav-link {{ request()->routeIs('core.organizations.index', 'core.organizations.manage') ? 'active' : '' }}" href="{{ route('core.organizations.index') }}">
                    <span class="nav-icon" aria-hidden="true">▦</span><span>Organizations</span>
                </a>
                <a class="nav-link {{ request()->routeIs('core.organizations.create') ? 'active' : '' }}" href="{{ route('core.organizations.create') }}">
                    <span class="nav-icon" aria-hidden="true">＋</span><span>Add Organization</span>
                </a>
                @php $whatsAppNavActive = request()->routeIs('core.whatsapp.settings', 'core.whatsapp.usage') || request()->is('system/whatsapp-templates') @endphp
                <details class="nav-group" {{ $whatsAppNavActive ? 'open' : '' }}>
                    <summary class="nav-group-toggle {{ $whatsAppNavActive ? 'active' : '' }}">
                        <span class="nav-icon" aria-hidden="true">◉</span><span>Notifications</span><span class="nav-chevron" aria-hidden="true"></span>
                    </summary>
                    <div class="nav-sublist">
                        <a class="nav-link {{ request()->routeIs('core.whatsapp.settings') ? 'active' : '' }}" href="{{ route('core.whatsapp.settings') }}"><span class="nav-icon" aria-hidden="true">⚙</span><span>Default Channel Settings</span></a>
                        <a class="nav-link {{ request()->routeIs('core.whatsapp.usage') ? 'active' : '' }}" href="{{ route('core.whatsapp.usage') }}"><span class="nav-icon" aria-hidden="true">▤</span><span>WhatsApp Usage</span></a>
                        <a class="nav-link {{ request()->is('system/whatsapp-templates') ? 'active' : '' }}" href="/system/whatsapp-templates"><span class="nav-icon" aria-hidden="true">▧</span><span>WhatsApp Template Guide</span></a>
                    </div>
                </details>
            </nav>
        @endif

        @unless (auth()->user()?->is_system_admin)
            @if ($canAccessOrganizationDashboard)
                <nav class="nav-list" aria-label="Primary organization navigation">
                    <a class="nav-link {{ request()->routeIs('core.organization.dashboard') ? 'active' : '' }}"
                    href="{{ route('core.organization.dashboard') }}">
                        <span class="nav-icon" aria-hidden="true">âŒ‚</span>
                        <span>Dashboard</span>
                    </a>

                    @foreach ($organizationNavigationGroups as $group => $items)
                        @php
                            $groupActive = $items->contains(
                                fn ($item) => request()->routeIs($item['route'])
                            );

                            $subgroups = $items->groupBy(
                                fn ($item) => $item['subgroup'] ?? null
                            );
                        @endphp

                        @if ($group)
                            <details class="nav-group" {{ $groupActive ? 'open' : '' }}>
                                <summary class="nav-group-toggle {{ $groupActive ? 'active' : '' }}">
                                    <span class="nav-icon" aria-hidden="true">â–¦</span>
                                    <span>{{ $group }}</span>
                                    <span class="nav-chevron" aria-hidden="true"></span>
                                </summary>

                                <div class="nav-sublist">
                                    
                                    @foreach ($subgroups as $subgroup => $subgroupItems)
                                        @if ($subgroup)
                                            @php
                                                $subgroupActive = $subgroupItems->contains(
                                                    fn ($item) => request()->routeIs($item['route'])
                                                );
                                            @endphp

                                            <div class="nav-subgroup">
                                                <div class="nav-subgroup-title">
                                                    {{ $subgroup }}
                                                </div>

                                                @foreach ($subgroupItems as $item)
                                                    <a class="nav-link {{ request()->routeIs($item['route']) ? 'active' : '' }}" href="{{ route($item['route']) }}">
                                                        <span class="nav-icon" aria-hidden="true">
                                                            {{ $item['icon'] ?: '▪' }}
                                                        </span>
                                                        <span>{{ $item['label'] }}</span>
                                                    </a>
                                                @endforeach
                                            </div>
                                        @else
                                            @foreach ($subgroupItems as $item)
                                                <a class="nav-link {{ request()->routeIs($item['route']) ? 'active' : '' }}" href="{{ route($item['route']) }}">
                                                    <span class="nav-icon" aria-hidden="true">
                                                        {{ $item['icon'] ?: '▪' }}
                                                    </span>
                                                    <span>{{ $item['label'] }}</span>
                                                </a>
                                            @endforeach
                                        @endif
                                    @endforeach
                                </div>
                            </details>
                        @else
                            @foreach ($items as $item)
                                <a class="nav-link {{ request()->routeIs($item['route']) ? 'active' : '' }}"
                                href="{{ route($item['route']) }}">
                                    <span class="nav-icon" aria-hidden="true">
                                        {{ $item['icon'] ?: 'â–¦' }}
                                    </span>
                                    <span>{{ $item['label'] }}</span>
                                </a>
                            @endforeach
                        @endif
                    @endforeach
                </nav>
            @endif
        @endunless

        <div class="sidebar-spacer"></div>
        <div class="user-chip">
            <span class="avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()?->name ?? auth()->user()?->email ?? 'U', 0, 1)) }}</span>
            <div class="user-meta"><strong>{{ auth()->user()?->name ?: 'Signed in' }}</strong><span>{{ auth()->user()?->email }}</span></div>
        </div>
    </aside>
    <label class="mobile-overlay" for="nav-toggle" aria-label="Close navigation"></label>

    <div class="workspace">
        <header class="topbar">
            <div class="topbar-left">
                <label class="menu-toggle" for="nav-toggle" aria-label="Open navigation">☰</label>
                <div><div class="eyebrow">{{ auth()->user()?->is_system_admin ? 'System Admin' : 'Organization Admin' }}</div><div class="topbar-title">{{ $pageTitle ?? 'Admin workspace' }}</div></div>
            </div>
            <div class="topbar-right">
                <span class="topbar-user">{{ auth()->user()?->email }}</span>
                @unless (auth()->user()?->is_system_admin)
                    @if ($canAccessOrganizationDashboard)
                        <a class="btn secondary" href="{{ route('core.organization.dashboard') }}">Manage Organization</a>
                    @endif
                    <a class="btn secondary" href="{{ route('organization.home') }}">Organization home</a>
                @endunless
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn secondary">Log out</button>
                </form>
            </div>
        </header>
        <main class="container">
            @if (session()->has('success')) <div class="notice" role="status">{{ session('success') }}</div> @endif
            {{ $slot }}
        </main>
    </div>
</div>
@livewireScripts
</body>
</html>
