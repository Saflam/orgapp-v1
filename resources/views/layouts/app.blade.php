<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @php
        $pageOrganization = $organization ?? null;
        if (! $pageOrganization) {
            $organizationContext = app(\App\Support\Organization\CurrentOrganization::class);
            $pageOrganization = $organizationContext->check() ? $organizationContext->get() : null;
        }
        $pageFaviconPath = $pageOrganization
            ? app(\Modules\Core\Services\OrganizationSettingsService::class)->get($pageOrganization, 'branding.favicon')
            : null;
        $pageFaviconUrl = is_string($pageFaviconPath) && $pageFaviconPath !== ''
            ? \Illuminate\Support\Facades\Storage::disk('public')->url($pageFaviconPath)
            : null;
    @endphp
    @if ($pageFaviconUrl)
        <link rel="icon" href="{{ $pageFaviconUrl }}">
        <link rel="shortcut icon" href="{{ $pageFaviconUrl }}">
    @endif
    <meta name="theme-color" content="{{ $primaryColor ?? '#173f35' }}">
    <title>@yield('title', config('app.name', 'Saflivo'))</title>
    <meta name="description" content="@yield('description', 'A connected workspace for membership, events, and organization operations.')">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if (request()->routeIs('organization.membership.apply', 'organization.membership.apply.spouse'))
        @vite('Modules/Member/resources/assets/js/membership-application.js')
    @endif
    @stack('head')
</head>
<body class="saradhi-app min-h-screen bg-stone-50 font-sans text-slate-900 antialiased">
    @yield('content')
    @stack('scripts')
</body>
</html>
