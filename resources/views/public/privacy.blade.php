@extends('public.layout')

@section('title', 'Kebijakan Privasi')

@section('content')
<section class="page">
    <div class="container narrow">
        <div class="card prose">
            <h1>Kebijakan Privasi</h1>
            @include('public.partials.privacy-content')
            <p><a href="{{ route('lead.create') }}">&larr; Kembali ke formulir</a></p>
        </div>
    </div>
</section>
@endsection
