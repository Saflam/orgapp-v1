<header class="site-header">
    <div class="site-header-inner">
        <a href="{{ route('organization.home') }}" class="site-brand" aria-label="{{ $organization->name }} home">
            @if (!empty($logoPath))
                <img src="{{ $logoPath }}" alt="" class="site-brand-logo">
            @else
                <span class="site-brand-fallback">{{ mb_strtoupper(mb_substr($organization->name, 0, 1)) }}</span>
            @endif
            <span>{{ $organization->name }}</span>
        </a>
        <details class="site-mobile-menu">
            <summary aria-label="Open navigation"><span></span><span></span><span></span></summary>
            <nav aria-label="Mobile navigation">
                <a href="{{ route('organization.home') }}">Home</a>
                <a href="{{ route('organization.home') }}#about">About</a>
                @foreach (($homepageSections ?? []) as $section)
                    @if (!empty($section['nav_label']))<a href="{{ route('organization.home') }}#{{ $section['anchor'] }}">{{ $section['nav_label'] }}</a>@endif
                @endforeach
                <a href="{{ route('organization.home') }}#contact">Contact</a>
            </nav>
        </details>
        <nav class="site-desktop-nav" aria-label="Organization navigation">
            <a class="is-current" href="{{ route('organization.home') }}">Home</a>
            <a href="{{ route('organization.home') }}#about">About</a>
            @foreach (($homepageSections ?? []) as $section)
                @if (!empty($section['nav_label']))<a href="{{ route('organization.home') }}#{{ $section['anchor'] }}">{{ $section['nav_label'] }}</a>@endif
            @endforeach
            <a href="{{ route('organization.home') }}#contact">Contact</a>
        </nav>
        
        <div class="site-header-actions">
            @if (auth()->check())
                @if (!empty($canManageOrganization))
                    <a href="{{ route('organization.dashboard') }}"
                    class="site-button site-button-outline site-manage-link">
                        Manage Organization
                    </a>
                @endif

                <a href="{{ $isMember ? route('organization.member.profile') : route('organization.membership.apply') }}"
                class="site-button site-button-primary">
                    {{ $isMember
                        ? 'Member Profile'
                        : (($hasDraftMembershipApplication ?? false)
                            ? 'Continue Application'
                            : (($hasPendingMembershipApplication ?? false)
                                ? 'Application in Progress'
                                : 'Apply Membership')) }}
                </a>

                <details class="relative">
                    <summary
                        class="flex size-10 cursor-pointer list-none items-center justify-center rounded-full text-sm font-bold text-white shadow-sm"
                        style="background: var(--org-primary, {{ $primaryColor ?? '#174b3d' }})"
                        aria-label="Open account menu"
                        title="Account menu">
                        {{ mb_strtoupper(mb_substr(auth()->user()->name ?? 'U', 0, 1)) }}
                    </summary>

                    <div class="absolute right-0 z-50 mt-2 w-64 rounded-2xl border border-slate-200 bg-white p-3 shadow-xl"
                        role="menu">
                        <div class="border-b border-slate-100 px-3 py-2">
                            <p class="truncate text-sm font-semibold text-slate-900">
                                {{ auth()->user()->name }}
                            </p>
                            <p class="truncate text-xs text-slate-500">
                                {{ auth()->user()->email }}
                            </p>
                        </div>

                        <a href="{{ route('organization.profile') }}"
                        class="mt-2 block rounded-xl px-3 py-2 text-sm font-medium text-slate-700 hover:bg-stone-100"
                        role="menuitem">
                            View Profile
                        </a>

                        <form method="POST" action="{{ route('logout') }}" class="mt-1">
                            @csrf
                            <button type="submit"
                                    class="w-full rounded-xl px-3 py-2 text-left text-sm font-medium text-slate-700 hover:bg-stone-100"
                                    role="menuitem">
                                Logout
                            </button>
                        </form>
                    </div>
                </details>
            @else
                <a href="{{ route('login') }}"
                class="site-button site-button-outline">
                    Sign in
                </a>

                <a href="{{ route('organization.membership.apply') }}"
                class="site-button site-button-primary">
                    Apply Membership
                </a>
            @endif
        </div>

    </div>
</header>
