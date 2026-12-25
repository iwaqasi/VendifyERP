<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ config('app.name', 'VendifyERP') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('img/vendify-logo-mark.png') }}">
    <style>
        :root {
            --vf-navy: #0B1220;
            --vf-primary: #0F766E;
            --vf-accent: #06B6D4;
            --vf-bg: #F8FAFC;
            --vf-card: #FFFFFF;
            --vf-text: #1E293B;
            --vf-muted: #64748B;
            --vf-border: #E2E8F0;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            background: var(--vf-bg);
            color: var(--vf-text);
            line-height: 1.7;
        }
        .legal-header {
            background: linear-gradient(135deg, #0B1220 0%, #132238 100%);
            color: #fff;
            padding: 20px 24px;
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }
        .legal-header-inner {
            max-width: 960px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }
        .legal-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #fff;
            text-decoration: none;
            font-weight: 700;
            font-size: 18px;
        }
        .legal-brand img { width: 32px; height: 32px; }
        .legal-nav {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            font-size: 14px;
        }
        .legal-nav a {
            color: #CBD5E1;
            text-decoration: none;
            padding: 6px 12px;
            border-radius: 6px;
            transition: background 0.15s, color 0.15s;
        }
        .legal-nav a:hover, .legal-nav a.active {
            background: rgba(6, 182, 212, 0.18);
            color: #fff;
        }
        .legal-main {
            max-width: 960px;
            margin: 32px auto 64px;
            padding: 0 20px;
        }
        .legal-card {
            background: var(--vf-card);
            border: 1px solid var(--vf-border);
            border-radius: 14px;
            padding: 36px 40px;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.04);
        }
        .legal-meta {
            color: var(--vf-muted);
            font-size: 13px;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--vf-border);
        }
        h1 { margin: 0 0 8px; font-size: 28px; color: var(--vf-navy); }
        h2 { margin: 28px 0 10px; font-size: 18px; color: var(--vf-navy); }
        p, li { font-size: 15px; color: #334155; }
        ul { padding-left: 22px; }
        .legal-footer {
            text-align: center;
            color: var(--vf-muted);
            font-size: 13px;
            margin-top: 28px;
        }
        .legal-footer a { color: var(--vf-primary); text-decoration: none; margin: 0 8px; }
        @media (max-width: 640px) {
            .legal-card { padding: 24px 20px; }
        }
    </style>
</head>
<body>
    <header class="legal-header">
        <div class="legal-header-inner">
            <a href="{{ url('/') }}" class="legal-brand">
                <img src="{{ asset('img/vendify-logo-mark.png') }}" alt="{{ config('app.name') }}">
                <span>{{ config('app.name', 'VendifyERP') }}</span>
            </a>
            <nav class="legal-nav">
                <a href="{{ route('legal.terms') }}" class="{{ $active === 'terms' ? 'active' : '' }}">Terms &amp; Conditions</a>
                <a href="{{ route('legal.privacy') }}" class="{{ $active === 'privacy' ? 'active' : '' }}">Privacy Policy</a>
                <a href="{{ route('legal.program') }}" class="{{ $active === 'program' ? 'active' : '' }}">Program Policy</a>
                <a href="{{ route('login') }}">Sign In</a>
            </nav>
        </div>
    </header>

    <main class="legal-main">
        <article class="legal-card">
            <h1>{{ $title }}</h1>
            <div class="legal-meta">
                Effective Date: {{ $effectiveDate ?? 'December 2026' }} &middot; Operated by Arksoft Solutions ({{ config('app.name', 'VendifyERP') }})
            </div>

            {!! $contentHtml !!}
        </article>

        <div class="legal-footer">
            &copy; {{ date('Y') }} {{ config('app.name', 'VendifyERP') }} by Arksoft Solutions. All rights reserved.
            &middot; <a href="{{ route('legal.terms') }}">Terms &amp; Conditions</a>
            &middot; <a href="{{ route('legal.privacy') }}">Privacy Policy</a>
            &middot; <a href="{{ route('legal.program') }}">Program Policy</a>
        </div>
    </main>
</body>
</html>
