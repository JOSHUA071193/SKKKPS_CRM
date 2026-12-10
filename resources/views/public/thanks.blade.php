@extends('public.layout')

@section('title', 'Terima kasih')

@section('content')
<section class="hero hero--thanks">
    <div class="container narrow">
        <div class="card center">
            <div class="check-icon" aria-hidden="true">✓</div>
            <h1>Terima kasih, {{ $name }}!</h1>
            <p class="lead">
                Data Anda sudah kami terima. Tim PMB {{ config('crm.school_short') }} akan mengirimkan
                informasi sekolah dan undangan acara melalui WhatsApp.
            </p>
            <p>Agar pesan kami tidak masuk ke spam, silakan sapa kami lebih dulu:</p>
            <a class="btn btn--wa" href="{{ $waUrl }}" target="_blank" rel="noopener">
                Konfirmasi via WhatsApp
            </a>
            <p class="muted small">
                <a href="{{ config('crm.website_url') }}">Kembali ke website sekolah</a>
            </p>
        </div>
    </div>
</section>
@endsection
