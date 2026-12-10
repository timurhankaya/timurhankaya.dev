@php
    $locale = app()->getLocale();
    if (!in_array($locale, ['en', 'tr'])) {
        $locale = 'en';
    }
    app()->setLocale($locale);

    $content = app(\App\Services\Portfolio\PortfolioContentService::class)->get($locale);
    $years = now()->year - 2019;
    $tx = fn (mixed $value): string => str_replace(':years', (string) $years, is_string($value) ? $value : '');
    $letter = (array) data_get($content, 'cover_letter', []);

    $title = 'Timurhan Kaya | '.$tx(data_get($letter, 'title'));
    $description = $tx(data_get($letter, 'opening'));
    $url = \App\Support\Seo::route('cover-letter', [], $locale);
    $cvUrl = \App\Support\Seo::route('cv', [], $locale);
    $alternateUrls = \App\Support\Seo::alternateUrls(\App\Support\Seo::route('cover-letter'));
    $jsonLd = \App\Support\StructuredData::script(
        \App\Support\StructuredData::webPage('WebPage', $url, $title, \App\Support\Seo::metaDescription($description), [
            'breadcrumb' => ['@id' => $url.'#breadcrumb'],
        ]),
        \App\Support\StructuredData::breadcrumbs($url, [[__('brand.home_crumb', [], $locale), \App\Support\Seo::route('home', [], $locale)], [$title, $url]]),
    );
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ \App\Support\Seo::metaDescription($description) }}">
    <meta name="author" content="Timurhan Kaya">
    <meta name="robots" content="noindex,follow">
    <link rel="canonical" href="{{ $url }}">
    @foreach ($alternateUrls as $hreflang => $href)
        <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
    @endforeach
    {!! $jsonLd !!}
    <link rel="stylesheet" href="{{ asset('fonts/typography.css') }}">
    <style>
        :root {
            --ink: #131418;
            --ink-secondary: #42464f;
            --ink-muted: #626874;
            --accent: #ff7a1a;
            --surface: #ffffff;
        }

        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

        html { font-size: 12.5px; -webkit-print-color-adjust: exact; print-color-adjust: exact; }

        body {
            font-family: 'Geist', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--ink);
            background: #0a0a0b;
            line-height: 1.45;
        }

        .page {
            width: 210mm;
            min-height: 297mm;
            margin: 20px auto;
            padding: 14mm 18mm;
            background: var(--surface);
            box-shadow: 0 4px 24px rgba(0,0,0,.08);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            padding-bottom: 3.5mm;
            border-bottom: .5mm solid var(--ink);
        }

        .name { font-size: 2.6rem; font-weight: 700; letter-spacing: -0.03em; line-height: 1; }

        .title-role {
            margin-top: 1mm;
            font-size: 1rem;
            font-weight: 600;
            color: var(--accent);
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        .header-right { display: grid; grid-template-columns: repeat(2, auto); justify-content: end; gap: 1.5mm 4mm; }

        .contact-item {
            font-size: 0.82rem;
            font-weight: 500;
            color: var(--ink-secondary);
            display: flex;
            align-items: center;
            gap: 1.5mm;
            text-decoration: none;
        }

        .contact-item:hover { color: var(--accent); }

        .contact-item .label {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 0.62rem;
            font-weight: 600;
            color: var(--ink-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .letter { margin-top: 12mm; font-size: 1.12rem; line-height: 1.6; color: var(--ink-secondary); }
        .letter p { margin-bottom: 4.5mm; }
        .letter ul { margin: -1.5mm 0 4.5mm 5mm; }
        .letter li { margin-bottom: 2mm; padding-left: 1mm; }
        .letter strong { color: var(--ink); font-weight: 600; }
        .letter a { color: var(--ink); }
        .letter .signature { margin-top: 8mm; }
        .letter .signature strong { display: block; margin-top: 1mm; }

        .cv-controls {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 999;
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 12px;
            font-size: 14px;
        }

        .cv-controls a { color: #fff; }

        .print-btn {
            background: var(--ink);
            color: white;
            border: none;
            padding: 14px 28px;
            border-radius: 12px;
            font-family: 'Geist', sans-serif;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            box-shadow: 0 4px 20px rgba(0,0,0,.2);
        }

        @media print {
            @page { size: A4; margin: 0; }
            body { background: white; }
            .page { margin: 0; box-shadow: none; }
            .no-print { display: none !important; }
            body, .page { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif !important; }
            .contact-item .label { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace !important; }
        }

        @media screen and (max-width: 1060px) {
            .cv-controls {
                position: static;
                flex-direction: row;
                align-items: center;
                justify-content: flex-end;
                width: min(210mm, calc(100% - 24px));
                margin: 12px auto;
            }
        }

        @media screen and (max-width: 820px) {
            html { font-size: 14px; }
            .page { width: min(210mm, calc(100% - 24px)); min-height: 0; margin: 12px auto; padding: 24px 18px; }
            .header { flex-direction: column; align-items: flex-start; gap: 14px; }
            .header-right { grid-template-columns: repeat(2, minmax(0, 1fr)); width: 100%; }
            .contact-item { flex-wrap: wrap; row-gap: 1px; overflow-wrap: anywhere; }
        }
    </style>
</head>
<body>

<nav class="cv-controls no-print" aria-label="{{ $tx(data_get($letter, 'title')) }}">
    <a href="{{ $cvUrl }}">{{ $locale === 'tr' ? 'Özgeçmiş' : 'CV' }}</a>
    <button class="print-btn" onclick="window.print()">{{ $locale === 'tr' ? '⌘ PDF Olarak Kaydet' : '⌘ Save as PDF' }}</button>
</nav>

<div class="page">
    <header class="header">
        <div>
            <h1 class="name">Timurhan Kaya</h1>
            <p class="title-role">{{ $tx(data_get($content, 'cv.role')) }}</p>
        </div>
        <div class="header-right">
            <!--email_off--><a href="mailto:kayacekovic@gmail.com" class="contact-item">
                <span class="label">{{ $locale === 'tr' ? 'E-posta' : 'Email' }}</span> kayacekovic@gmail.com
            </a><!--/email_off-->
            <a href="https://linkedin.com/in/timurhan-kaya" target="_blank" class="contact-item">
                <span class="label">LinkedIn</span> /in/timurhan-kaya
            </a>
            <span class="contact-item">
                <span class="label">{{ $tx(data_get($content, 'stats.loc_label')) }}</span> {{ $tx(data_get($content, 'stats.loc_value')) }}
            </span>
            <a href="https://github.com/timurhankaya" target="_blank" class="contact-item">
                <span class="label">GitHub</span> @timurhankaya
            </a>
        </div>
    </header>

    <main class="letter">
        <p>{{ $tx(data_get($letter, 'greeting')) }}</p>
        <p>{{ $tx(data_get($letter, 'opening')) }}</p>
        <p>{{ $tx(data_get($letter, 'products_intro')) }}</p>
        <ul>
            @foreach ((array) data_get($letter, 'products', []) as $product)
                <li><strong>{{ $tx(data_get($product, 'name')) }}:</strong> {{ $tx(data_get($product, 'description')) }}</li>
            @endforeach
        </ul>
        <p>{{ $tx(data_get($letter, 'practice')) }}</p>
        <p>{{ $tx(data_get($letter, 'portfolio_label')) }}: <a href="{{ \App\Support\Seo::route('home', [], $locale) }}">timurhankaya.dev</a></p>
        <p>{{ $tx(data_get($letter, 'closing')) }}</p>
        <p class="signature">{{ $tx(data_get($letter, 'sign_off')) }}<strong>Timurhan Kaya</strong></p>
    </main>
</div>

</body>
</html>
