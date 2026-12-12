<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $w['hero']['title'] }}</title>
    <link rel="icon" href="{{ asset('images/logo-policia-sa-pobla.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/extra.css') }}">
</head>
<body>
@php $logo = preg_match('#^https?://#', $w['hero']['logoSrc']) ? $w['hero']['logoSrc'] : asset(ltrim($w['hero']['logoSrc'], '/')); @endphp
<div class="pl-home">
    <header class="pl-home-top">
        <a class="pl-home-top-brand" href="{{ route('web.home') }}"><img src="{{ $logo }}" alt="" width="40" height="40"><span>{{ $w['brandShort'] }}</span></a>
        <div class="pl-home-top-actions">
            <a class="pl-home-intranet" href="{{ route('vista') }}">Quadrant</a>
            <a class="pl-home-intranet" href="{{ route('login') }}">{{ $w['intranetLabel'] }}</a>
        </div>
    </header>
    <section class="pl-home-hero" aria-label="{{ $w['hero']['title'] }}">
        <div class="pl-home-hero-bg" aria-hidden="true"></div>
        <div class="pl-home-hero-inner">
            <img class="pl-home-logo" src="{{ $logo }}" alt="Escut de {{ $w['hero']['title'] }}" width="140" height="140">
            <h1 class="pl-home-title">{{ $w['hero']['title'] }}</h1>
            <p class="pl-home-lead">{{ $w['hero']['lead'] }}</p>
            <div class="pl-home-cta">
                <a class="pl-home-cta-primary" href="tel:{{ $w['hero']['ctaPrimaryTel'] }}">{{ $w['hero']['ctaPrimaryLabel'] }}</a>
                <a class="pl-home-cta-secondary" href="#pl-info">{{ $w['hero']['ctaSecondaryLabel'] }}</a>
            </div>
        </div>
    </section>
    <section class="pl-home-strip" id="pl-contacte" aria-label="Contacte ràpid">
        <div class="pl-home-strip-inner">
            <div class="pl-home-strip-item"><span class="pl-home-strip-label">{{ $w['contact']['addressLabel'] }}</span><strong>{{ $w['contact']['address'] }}</strong></div>
            <div class="pl-home-strip-item"><span class="pl-home-strip-label">{{ $w['contact']['phoneLabel'] }}</span>@foreach ($w['contact']['phones'] as $p)<a href="tel:{{ $p['tel'] }}">{{ $p['label'] }}</a>@endforeach</div>
            <div class="pl-home-strip-item"><span class="pl-home-strip-label">{{ $w['contact']['emailLabel'] }}</span><a href="mailto:{{ $w['contact']['email'] }}">{{ $w['contact']['email'] }}</a></div>
            <div class="pl-home-strip-item pl-home-strip-social"><span class="pl-home-strip-label">{{ $w['contact']['socialLabel'] }}</span>
                <div class="pl-home-link-row pl-home-link-row-compact">@foreach ($w['contact']['social'] as $l)<a class="pl-home-link" href="{{ $l['href'] }}" target="_blank" rel="noopener noreferrer">{{ $l['label'] }}</a>@endforeach</div></div>
        </div>
    </section>
    <section class="pl-home-info" id="pl-info" aria-label="Informació">
        <div class="pl-home-section-inner">
            <h2 class="pl-home-info-title">{{ $w['info']['title'] }}</h2>
            <p class="pl-home-section-lead">{{ $w['info']['lead'] }}</p>
            <div class="pl-home-acc">
                @foreach ($w['info']['sections'] as $s)
                    <details class="pl-home-acc-item"><summary>{{ $s['summary'] }}</summary>
                        @if ($s['kind'] === 'cards')
                            <div class="pl-home-acc-body pl-home-acc-grid">@foreach ($s['cards'] as $c)<article><h3>{{ $c['title'] }}</h3>@foreach (array_filter(array_map('trim', explode("\n", $c['body']))) as $par)<p>{{ $par }}</p>@endforeach</article>@endforeach</div>
                        @elseif ($s['kind'] === 'rich')
                            <div class="pl-home-acc-body">@foreach ($s['paragraphs'] as $par)<p>{{ $par }}</p>@endforeach
                                @if ($s['bullets'])<ul class="pl-home-bullet-list">@foreach ($s['bullets'] as $b)<li>{{ $b }}</li>@endforeach</ul>@endif
                                @if ($s['note'])<p class="pl-home-note">{{ $s['note'] }}</p>@endif</div>
                        @else
                            <div class="pl-home-acc-body"><ul class="pl-home-bullet-list">@foreach ($s['items'] as $b)<li>{{ $b }}</li>@endforeach</ul></div>
                        @endif
                    </details>
                @endforeach
            </div>
        </div>
    </section>
    <footer class="pl-home-footer"><p>{{ $w['footer']['line'] }}</p><p class="pl-home-footer-meta">{{ $w['footer']['meta'] }}</p></footer>
</div>
</body>
</html>
