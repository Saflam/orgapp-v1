@php
    // Use the organization's uploaded favicon as the compact brand mark in
    // the shared header. Fall back to its full logo for older organizations
    // that do not have a favicon configured.
    $headerSettings = app(\Modules\Core\Services\OrganizationSettingsService::class);
    $headerIconPath = $headerSettings->get($organization, 'branding.favicon');
    $headerLogoPath = is_string($headerIconPath) && $headerIconPath !== ''
        ? $headerIconPath
        : $headerSettings->get($organization, 'branding.logo');
    $headerLogoUrl = is_string($headerLogoPath) && $headerLogoPath !== ''
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($headerLogoPath)
        : ($logoPath ?? null);
    $authenticatedUser = $authenticatedUser ?? auth()->user();
    $isMember = $authenticatedUser instanceof \App\Models\User && $authenticatedUser->isMember($organization);

    if (! isset($hasPendingMembershipApplication)) {
        $latestApplication = $authenticatedUser instanceof \App\Models\User
            ? \Modules\Member\Models\MembershipApplication::query()
                ->where('organization_id', $organization->id)
                ->where('user_id', $authenticatedUser->id)
                ->latest('id')
                ->first()
            : null;
        $hasPendingMembershipApplication = $latestApplication !== null
            && ! ($latestApplication->status === \Modules\Member\Enums\MembershipApplicationStatus::REJECTED
                && $latestApplication->latestRejectionAllowsReapply());
        $hasDraftMembershipApplication = $latestApplication?->status === \Modules\Member\Enums\MembershipApplicationStatus::DRAFT;
    }
@endphp

<header class="org-site-header">
    <div class="org-site-header-inner">
        <a href="{{ route('organization.home') }}" class="org-site-brand" aria-label="{{ $organization->name }} home">
            @if ($headerLogoUrl)
                <img src="{{ $headerLogoUrl }}" alt="{{ $organization->name }} logo" class="org-site-brand-logo">
            @else
                <span class="org-site-brand-fallback" aria-hidden="true">{{ mb_strtoupper(mb_substr($organization->name, 0, 1)) }}</span>
            @endif
            <span>{{ $organization->name }}</span>
        </a>

        <details class="org-site-mobile-menu">
            <summary aria-label="Open navigation"><span></span><span></span><span></span></summary>
            <nav aria-label="Mobile navigation">
                <a href="{{ route('organization.home') }}">Home</a>
                <a href="{{ route('organization.home') }}#about">About</a>
                <a href="{{ route('organization.home') }}#events">Events</a>
                <a href="{{ route('organization.home') }}#contact">Contact</a>
                @if ($authenticatedUser)
                    <a href="{{ $isMember ? route('organization.member.profile') : route('organization.membership.apply') }}">{{ $isMember ? 'Member Profile' : 'Membership Application' }}</a>
                    <a href="{{ route('organization.profile') }}">View Profile</a>
                @else
                    <a href="{{ route('login') }}">Sign in</a>
                @endif
            </nav>
        </details>

        <nav class="org-site-desktop-nav" aria-label="Organization navigation">
            <a href="{{ route('organization.home') }}#about">About Us</a>
            <a href="{{ route('organization.home') }}#events">Events</a>
            <a href="{{ route('organization.home') }}#contact">Contact Us</a>
        </nav>

        <div class="org-site-header-actions">
            @if ($authenticatedUser)
                @if (!empty($canManageOrganization))
                    <a href="{{ route('organization.dashboard') }}" class="org-site-button org-site-button-outline">Manage Organization</a>
                @endif
                <a href="{{ $isMember ? route('organization.member.profile') : route('organization.membership.apply') }}" class="org-site-button org-site-button-primary">
                    {{ $isMember ? 'Member Profile' : (($hasDraftMembershipApplication ?? false) ? 'Continue Application' : ($hasPendingMembershipApplication ? 'Application in Progress' : 'Apply Membership')) }}
                </a>
                <details class="org-site-account-menu">
                    <summary aria-label="Open account menu" title="Account menu">{{ mb_strtoupper(mb_substr($authenticatedUser->name ?? 'U', 0, 1)) }}</summary>
                    <div role="menu">
                        <p class="org-site-account-name">{{ $authenticatedUser->name }}</p>
                        <p class="org-site-account-email">{{ $authenticatedUser->email }}</p>
                        <a href="{{ route('organization.profile') }}" role="menuitem">View Profile</a>
                        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" role="menuitem">Logout</button></form>
                    </div>
                </details>
            @else
                <a href="{{ route('login') }}" class="org-site-button org-site-button-outline">Sign in</a>
                <a href="{{ route('organization.membership.apply') }}" class="org-site-button org-site-button-primary">Apply Membership</a>
            @endif
        </div>
    </div>
</header>

<style>
    .org-site-header{position:sticky;top:0;z-index:50;background:rgba(255,255,255,.97);border-bottom:3px solid var(--org-accent,#ffdf00);backdrop-filter:blur(14px)}
    .org-site-header-inner{max-width:1440px;min-height:78px;margin:auto;padding:9px 24px;display:flex;align-items:center;justify-content:space-between;gap:18px}
    .org-site-brand{display:flex;align-items:center;gap:12px;min-width:0;color:#14548a;text-decoration:none;font-size:clamp(19px,2vw,27px);font-weight:800;letter-spacing:-.04em}
    .org-site-brand-logo,.org-site-brand-fallback{width:58px;height:58px;object-fit:contain;flex:none}.org-site-brand-fallback{display:grid;place-items:center;border-radius:50%;background:var(--org-primary,#1678b9);color:white}
    .org-site-desktop-nav{display:flex;align-items:center;justify-content:center;gap:5px}.org-site-desktop-nav a{padding:10px 13px;border-radius:10px;color:#26354c;font-size:13px;font-weight:650;text-decoration:none;white-space:nowrap}.org-site-desktop-nav a:hover{background:#fff7b8}
    .org-site-header-actions{display:flex;align-items:center;gap:9px;flex:none}.org-site-button{display:inline-flex;min-height:42px;align-items:center;justify-content:center;padding:0 16px;border:1px solid transparent;border-radius:9px;font-size:13px;font-weight:750;text-decoration:none;white-space:nowrap}.org-site-button-primary{background:var(--org-accent,#ffdf00);color:#152238}.org-site-button-outline{border-color:var(--org-primary,#1678b9);background:white;color:#14548a}
    .org-site-account-menu{position:relative}.org-site-account-menu summary{display:flex;width:42px;height:42px;align-items:center;justify-content:center;border-radius:50%;background:var(--org-primary,#1678b9);color:#fff;font-size:14px;font-weight:800;cursor:pointer;list-style:none}.org-site-account-menu summary::-webkit-details-marker{display:none}.org-site-account-menu>div{position:absolute;right:0;top:calc(100% + 9px);z-index:60;width:250px;padding:12px;border:1px solid #e2e8f0;border-radius:14px;background:#fff;box-shadow:0 15px 40px #17243b1c}.org-site-account-name{font-size:13px;font-weight:700;color:#0f172a}.org-site-account-email{padding-bottom:9px;border-bottom:1px solid #f1f5f9;font-size:12px;color:#64748b}.org-site-account-menu a,.org-site-account-menu button{display:block;width:100%;padding:9px 7px;text-align:left;font-size:13px;color:#334155;text-decoration:none}.org-site-account-menu a:hover,.org-site-account-menu button:hover{background:#f8fafc}
    .org-site-mobile-menu{display:none;position:relative}.org-site-mobile-menu summary{width:42px;height:42px;display:grid;align-content:center;justify-items:center;gap:5px;border:1px solid #e2e8f0;border-radius:10px;cursor:pointer;list-style:none}.org-site-mobile-menu summary::-webkit-details-marker{display:none}.org-site-mobile-menu summary span{width:19px;height:2px;background:var(--org-primary,#1678b9)}.org-site-mobile-menu nav{position:absolute;right:-8px;top:calc(100% + 12px);z-index:60;width:min(280px,calc(100vw - 24px));display:grid;padding:9px;border:1px solid #e2e8f0;border-radius:14px;background:white;box-shadow:0 15px 40px #17243b1c}.org-site-mobile-menu nav a{padding:12px;border-radius:8px;color:#26354c;font-size:14px;font-weight:650;text-decoration:none}.org-site-mobile-menu nav a:hover{background:#fff7b8}
    @media(max-width:900px){.org-site-header-inner{gap:10px;padding-inline:16px}.org-site-desktop-nav{gap:0}.org-site-desktop-nav a{padding-inline:8px}.org-site-button{padding-inline:11px}}
    @media(max-width:700px){.org-site-header-inner{min-height:68px;padding:8px 14px;gap:10px}.org-site-brand{gap:8px;font-size:20px}.org-site-brand-logo,.org-site-brand-fallback{width:46px;height:46px}.org-site-desktop-nav{display:none}.org-site-mobile-menu{display:block;order:3}.org-site-header-actions{margin-left:auto}.org-site-button-outline{display:none}.org-site-button{min-height:39px;padding-inline:10px;font-size:11px}.org-site-account-menu summary{width:39px;height:39px}}
    @media(max-width:390px){.org-site-header-inner{padding-inline:9px}.org-site-brand{font-size:17px}.org-site-brand-logo,.org-site-brand-fallback{width:40px;height:40px}.org-site-button-primary{max-width:126px;overflow:hidden;text-overflow:ellipsis}.org-site-account-menu summary{width:36px;height:36px}}
</style>
