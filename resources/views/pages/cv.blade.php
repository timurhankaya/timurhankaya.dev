@php
    $locale = app()->getLocale();
    $ats = request()->query('ats') === '1';
    if (!in_array($locale, ['en', 'tr'])) {
        $locale = 'en';
    }

    if (!is_array($content ?? null) || $content === []) {
        $content = app(\App\Services\Portfolio\PortfolioContentService::class)->get($locale);
    }

    app()->setLocale($locale);

    $workStartYear = 2019;
    $birthDate = \Carbon\CarbonImmutable::create(2002, 4, 12);
    $years = now()->year - $workStartYear;
    $age = $birthDate->diffInYears(\Carbon\CarbonImmutable::now());

    /** @var array<string, mixed> $content */
    $content = is_array($content ?? null) ? $content : [];

    $tx = function (mixed $value) use ($years, $age): string {
        $text = is_string($value) ? $value : '';

        return str_replace([':years', ':age'], [(string) $years, (string) $age], $text);
    };

    $experienceItems = collect((array) data_get($content, 'experience.items', []))
        ->map(fn (array $item): array => [
            'role' => $tx(data_get($item, 'role')),
            'period' => $tx(data_get($item, 'period')),
            'company' => $tx(data_get($item, 'company')),
            'meta' => $tx(data_get($item, 'meta')),
            'bullets' => array_map($tx, array_values((array) data_get($item, 'bullets', []))),
        ])
        ->values()
        ->all();

    $portfolioProjects = collect((array) data_get($content, 'projects.sections', []))
        ->flatMap(fn (array $section): array => array_values((array) data_get($section, 'items', [])))
        ->keyBy('key');
    $projectKeys = data_get($content, 'cv.projects', $portfolioProjects->keys()->take(4)->all());
    $projectItems = collect($projectKeys)
        ->map(fn (string $key): ?array => $portfolioProjects->get($key))
        ->filter()
        ->map(fn (array $item): array => [
            'name' => $tx(data_get($item, 'name')),
            'tag' => $tx(data_get($item, 'badge')),
            'desc' => $tx(data_get($content, 'cv.project_descriptions.'.data_get($item, 'key'), data_get($item, 'description'))),
            'stack' => implode(' · ', array_filter(array_map($tx, array_values((array) data_get($item, 'stack', []))))),
            // A product with a case study on the site links to it; external sites stay off the CV.
            'url' => data_get($item, 'case_study') ? app(\App\Services\Portfolio\ProjectCatalog::class)->caseStudyUrl((string) data_get($item, 'key'), $locale) : null,
        ])
        ->values()
        ->all();

    $skillGroups = collect((array) data_get($content, 'skills.groups', []))
        ->map(fn (array $group): array => [
            'title' => $tx(data_get($group, 'title')),
            'items' => collect((array) data_get($group, 'items', []))
                ->map(fn (array $item): array => [
                    'label' => $tx(data_get($item, 'label')),
                ])
                ->values()
                ->all(),
        ])
        ->values()
        ->all();

    $technologyGroups = collect((array) data_get($content, 'cv.technologies.groups', []))
        ->map(fn (array $group): array => [
            'title' => $tx(data_get($group, 'title')),
            'items' => array_map($tx, array_values((array) data_get($group, 'items', []))),
        ])
        ->values()
        ->all();

    $educationItems = collect((array) data_get($content, 'education.items', []))
        ->map(fn (array $item): array => [
            'title' => $tx(data_get($item, 'title')),
            'subtitle' => $tx(data_get($item, 'subtitle')),
        ])
        ->values()
        ->all();

    $t = [
        'meta_title' => $tx(data_get($content, 'meta.title')).($locale === 'tr' ? ' | Özgeçmiş' : ' | CV'),
        'print_btn' => $locale === 'tr' ? '⌘ PDF Olarak Kaydet' : '⌘ Save as PDF',
        'role' => $tx(data_get($content, 'cv.role')),
        'loc_label' => $tx(data_get($content, 'stats.loc_label')),
        'loc_value' => $tx(data_get($content, 'stats.loc_value')),
        'email_label' => $locale === 'tr' ? 'E-posta' : 'Email',
        'profile_title' => $locale === 'tr' ? 'Profil' : 'Profile',
        'profile_text' => $tx(data_get($content, 'cv.profile')),
        'exp_title' => $tx(data_get($content, 'experience.title')),
        'exp_items' => $experienceItems,
        'projects_title' => $tx(data_get($content, 'cv.projects_title', data_get($content, 'projects.title'))),
        'projects' => $projectItems,
        'skills_title' => $tx(data_get($content, 'skills.title')),
        'skill_groups' => $skillGroups,
        'tech_title' => $tx(data_get($content, 'cv.technologies.title')),
        'tech_groups' => $technologyGroups,
        'edu_title' => $tx(data_get($content, 'education.title')),
        'education_items' => $educationItems,
        'awards_title' => $tx(data_get($content, 'cv.awards.title')),
        'awards' => (array) data_get($content, 'cv.awards.items', []),
        'int_title' => $tx(data_get($content, 'about.interests')),
        'interests' => array_map($tx, array_values((array) data_get($content, 'about.hobbies', []))),
    ];

    $cvUrl = \App\Support\Seo::route('cv', [], $locale);
    $alternateUrls = \App\Support\Seo::alternateUrls(\App\Support\Seo::route('cv'));
    $cvDescription = $t['profile_text'] !== '' ? $t['profile_text'] : $tx(data_get($content, 'meta.description'));
    $cvSkills = collect($t['skill_groups'])
        ->flatMap(fn (array $group): array => array_map(fn (array $item): string => $item['label'], $group['items']))
        ->merge(collect($t['tech_groups'])->flatMap(fn (array $group): array => $group['items']))
        ->unique()
        ->values()
        ->all();
    $cvPerson = [...\App\Support\StructuredData::person($locale), 'jobTitle' => $t['role'], 'description' => $cvDescription, 'email' => 'kayacekovic@gmail.com', 'knowsAbout' => $cvSkills];
    $cvJsonLd = \App\Support\StructuredData::script(
        \App\Support\StructuredData::webPage('ProfilePage', $cvUrl, $t['meta_title'], \App\Support\Seo::metaDescription($cvDescription), [
            'mainEntity' => $cvPerson,
            'breadcrumb' => ['@id' => $cvUrl.'#breadcrumb'],
        ]),
        \App\Support\StructuredData::breadcrumbs($cvUrl, [[__('brand.home_crumb', [], $locale), \App\Support\Seo::route('home', [], $locale)], [$t['meta_title'], $cvUrl]]),
        $cvPerson,
        [...\App\Support\StructuredData::website($locale), 'description' => \App\Support\Seo::metaDescription($cvDescription)],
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
    <link rel="manifest" href="{{ url('/site.webmanifest') }}">
    @if (\App\Models\Post::arePublic())<link rel="alternate" type="application/rss+xml" title="{{ __('brand.feed_title') }}" href="{{ \App\Support\Seo::route('feed') }}">@endif
    <title>{{ $t['meta_title'] }}</title>
    <meta name="description" content="{{ \App\Support\Seo::metaDescription($cvDescription) }}">
    <meta name="author" content="Timurhan Kaya">
    <meta name="robots" content="noindex,follow">
    <link rel="canonical" href="{{ $cvUrl }}">
    @foreach ($alternateUrls as $hreflang => $href)
        <link rel="alternate" hreflang="{{ $hreflang }}" href="{{ $href }}">
    @endforeach
    <meta property="og:type" content="profile">
    <meta property="og:title" content="{{ $t['meta_title'] }}">
    <meta property="og:description" content="{{ \App\Support\Seo::metaDescription($cvDescription) }}">
    <meta property="og:url" content="{{ $cvUrl }}">
    <meta property="og:image" content="{{ \App\Support\Seo::imageUrl('og-cv.png') }}">
    <meta property="og:site_name" content="{{ \App\Support\Seo::siteName() }}">
    <meta property="og:locale" content="{{ \App\Support\Seo::ogLocale($locale) }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:site" content="@_tkaya">
    <meta name="twitter:creator" content="@_tkaya">
    <meta name="twitter:title" content="{{ $t['meta_title'] }}">
    <meta name="twitter:description" content="{{ \App\Support\Seo::metaDescription($cvDescription) }}">
    <meta name="twitter:image" content="{{ \App\Support\Seo::imageUrl('og-cv.png') }}">
    {!! $cvJsonLd !!}
    @if ($ats)
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; color: #111; background: #f3f3f3; font: 11pt/1.45 Arial, sans-serif; }
        .ats-page { max-width: 210mm; margin: 24px auto; padding: 14mm; background: #fff; }
        .ats-page h1 { margin: 0; font-size: 24pt; line-height: 1.2; }
        .ats-role { margin: 4px 0 10px; font-size: 13pt; }
        .ats-contact { font-style: normal; font-size: 10pt; overflow-wrap: anywhere; }
        .ats-contact p { margin: 2px 0; }
        .ats-page a { color: inherit; }
        .ats-page section { margin-top: 20px; }
        .ats-page h2 { margin: 0 0 8px; padding-bottom: 3px; border-bottom: 1px solid #777; font-size: 13pt; }
        .ats-page h3 { margin: 12px 0 3px; font-size: 11pt; }
        .ats-page p { margin: 4px 0; }
        .ats-page ul { margin: 5px 0 12px; padding-left: 20px; }
        .ats-page li { margin: 3px 0; }
        .ats-controls { max-width: 210mm; margin: 20px auto; padding: 0 16px; display: flex; flex-wrap: wrap; gap: 16px; align-items: center; font: 14px Arial, sans-serif; }
        .ats-controls button { padding: 8px 14px; cursor: pointer; }
        @media (max-width: 600px) { .ats-page { margin: 0; padding: 24px 18px; } }
        @media print {
            @page { size: A4; margin: 14mm; }
            body { background: #fff; font-size: 10.5pt; line-height: 1.35; }
            .ats-page { max-width: none; margin: 0; padding: 0; }
            .ats-page section { margin-top: 14px; }
            .ats-page h3 { margin-top: 8px; }
            .ats-page li { margin-block: 2px; }
            .ats-controls { display: none; }
            .ats-page section { margin-top: 12px; }
            .ats-page h3 { margin-top: 8px; }
            .ats-page ul { margin: 3px 0 4px; }
            .ats-page li { margin: 1px 0; }
            .ats-page p { margin: 2px 0; }
            h1, h2, h3 { break-after: avoid; }
            p, li { orphans: 2; widows: 2; }
        }
    </style>
    @else
    <link rel="stylesheet" href="{{ asset('fonts/typography.css') }}">
    <style>
        :root {
            --ink: #131418;
            --ink-secondary: #42464f;
            --ink-muted: #626874;
            --accent: #ff7a1a;
            --accent-soft: #fff0e5;
            --surface: #ffffff;
            --surface-alt: #f4f5f7;
            --border: #d4d7dd;
            --border-light: #e7e9ed;
        }

        *, *::before, *::after { margin: 0; padding: 0; box-sizing: border-box; }

        html {
            font-size: 12.5px;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        body {
            font-family: 'Geist', -apple-system, BlinkMacSystemFont, sans-serif;
            color: var(--ink);
            background: #0a0a0b;
            line-height: 1.45;
        }

        /* ---- Page ---- */
        .page {
            width: 210mm;
            min-height: 297mm;
            margin: 20px auto;
            padding: 6mm 8mm;
            background: var(--surface);
            box-shadow: 0 4px 24px rgba(0,0,0,.08);
            position: relative;
            display: flex;
            flex-direction: column;
        }

        .page::before { display: none; }

        /* ---- Header ---- */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            padding-bottom: 3.5mm;
            border-bottom: .5mm solid var(--ink);
        }

        .name {
            font-size: 2.6rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            line-height: 1;
        }

        .title-role {
            margin-top: 1mm;
            font-size: 1rem;
            font-weight: 600;
            color: var(--accent);
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }

        .header-right {
            display: grid;
            grid-template-columns: repeat(2, auto);
            justify-content: end;
            gap: 1.5mm 4mm;
        }

        .contact-item {
            font-size: 0.82rem;
            font-weight: 500;
            color: var(--ink-secondary);
            display: flex;
            align-items: center;
            gap: 1.5mm;
            text-decoration: none;
            transition: color 0.15s ease;
        }

        .contact-item:hover {
            color: var(--accent);
        }

        .contact-item .label {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 0.62rem;
            font-weight: 600;
            color: var(--ink-muted);
            text-transform: uppercase;
            letter-spacing: 0.06em;
            transition: color 0.15s ease;
        }

        .contact-item:hover .label {
            color: var(--accent);
            opacity: 0.8;
        }

        /* ---- Columns ---- */
        .columns {
            display: flex;
            gap: 5mm;
            margin-top: 3.5mm;
            flex: 1;
            min-height: 0;
        }

        .col-main {
            flex: 1;
            min-width: 0;
        }

        .col-side {
            width: 53mm;
            flex-shrink: 0;
        }

        /* ---- Section ---- */
        .section { margin-bottom: 2.8mm; }
        .section:last-child { margin-bottom: 0; }

        .section-title {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: var(--ink);
            padding-bottom: 1.5mm;
            border-bottom: .2mm solid var(--border);
            margin-bottom: 2.5mm;
            display: flex;
            align-items: center;
            gap: 1.5mm;
        }

        .section-title::before {
            content: '';
            display: inline-block;
            width: 2mm;
            height: 2mm;
            background: var(--accent);
            border-radius: .4mm;
            flex-shrink: 0;
        }

        /* ---- Experience ---- */
        .exp-entry { margin-bottom: 3mm; }
        .exp-entry:last-child { margin-bottom: 0; }

        .exp-header {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
        }

        .exp-role {
            font-size: 1.02rem;
            font-weight: 700;
            line-height: 1.2;
        }

        .exp-period {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 0.7rem;
            font-weight: 500;
            color: var(--ink-muted);
            white-space: nowrap;
        }

        .exp-company {
            font-size: 0.92rem;
            font-weight: 600;
            color: var(--accent);
            margin-top: 0.2mm;
        }

        .exp-meta {
            font-size: 0.78rem;
            color: var(--ink-muted);
            line-height: 1.1;
        }

        .exp-bullets {
            list-style: none;
            margin-top: 0.8mm;
        }

        .exp-bullets li {
            font-size: 0.86rem;
            color: var(--ink-secondary);
            line-height: 1.5;
            padding-left: 3mm;
            position: relative;
            margin-bottom: 0.6mm;
        }

        .exp-bullets li::before {
            content: '▸';
            position: absolute;
            left: 0;
            color: var(--accent);
            font-size: 0.75rem;
        }

        /* ---- Summary ---- */
        .summary-text {
            font-size: 0.9rem;
            color: var(--ink-secondary);
            line-height: 1.55;
        }

        /* ---- Skills ---- */
        .skill-group { margin-bottom: 1.8mm; }
        .skill-group:last-child { margin-bottom: 0; }

        .skill-group-title {
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--ink);
            margin-bottom: 1mm;
        }

        .skill-item { margin-bottom: 1mm; }
        .skill-item:last-child { margin-bottom: 0; }

        .skill-label-row {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
        }

        .skill-label {
            font-size: 0.75rem;
            color: var(--ink-secondary);
            font-weight: 500;
        }

        .cv-technologies .skill-group-title { margin-bottom: 0.3mm; }

        /* ---- Education ---- */
        .edu-item { margin-bottom: 1.8mm; }
        .edu-item:last-child { margin-bottom: 0; }

        .edu-title {
            font-size: 0.82rem;
            font-weight: 700;
            line-height: 1.25;
        }

        .edu-subtitle {
            font-size: 0.75rem;
            color: var(--ink-muted);
            margin-top: 0.1mm;
        }

        .tag {
            font-family: 'IBM Plex Mono', monospace;
            font-size: 0.6rem;
            font-weight: 600;
            color: var(--accent);
            background: var(--accent-soft);
            padding: 0.2mm 1.4mm;
            border-radius: 0.6mm;
            white-space: nowrap;
        }

        /* ---- Projects ---- */
        .project-compact { margin-bottom: 3.5mm; }
        .project-compact:last-child { margin-bottom: 0; }

        .project-name {
            font-size: 0.85rem;
            font-weight: 700;
        }

        .project-name a { color: inherit; text-decoration: underline; text-decoration-color: var(--accent); text-underline-offset: 0.6mm; }

        .project-desc {
            font-size: 0.76rem;
            color: var(--ink-muted);
            line-height: 1.45;
            margin-top: 0.3mm;
        }

        /* ---- Interests ---- */
        .interests-list {
            display: flex;
            flex-wrap: wrap;
            gap: 1mm;
        }

        .interest-tag {
            font-size: 0.7rem;
            font-weight: 500;
            color: var(--ink-secondary);
            background: var(--surface-alt);
            border: .18mm solid var(--border-light);
            border-radius: 0.8mm;
            padding: 0.45mm 1.6mm;
        }

        /* ---- Print Optimization ---- */
        @media print {
            @page {
                size: A4;
                margin: 0;
            }
            html {
                font-size: 12px; /* Slightly shrink to fit 1 page */
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            body { background: white; margin: 0; padding: 0; }
            .page {
                margin: 0;
                box-shadow: none;
                width: 210mm;
                min-height: 297mm;
                padding: 6mm 8mm;
            }
            .page::before { display: none !important; }
            *, *::before, *::after {
                animation: none !important;
                transition: none !important;
                text-shadow: none !important;
                filter: none !important;
            }
            .no-print { display: none !important; }
            /* Use system fonts for print to avoid embedding large web fonts */
            body, .page {
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif !important;
                font-variation-settings: normal;
                font-feature-settings: normal;
            }
            .section-title, .tag, .exp-period, .contact-item .label {
                font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace !important;
                font-variation-settings: normal;
                font-feature-settings: normal;
            }
        }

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
            transition: transform .15s, box-shadow .15s;
        }
        .print-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 28px rgba(0,0,0,.28);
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
            .page {
                width: min(210mm, calc(100% - 24px));
                min-height: 0;
                margin: 12px auto;
                padding: 24px 18px;
            }
            .header { flex-direction: column; align-items: flex-start; gap: 14px; }
            .header-right { grid-template-columns: repeat(2, minmax(0, 1fr)); width: 100%; }
            .contact-item { flex-wrap: wrap; row-gap: 1px; overflow-wrap: anywhere; }
            .columns { flex-direction: column; }
            .col-side { width: auto; }
            .exp-header { flex-wrap: wrap; gap: 4px 12px; }
        }

        /* ---- Header Info Layout Update ---- */
        /* Group 1: Email + Location */
        /* Group 2: LinkedIn + GitHub */
        /* Group 3: Web */
        .info-col {
            display: flex;
            flex-direction: column;
            gap: 0.8mm;
        }
    </style>
    @endif
</head>
<body>

@if ($ats)
    @include('pages.partials.cv-ats')
@else
<nav class="cv-controls no-print" aria-label="{{ $locale === 'tr' ? 'CV seçenekleri' : 'CV options' }}">
    <a href="{{ $cvUrl }}?ats=1">{{ $locale === 'tr' ? 'ATS sürümü' : 'ATS version' }}</a>
    <a href="{{ \App\Support\Seo::route('cover-letter', [], $locale) }}">{{ $tx(data_get($content, 'cover_letter.title')) }}</a>
    <button class="print-btn" onclick="window.print()">{{ $t['print_btn'] }}</button>
</nav>

<div class="page">
    <header class="header">
        <div>
            <h1 class="name">Timurhan Kaya</h1>
            <p class="title-role">{{ $t['role'] }}</p>
        </div>
        <div class="header-right">
            <!--email_off--><a href="mailto:kayacekovic@gmail.com" class="contact-item">
                <span class="label">{{ $t['email_label'] }}</span> kayacekovic@gmail.com
            </a><!--/email_off-->
            <a href="https://linkedin.com/in/timurhan-kaya" target="_blank" class="contact-item">
                <span class="label">LinkedIn</span> /in/timurhan-kaya
            </a>
            <span class="contact-item">
                <span class="label" style="color: var(--ink-muted);">{{ $t['loc_label'] }}</span> {{ $t['loc_value'] }}
            </span>
            <a href="https://github.com/timurhankaya" target="_blank" class="contact-item">
                <span class="label">GitHub</span> @timurhankaya
            </a>
            <a href="https://x.com/_tkaya" target="_blank" rel="me noopener noreferrer" class="contact-item">
                <span class="label">X</span> @_tkaya
            </a>
            <a href="https://timurhankaya.dev" target="_blank" class="contact-item" style="grid-column: 1 / -1; justify-self: end;">
                <span class="label">Web</span> timurhankaya.dev
            </a>
        </div>
    </header>

    <div class="columns">
        <div class="col-main">
            <div class="section">
                <div class="section-title">{{ $t['profile_title'] }}</div>
                <p class="summary-text">{{ $t['profile_text'] }}</p>
            </div>

            <div class="section">
                <div class="section-title">{{ $t['exp_title'] }}</div>

                @foreach($t['exp_items'] as $index => $exp)
                <div class="exp-entry" {!! $loop->last ? 'style="margin-bottom:0;"' : '' !!}>
                    <div class="exp-header">
                        <span class="exp-role">{{ $exp['role'] }}</span>
                        <span class="exp-period" {!! $index === 0 ? 'style="font-weight: 700; color: var(--ink);"' : '' !!}>{{ $exp['period'] }}</span>
                    </div>
                    <div class="exp-company">{{ $exp['company'] }}</div>
                    @if ($exp['meta'] !== '')<div class="exp-meta">{{ $exp['meta'] }}</div>@endif
                    <ul class="exp-bullets">
                        @foreach($exp['bullets'] as $bullet)
                        <li>{{ $bullet }}</li>
                        @endforeach
                    </ul>
                </div>
                @endforeach
            </div>

            <div class="section">
                <div class="section-title">{{ $t['projects_title'] }}</div>

                @foreach($t['projects'] as $proj)
                <div class="project-compact">
                    <span class="project-name">@if ($proj['url'])<a href="{{ $proj['url'] }}">{{ $proj['name'] }}</a>@else{{ $proj['name'] }}@endif</span> <span class="tag">{{ $proj['tag'] }}</span>
                    <p class="project-desc">{{ $proj['desc'] }}</p>
                </div>
                @endforeach
            </div>
        </div>

        <div class="col-side">
            @if ($t['tech_groups'])
            <div class="section cv-technologies">
                <div class="section-title">{{ $t['tech_title'] }}</div>
                @foreach ($t['tech_groups'] as $group)
                <div class="skill-group">
                    <div class="skill-group-title">{{ $group['title'] }}</div>
                    <p class="skill-label">{{ implode(', ', $group['items']) }}</p>
                </div>
                @endforeach
            </div>
            @endif

            <div class="section">
                <div class="section-title">{{ $t['skills_title'] }}</div>
                @foreach($t['skill_groups'] as $group)
                <div class="skill-group">
                    <div class="skill-group-title">{{ $group['title'] }}</div>
                    @foreach($group['items'] as $item)
                    <div class="skill-item">
                        <span class="skill-label">{{ $item['label'] }}</span>
                    </div>
                    @endforeach
                </div>
                @endforeach
            </div>

            <div class="section">
                <div class="section-title">{{ $t['edu_title'] }}</div>
                @foreach($t['education_items'] as $edu)
                <div class="edu-item">
                    <div class="edu-title">{{ $edu['title'] }}</div>
                    <div class="edu-subtitle">{{ $edu['subtitle'] }}</div>
                </div>
                @endforeach
            </div>


            @if ($t['awards'])
            <div class="section cv-awards">
                <div class="section-title">{{ $t['awards_title'] }}</div>
                @foreach ($t['awards'] as $award)
                <div class="edu-item">
                    <div class="edu-title">{{ $award['title'] }} · {{ $award['year'] }}</div>
                    <p class="edu-subtitle">{{ $award['body'] }}</p>
                </div>
                @endforeach
            </div>
            @endif

            <div class="section">
                <div class="section-title">{{ $t['int_title'] }}</div>
                <div class="interests-list">
                    @foreach($t['interests'] as $interest)
                    <span class="interest-tag">{{ $interest }}</span>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</div>

@endif
</body>
</html>
