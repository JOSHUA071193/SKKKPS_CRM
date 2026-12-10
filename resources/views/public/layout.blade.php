<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Info PMB') · {{ config('crm.school_short') }}</title>
    <meta name="description" content="Informasi Penerimaan Murid Baru {{ config('crm.school_name') }}: TK, SD, SMP, SMA. Daftarkan diri untuk Open House dan KK Fair.">
    <meta name="theme-color" content="#0b2a4a">
    <link rel="stylesheet" href="{{ asset('css/landing.css') }}?v=15">
    @stack('head')
</head>
<body>
    <header class="topbar">
        <div class="container topbar__inner">
            <a class="brand" href="{{ config('crm.website_url') }}">
                <img src="{{ asset('images/logo.png') }}" alt="" class="brand__logo" onerror="this.style.display='none'">
                <span class="brand__text">
                    <strong>{{ config('crm.school_short') }}</strong>
                    <small>Sekolah Kristen Kalam Kudus Pematangsiantar</small>
                </span>
            </a>
            <a class="topbar__link" href="{{ config('crm.website_url') }}">PMB 2027-2028</a>
        </div>
    </header>

    <main>
        @yield('content')
    </main>

    <footer class="footer">
        <div class="container">
            <p>&copy; {{ date('Y') }} {{ config('crm.school_name') }}</p>
        </div>
    </footer>
</body>
</html>
