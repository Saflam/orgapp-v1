@extends('layouts.app')

@section('title', $organization->name . ' — Official website')
@section('description', data_get($branding, 'tagline', 'Official website and services for ' . $organization->name))

@push('head')
    <link rel="icon" href="{{ $faviconPath }}">
    <link rel="manifest" href="{{ route('organization.manifest') }}">
    <meta name="theme-color" content="{{ $primaryColor }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <style>
        :root { --org-primary: {{ $primaryColor }}; --org-accent: {{ $accentColor }}; --site-ink:#17243b; --site-muted:#64748b; --site-line:#e5e7eb; }
        .site-shell{min-height:100vh;background:#f7f9fc;color:var(--site-ink)}
        .site-header{position:sticky;top:0;z-index:40;background:rgba(255,255,255,.96);border-bottom:3px solid var(--org-accent);backdrop-filter:blur(14px)}
        .site-header-inner{max-width:1440px;min-height:78px;margin:auto;padding:10px 24px;display:flex;align-items:center;justify-content:space-between;gap:20px}
        .site-brand{display:flex;align-items:center;gap:12px;min-width:0;font-size:27px;font-weight:800;letter-spacing:-.04em;color:#14548a;text-decoration:none}
        .site-brand-logo,.site-brand-fallback{width:58px;height:58px;object-fit:contain;flex:none}.site-brand-fallback{display:grid;place-items:center;border-radius:50%;background:var(--org-primary);color:white}
        .site-desktop-nav{display:flex;align-items:center;gap:5px}.site-desktop-nav a{padding:10px 13px;border-radius:10px;color:#26354c;font-size:13px;font-weight:650;text-decoration:none}.site-desktop-nav a:hover,.site-desktop-nav a.is-current{background:#fff7b8;color:#152238}
        .site-header-actions{display:flex;align-items:center;gap:9px}.site-button{display:inline-flex;min-height:42px;align-items:center;justify-content:center;gap:8px;padding:0 16px;border:1px solid transparent;border-radius:9px;font-size:13px;font-weight:750;text-decoration:none;white-space:nowrap;transition:transform .15s,background .15s}.site-button:hover{transform:translateY(-1px)}.site-button-primary{background:var(--org-accent);color:#152238}.site-button-outline{border-color:var(--org-primary);background:white;color:#14548a}
        .site-mobile-menu{display:none}.site-mobile-menu summary{list-style:none;width:42px;height:42px;border:1px solid var(--site-line);border-radius:10px;display:grid;align-content:center;justify-items:center;gap:5px;cursor:pointer}.site-mobile-menu summary::-webkit-details-marker{display:none}.site-mobile-menu summary span{width:19px;height:2px;background:var(--org-primary)}.site-mobile-menu nav{position:absolute;left:12px;right:12px;top:calc(100% + 8px);display:grid;padding:9px;background:white;border:1px solid var(--site-line);border-radius:14px;box-shadow:0 15px 40px #17243b1c}.site-mobile-menu nav a{padding:12px;color:var(--site-ink);font-size:14px;font-weight:650;text-decoration:none;border-radius:8px}.site-mobile-menu nav a:hover{background:#fff9c7}
        .site-content{max-width:1440px;margin:auto;padding:18px 24px 28px;display:grid;grid-template-columns:minmax(0,2.05fr) minmax(285px,.95fr);gap:14px;align-items:start}.site-main,.site-sidebar{min-width:0;display:grid;gap:14px}.site-panel{background:#fff;border:1px solid #e8edf3;border-radius:15px;box-shadow:0 3px 14px #1b35500a}.site-hero{min-height:190px;position:relative;overflow:hidden;display:flex;align-items:center;padding:28px 32px;background:linear-gradient(100deg,#fff 0%,#fff 48%,#fff8c9 100%)}.site-hero:after{content:"";position:absolute;right:0;top:0;bottom:0;width:48%;background:radial-gradient(ellipse at 70% 50%,#fef10055,transparent 67%);pointer-events:none}.site-hero-content{position:relative;z-index:1;max-width:62%}.site-hero h1{font-size:clamp(28px,3vw,38px);line-height:1.12;font-weight:850;letter-spacing:-.04em;color:#14233e}.site-underline{width:48px;height:5px;border-radius:8px;background:var(--org-accent);margin:10px 0 13px}.site-hero p{max-width:510px;font-size:15px;line-height:1.55;color:#27364c}.site-hero-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:15px}.site-hero:after{content:"";position:absolute;right:5%;top:18%;width:180px;height:180px;border-radius:50%;background:radial-gradient(circle at 35% 35%,#fff 0 8%,#fef10088 9% 45%,#2278bf12 70%);filter:blur(1px)}
        .site-section{padding:17px 19px}.site-section-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:13px}.site-section-heading h2{font-size:23px;line-height:1.2;font-weight:850;letter-spacing:-.03em}.site-section-heading p{font-size:11px;color:var(--site-muted)}
        .site-news-list{display:grid;gap:8px}.site-news-item{display:grid;grid-template-columns:150px minmax(0,1fr) 18px;align-items:center;gap:14px;min-height:88px;padding:8px;border:1px solid #e8edf3;border-radius:12px;background:white;text-decoration:none;color:inherit}.site-news-item.is-pinned{background:#fffbea;border-color:#fff0a3}.site-news-image{width:100%;height:76px;border-radius:9px;object-fit:cover;background:#edf2f7}.site-news-meta{display:flex;align-items:center;gap:9px;margin-bottom:5px;font-size:10px;color:var(--site-muted)}.site-pin{padding:3px 7px;border-radius:5px;background:var(--org-accent);color:#202b3c;font-weight:800}.site-news-title{font-size:15px;font-weight:800;line-height:1.25}.site-news-description{margin-top:3px;font-size:12px;line-height:1.4;color:#526176}.site-chevron{color:var(--org-primary);font-size:23px;font-weight:800}.site-more-wrap{text-align:center;margin-top:10px}.site-more-button{display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:38px;padding:0 22px;border:1px solid var(--org-primary);border-radius:10px;background:white;color:#14548a;font-size:12px;font-weight:800;cursor:pointer}.site-more-button:disabled{opacity:.55;cursor:wait}
        .site-article-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:9px}.site-article-card{overflow:hidden;border:1px solid var(--site-line);border-radius:11px;background:#fff}.site-article-card img,.site-article-image-placeholder{display:block;width:100%;height:82px;object-fit:cover;background:#edf2f7}.site-article-card h3{padding:9px 10px 11px;font-size:12px;line-height:1.35;font-weight:800}
        .site-banner-slider{position:relative;overflow:hidden;padding:11px}.site-banner-slide{position:relative;display:none;overflow:hidden;min-height:205px;border-radius:11px;background:#dbe6ee}.site-banner-slide.is-active{display:block}.site-banner-slide img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.site-banner-slide:after{content:"";position:absolute;inset:0;background:linear-gradient(180deg,transparent 25%,#061629c9 100%)}.site-banner-copy{position:absolute;z-index:1;left:18px;right:18px;bottom:16px;text-align:center;color:white}.site-banner-copy h2{font-size:19px;line-height:1.2;font-weight:850;text-shadow:0 1px 8px #0008}.site-banner-copy p{margin-top:5px;font-size:11px;color:#f1f5f9}.site-banner-link{display:inline-flex;margin-top:10px;padding:7px 14px;border-radius:20px;background:white;color:#14548a;font-size:11px;font-weight:800;text-decoration:none}.site-slider-controls{display:flex;justify-content:center;align-items:center;gap:7px;padding:9px 0 0}.site-slider-dot{width:9px;height:9px;padding:0;border:0;border-radius:50%;background:#cbd5e1;cursor:pointer}.site-slider-dot.is-active{background:var(--org-accent)}.site-slider-arrow{position:absolute;z-index:2;top:43%;width:31px;height:31px;border:0;border-radius:50%;background:white;color:#1c2d45;font-size:20px;box-shadow:0 2px 8px #0002;cursor:pointer}.site-slider-arrow.prev{left:17px}.site-slider-arrow.next{right:17px}
        .site-quick-links{padding:15px 17px}.site-quick-links h2,.site-subscribe h2{font-size:19px;font-weight:850}.site-quick-links a{display:flex;align-items:center;justify-content:space-between;margin-top:7px;padding:10px 12px;border:1px solid var(--site-line);border-radius:9px;color:#182940;text-decoration:none;font-size:13px;font-weight:750}.site-quick-links a:hover{border-color:var(--org-primary);background:#f6fbff}.site-subscribe{padding:17px}.site-subscribe p{margin-top:5px;font-size:13px;line-height:1.5;color:var(--site-muted)}.site-subscribe input{width:100%;height:40px;margin-top:12px;padding:0 12px;border:1px solid #aab6c5;border-radius:8px;font-size:12px}.site-subscribe button{width:100%;height:39px;margin-top:7px;border:0;border-radius:8px;background:var(--org-primary);color:white;font-size:12px;font-weight:800}
        .site-footer{background:#15588d;color:#fff;border-top:5px solid var(--org-accent)}.site-footer-inner{max-width:1440px;margin:auto;padding:25px 24px 14px;display:grid;grid-template-columns:1.5fr repeat(3,1fr) 1.2fr;gap:22px}.site-footer h2,.site-footer h3{font-weight:850}.site-footer a{display:block;margin-top:7px;color:#e5f1fb;font-size:11px;text-decoration:none}.site-footer a:hover{text-decoration:underline}.site-footer-brand{font-size:24px}.site-footer-bottom{max-width:1440px;margin:auto;padding:10px 24px;border-top:1px solid #ffffff38;display:flex;justify-content:space-between;gap:12px;font-size:10px;color:#d9e9f7}
        @media(max-width:1050px){.site-desktop-nav{gap:0}.site-desktop-nav a{padding:9px 8px;font-size:12px}.site-brand{font-size:22px}.site-header-actions .site-button{padding:0 10px;font-size:11px}.site-content{grid-template-columns:minmax(0,1.7fr) minmax(260px,.9fr)}}
        @media(max-width:800px){.site-header-inner{min-height:68px;padding:8px 15px}.site-brand{font-size:21px}.site-brand-logo,.site-brand-fallback{width:48px;height:48px}.site-desktop-nav{display:none}.site-mobile-menu{display:block;position:relative;order:3}.site-header-actions{margin-left:auto}.site-manage-link{display:none}.site-content{display:flex;flex-direction:column;padding:12px 12px 22px;gap:12px}.site-main,.site-sidebar{width:100%;gap:12px}.site-sidebar{display:contents}.site-sidebar .site-banner-slider{order:-1}.site-hero{min-height:190px;padding:24px 20px}.site-hero-content{max-width:75%}.site-footer-inner{grid-template-columns:repeat(2,minmax(0,1fr));padding:22px 18px}.site-footer-bottom{padding:10px 18px}}
        @media(max-width:520px){.site-header-actions .site-button{min-height:37px;padding:0 9px;font-size:10px}.site-header-actions .site-button-outline{display:none}.site-brand{font-size:19px;gap:8px}.site-brand-logo,.site-brand-fallback{width:43px;height:43px}.site-hero{min-height:205px}.site-hero-content{max-width:100%}.site-hero h1{font-size:29px}.site-hero p{font-size:13px;max-width:95%}.site-section{padding:14px 12px}.site-section-heading h2{font-size:20px}.site-news-item{grid-template-columns:88px minmax(0,1fr) 12px;gap:9px;min-height:82px;padding:7px}.site-news-image{height:68px}.site-news-title{font-size:12px}.site-news-description{font-size:10px}.site-news-meta{font-size:9px}.site-article-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.site-article-card img{height:82px}.site-article-card h3{font-size:11px}.site-banner-slide{min-height:190px}.site-banner-copy h2{font-size:17px}.site-footer-inner{grid-template-columns:repeat(2,minmax(0,1fr));gap:18px}.site-footer-bottom{flex-direction:column}}
    </style>
@endpush

@section('content')
<div class="site-shell">
    @include('organization.partials.home-header')

    <main class="site-content">
        <div class="site-main">
            <section id="about" class="site-panel site-hero">
                <div class="site-hero-content">
                    <h1>Welcome to {{ $organization->name }}</h1>
                    <div class="site-underline"></div>
                    <p>{{ data_get($branding, 'tagline', 'A community of people coming together for service, fellowship and meaningful activities.') }}</p>
                    <div class="site-hero-actions">
                        <a class="site-button site-button-primary" href="{{ auth()->check() && $isMember ? route('organization.member.profile') : route('organization.membership.apply') }}">{{ auth()->check() && $isMember ? 'Member Profile' : 'Become a Member' }} <span aria-hidden="true">→</span></a>
                        <a class="site-button site-button-outline" href="#contact">Learn More</a>
                    </div>
                </div>
            </section>

            @foreach ($homepageSections as $section)
                @if (($section['area'] ?? 'main') === 'main' && ($section['layout'] ?? '') === 'feed-list')
                    <section id="{{ $section['anchor'] ?? 'updates' }}" class="site-panel site-section" data-home-feed data-more-url="{{ $section['more_url'] ?? '' }}">
                        <div class="site-section-heading">
                            <div><h2>{{ $section['title'] }}</h2><div class="site-underline" style="margin:7px 0 0"></div></div>
                            <p>Latest 10 · Newest first</p>
                        </div>
                        <div class="site-news-list" data-feed-items>
                            @foreach ($section['items'] as $item)
                                <article class="site-news-item {{ !empty($item['is_pinned']) ? 'is-pinned' : '' }}">
                                    @if (!empty($item['image_url']))<img class="site-news-image" src="{{ $item['image_url'] }}" alt="" loading="lazy">@else<div class="site-news-image"></div>@endif
                                    <div>
                                        <div class="site-news-meta">@if (!empty($item['is_pinned']))<span class="site-pin">★ Pinned</span>@endif @if (!empty($item['published_at']))<time datetime="{{ $item['published_at'] }}">{{ \Illuminate\Support\Carbon::parse($item['published_at'])->format('d M Y') }}</time>@endif</div>
                                        <h3 class="site-news-title">{{ $item['title'] }}</h3>
                                        @if (!empty($item['description']))<p class="site-news-description">{{ \Illuminate\Support\Str::limit(strip_tags($item['description']), 150) }}</p>@endif
                                    </div>
                                    <span class="site-chevron" aria-hidden="true">›</span>
                                </article>
                            @endforeach
                        </div>
                        @if (!empty($section['has_more']))
                            <div class="site-more-wrap"><button type="button" class="site-more-button" data-feed-more>More News <span aria-hidden="true">→</span></button></div>
                        @endif
                    </section>
                @elseif (($section['area'] ?? 'main') === 'main' && ($section['layout'] ?? '') === 'card-grid')
                    <section id="{{ $section['anchor'] ?? 'content' }}" class="site-panel site-section">
                        <div class="site-section-heading"><div><h2>{{ $section['title'] }}</h2><div class="site-underline" style="margin:7px 0 0"></div></div><p>Latest {{ count($section['items']) }} articles</p></div>
                        <div class="site-article-grid">
                            @foreach ($section['items'] as $item)
                                <article class="site-article-card">
                                    @if (!empty($item['image_url']))<img src="{{ $item['image_url'] }}" alt="" loading="lazy">@else<div class="site-article-image-placeholder"></div>@endif
                                    <h3>{{ $item['title'] }}</h3>
                                </article>
                            @endforeach
                        </div>
                    </section>
                @endif
            @endforeach
        </div>

        <aside class="site-sidebar" aria-label="Featured content and links">
            @foreach ($homepageSections as $section)
                @if (($section['area'] ?? '') === 'sidebar' && ($section['layout'] ?? '') === 'image-slider' && count($section['items'] ?? []))
                    <section id="{{ $section['anchor'] ?? 'featured' }}" class="site-panel site-banner-slider" data-banner-slider aria-label="{{ $section['title'] }}">
                        @foreach ($section['items'] as $item)
                            <article class="site-banner-slide {{ $loop->first ? 'is-active' : '' }}" data-banner-slide>
                                <img src="{{ $item['image_url'] }}" alt="" @if (!$loop->first) loading="lazy" @endif>
                                <div class="site-banner-copy"><h2>{{ $item['title'] }}</h2>@if (!empty($item['description']))<p>{{ \Illuminate\Support\Str::limit(strip_tags($item['description']), 100) }}</p>@endif
                                    @if (!empty($item['link_url']))<a class="site-banner-link" href="{{ $item['link_url'] }}" @if (($item['link_type'] ?? '') === 'external') target="_blank" rel="noopener noreferrer" @endif>View Details <span aria-hidden="true">→</span></a>@endif
                                </div>
                            </article>
                        @endforeach
                        @if (count($section['items']) > 1)
                            <button type="button" class="site-slider-arrow prev" data-banner-prev aria-label="Previous banner">‹</button><button type="button" class="site-slider-arrow next" data-banner-next aria-label="Next banner">›</button>
                            <div class="site-slider-controls" aria-label="Choose banner">
                                @foreach ($section['items'] as $item)<button type="button" class="site-slider-dot {{ $loop->first ? 'is-active' : '' }}" data-banner-dot="{{ $loop->index }}" aria-label="Show banner {{ $loop->iteration }}"></button>@endforeach
                            </div>
                        @endif
                    </section>
                @endif
            @endforeach

            <section class="site-panel site-quick-links">
                <h2>Quick Links</h2><div class="site-underline" style="margin:7px 0 10px"></div>
                <a href="#contact"><span>✉ &nbsp; Contact Us</span><span>›</span></a>
                <a href="{{ auth()->check() && $isMember ? route('organization.member.profile') : route('organization.membership.apply') }}"><span>♙ &nbsp; Membership</span><span>›</span></a>
                <a href="#about"><span>▣ &nbsp; About {{ $organization->name }}</span><span>›</span></a>
            </section>
            <section class="site-panel site-subscribe"><h2>Stay Updated</h2><div class="site-underline" style="margin:7px 0 10px"></div><p>Get the latest news, articles and updates from {{ $organization->name }}.</p><form action="{{ route('login') }}" method="GET"><input type="email" placeholder="Your email address" aria-label="Your email address" disabled><button type="button" disabled>Subscribe</button></form></section>
        </aside>
    </main>

    <section id="contact" class="site-footer">
        <div class="site-footer-inner">
            <div><h2 class="site-footer-brand">{{ $organization->name }}</h2><p class="mt-2 text-xs text-blue-100">{{ data_get($branding, 'tagline', 'Service to Humanity') }}</p></div>
            <div><h3>About</h3><a href="#about">About {{ $organization->name }}</a><a href="#contact">Contact Us</a></div>
            <div><h3>Information</h3>@foreach ($homepageSections as $section) @if (!empty($section['nav_label']))<a href="#{{ $section['anchor'] }}">{{ $section['nav_label'] }}</a>@endif @endforeach</div>
            <div><h3>Membership</h3><a href="{{ route('organization.membership.apply') }}">Become a Member</a>@if (auth()->check())<a href="{{ route('organization.profile') }}">My Profile</a>@else<a href="{{ route('login') }}">Member Login</a>@endif</div>
            <div><h3>Stay Connected</h3><p class="mt-2 text-xs text-blue-100">Connect with {{ $organization->name }} for community updates.</p></div>
        </div>
        <div class="site-footer-bottom"><span>© {{ now()->year }} {{ $organization->name }}. All rights reserved.</span><span>Powered by Saflivo</span></div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-banner-slider]').forEach((slider) => {
        const slides = [...slider.querySelectorAll('[data-banner-slide]')];
        const dots = [...slider.querySelectorAll('[data-banner-dot]')];
        if (slides.length < 2) return;
        let active = 0;
        const show = (index) => {
            active = (index + slides.length) % slides.length;
            slides.forEach((slide, i) => slide.classList.toggle('is-active', i === active));
            dots.forEach((dot, i) => dot.classList.toggle('is-active', i === active));
        };
        slider.querySelector('[data-banner-prev]')?.addEventListener('click', () => show(active - 1));
        slider.querySelector('[data-banner-next]')?.addEventListener('click', () => show(active + 1));
        dots.forEach((dot, i) => dot.addEventListener('click', () => show(i)));
        if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) window.setInterval(() => show(active + 1), 6000);
    });

    document.querySelectorAll('[data-home-feed]').forEach((feed) => {
        const button = feed.querySelector('[data-feed-more]');
        if (!button) return;
        let nextUrl = feed.dataset.moreUrl;
        button.addEventListener('click', async () => {
            if (!nextUrl) return;
            button.disabled = true;
            button.textContent = 'Loading…';
            try {
                const response = await fetch(nextUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) throw new Error('Unable to load more updates.');
                const payload = await response.json();
                const items = payload.data || [];
                const list = feed.querySelector('[data-feed-items]');
                items.forEach((item) => {
                    const card = document.createElement('article');
                    card.className = 'site-news-item' + (item.is_pinned ? ' is-pinned' : '');
                    const imageUrl = item.media?.featured_image?.url || '';
                    const image = document.createElement(imageUrl ? 'img' : 'div');
                    image.className = 'site-news-image';
                    if (imageUrl) { image.src = imageUrl; image.alt = ''; image.loading = 'lazy'; }
                    const content = document.createElement('div');
                    const meta = document.createElement('div'); meta.className = 'site-news-meta';
                    if (item.is_pinned) { const pin = document.createElement('span'); pin.className = 'site-pin'; pin.textContent = '★ Pinned'; meta.appendChild(pin); }
                    const time = document.createElement('time');
                    if (item.published_at) { time.dateTime = item.published_at; time.textContent = new Date(item.published_at).toLocaleDateString(undefined, { day: '2-digit', month: 'short', year: 'numeric' }); }
                    meta.appendChild(time);
                    const title = document.createElement('h3'); title.className = 'site-news-title'; title.textContent = item.title || '';
                    const description = document.createElement('p'); description.className = 'site-news-description'; description.textContent = (item.summary || '').replace(/<[^>]*>/g, '').slice(0, 150);
                    content.append(meta, title, description);
                    const chevron = document.createElement('span'); chevron.className = 'site-chevron'; chevron.setAttribute('aria-hidden', 'true'); chevron.textContent = '›';
                    card.append(image, content, chevron);
                    list.appendChild(card);
                });
                nextUrl = payload.next_page_url;
                if (!nextUrl) button.remove(); else { button.disabled = false; button.innerHTML = 'More News <span aria-hidden="true">→</span>'; }
            } catch (error) {
                button.disabled = false;
                button.textContent = 'Try Again';
            }
        });
    });
})();
</script>
@endpush
