<!DOCTYPE html>
<html lang="en" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex">
    <title>@yield('title'), Where's Your Other Shoe</title>
    <meta name="theme-color" content="@yield('colour', '#2a1a5e')">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta name="apple-mobile-web-app-title" content="Other Shoe">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body @hasSection('theme') data-theme="@yield('theme')" @endif class="bg-white font-sans text-neutral-950">
    @yield('body')
</body>
</html>
