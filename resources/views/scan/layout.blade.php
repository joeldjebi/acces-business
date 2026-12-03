<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#ffffff">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Scanner') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root { --ink: #1d1d1f; --muted: #6e6e73; --line: rgba(0, 0, 0, .08); --soft: #f5f5f7; --blue: #0071e3; --green: #248a3d; --red: #d70015; --orange: #c93400; }
        * { box-sizing: border-box; }
        html, body { height: 100%; }
        body { background: #fff; color: var(--ink); font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", "Helvetica Neue", Helvetica, Arial, sans-serif; font-size: 16px; letter-spacing: -.01em; margin: 0; -webkit-font-smoothing: antialiased; }
        a { color: var(--blue); text-decoration: none; }
        .wrap { margin: 0 auto; max-width: 520px; min-height: 100%; padding: calc(16px + env(safe-area-inset-top)) 20px calc(24px + env(safe-area-inset-bottom)); }
        .top { align-items: center; display: flex; justify-content: space-between; margin-bottom: 18px; }
        .brand { align-items: center; display: flex; font-weight: 600; gap: 10px; }
        .brand-mark { align-items: center; background: var(--ink); border-radius: 9px; color: #fff; display: flex; height: 32px; justify-content: center; width: 32px; }
        h1 { font-size: 1.9rem; font-weight: 700; letter-spacing: -.035em; line-height: 1.1; margin: 4px 0 8px; }
        .muted { color: var(--muted); }
        .field { margin-bottom: 14px; }
        .field label { display: block; font-size: .85rem; font-weight: 500; margin-bottom: 6px; }
        .field input { background: #fff; border: 1px solid #d2d2d7; border-radius: 12px; color: var(--ink); font: inherit; height: 50px; padding: 0 14px; width: 100%; }
        .field input:focus { border-color: var(--blue); box-shadow: 0 0 0 4px rgba(0, 113, 227, .18); outline: 0; }
        .btn { align-items: center; background: var(--blue); border: 0; border-radius: 980px; color: #fff; cursor: pointer; display: inline-flex; font: inherit; font-weight: 500; gap: 8px; height: 50px; justify-content: center; padding: 0 22px; width: 100%; }
        .btn:hover { background: #0077ed; color: #fff; }
        .btn-ghost { background: rgba(118, 118, 128, .12); color: var(--ink); }
        .btn-ghost:hover { background: rgba(118, 118, 128, .2); color: var(--ink); }
        .link-btn { background: none; border: 0; color: var(--blue); cursor: pointer; font: inherit; padding: 6px 0; }
        .error { background: rgba(255, 59, 48, .1); border-radius: 12px; color: #b00012; font-size: .9rem; margin-bottom: 14px; padding: 12px 14px; }
        .notice { background: rgba(52, 199, 89, .12); border-radius: 12px; color: #1b6d31; font-size: .9rem; margin-bottom: 14px; padding: 12px 14px; }
    </style>
    @stack('styles')
</head>
<body>
    @yield('content')
    @stack('scripts')
</body>
</html>
