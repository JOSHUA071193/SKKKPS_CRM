@extends('public.layout')

@section('title', 'Info Penerimaan Murid Baru')

@section('content')
@php
    $oldLevels = old('levels', $preselectedLevels);
    $oldHeardFrom = (array) old('heard_from', []);
    // Nilai lama disimpan sebagai 62xxx; tampilkan tanpa 62 karena prefix +62 sudah tertulis.
    $oldWhatsapp = preg_replace('/^62/', '', (string) old('whatsapp'));
@endphp

<section class="hero hero--landing">
    {{-- Hiasan geometris khusus HP (di desktop diganti gambar latar hero-bg.jpg) --}}
    <svg class="deco deco--top" viewBox="0 0 130 96" aria-hidden="true">
        <circle cx="118" cy="0" r="46" fill="#1d63bd"/>
        <path d="M18 0h58v66a29 29 0 0 1-58 0Z" fill="#01254f"/>
        <circle cx="100" cy="30" r="20" fill="#0a5cc0"/>
    </svg>
    <svg class="deco deco--bottom" viewBox="0 0 400 150" preserveAspectRatio="xMidYMax slice" aria-hidden="true">
        <circle cx="30" cy="150" r="78" fill="#e0040b"/>
        <circle cx="96" cy="160" r="52" fill="#c9d6ea"/>
        <path d="M150 150a38 38 0 0 1 76 0Z" fill="#01254f"/>
        <circle cx="188" cy="74" r="28" fill="#2a78c8"/>
        <rect x="240" y="44" width="62" height="130" rx="31" fill="#01254f"/>
        <rect x="306" y="80" width="62" height="100" rx="31" fill="#2a78c8"/>
        <path d="M346 58a26 26 0 0 1 26-26v26Z" fill="#e0040b"/>
    </svg>

    <div class="container hero__grid">
        <div class="hero__copy">

            <span class="eyebrow">Penerimaan Murid Baru</span>
            <h1>Kenali lebih dekat <span>Sekolah Kristen Kalam Kudus</span> Pematangsiantar</h1>
            <p class="subhead">Temukan potensi terbaik anak bersama Sekolah Kristen Kalam Kudus Pematangsiantar.</p>
            <p class="lead">
                Isi formulir singkat ini untuk mendapatkan informasi sekolah, program pembelajaran,
                undangan <strong>Open House</strong> dan <strong>KK Fair</strong>,
                serta konsultasi PMB melalui WhatsApp.
            </p>

            <svg class="deco-divider" viewBox="0 0 72 32" aria-hidden="true">
                <path d="M0 2h34a17 17 0 0 1-34 0Z" fill="#c9d6ea"/>
                <circle cx="56" cy="16" r="15" fill="#e0040b"/>
            </svg>
        </div>

        {{-- Desktop: di kolom kiri di bawah teks pengantar. HP: di bawah formulir (lihat grid-template-areas di CSS) --}}
        <section class="why" aria-labelledby="why-title">
            <h2 id="why-title">Why <span>Kalam Kudus?</span></h2>
            <ul class="why__list">
                <li>
                    <svg class="why__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6.5C10 5 7 4.5 3 5v13c4-.5 7 0 9 1.5m0-13c2-1.5 5-2 9-1.5v13c-4-.5-7 0-9 1.5m0-13v13"/></svg>
                    <div>
                        <strong>Student-Centered Development</strong>
                        <span>Mengembangkan potensi murid secara holistik.</span>
                    </div>
                </li>
                <li>
                    <svg class="why__icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="5.5" r="2.5"/><path d="M12 12c-1.5-1-3.5-1.5-6-1.2v8.2c2.5-.3 4.5.2 6 1.2m0-8.2c1.5-1 3.5-1.5 6-1.2v8.2c-2.5-.3-4.5.2-6 1.2m0-8.2v8.2"/></svg>
                    <div>
                        <strong>Empowered Educators</strong>
                        <span>Menghadirkan pendidik yang terus bertumbuh dan berdampak.</span>
                    </div>
                </li>
                <li>
                    <svg class="why__icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 3 7.5l9 4.5 9-4.5L12 3Z"/><path d="m3 12 9 4.5 9-4.5"/><path d="m3 16.5 9 4.5 9-4.5"/></svg>
                    <div>
                        <strong>Integrated Learning System</strong>
                        <span>Pembelajaran relevan, terintegrasi dengan nilai Kristiani.</span>
                    </div>
                </li>
            </ul>
        </section>

        <div class="card form-card" id="form">
            <h2>Mulai Perjalanan Pendidikan Anak Anda</h2>
            <p class="muted">Kolom bertanda <span class="req">*</span> wajib diisi.</p>

            @if ($errors->any())
                <div class="alert" role="alert">Mohon periksa kembali isian Anda.</div>
            @endif

            <form method="POST" action="{{ route('lead.store') }}" novalidate>
                @csrf

                {{-- Honeypot anti-spam (disembunyikan dari pengunjung) --}}
                <div class="hp" aria-hidden="true">
                    <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                @foreach (['src', 'utm_source', 'utm_medium', 'utm_campaign'] as $key)
                    <input type="hidden" name="{{ $key }}" value="{{ $tracking[$key] ?? '' }}">
                @endforeach

                <div class="field">
                    <label for="parent_name">Nama orang tua / wali <span class="req">*</span></label>
                    <input id="parent_name" name="parent_name" type="text" value="{{ old('parent_name') }}" autocomplete="name" required maxlength="120">
                    @error('parent_name') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="whatsapp">Nomor WhatsApp <span class="req">*</span></label>
                    <div class="input-group @error('whatsapp') is-invalid @enderror">
                        <span class="input-group__prefix" aria-hidden="true">+62</span>
                        <input id="whatsapp" name="whatsapp" type="tel" inputmode="numeric" placeholder="812 3456 7890"
                               value="{{ $oldWhatsapp }}" autocomplete="tel-national" required maxlength="16"
                               aria-describedby="whatsapp-help">
                    </div>
                    <p id="whatsapp-help" class="hint">Tanpa angka 0 di depan, contoh: 812 3456 7890.</p>
                    @error('whatsapp') <p class="error">{{ $message }}</p> @enderror
                </div>

                <fieldset class="field">
                    <legend>
                        Jenjang yang diminati <span class="req">*</span>
                        <span class="info" tabindex="0" aria-label="Boleh pilih lebih dari satu">
                            i<span class="tip" role="tooltip">Boleh pilih lebih dari satu, misalnya untuk kakak dan adik.</span>
                        </span>
                    </legend>
                    <div class="chips">
                        @foreach ($levels as $code => $label)
                            <label class="chip">
                                <input type="checkbox" name="levels[]" value="{{ $code }}" @checked(in_array($code, (array) $oldLevels, true))>
                                <span class="chip__label">{{ $label }}</span>
                                @if (! empty($levelHints[$code]))
                                    <span class="tip" role="tooltip">{{ $levelHints[$code] }}</span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                    <p class="hint">Boleh pilih lebih dari satu.</p>
                    @error('levels') <p class="error">{{ $message }}</p> @enderror
                    @error('levels.*') <p class="error">{{ $message }}</p> @enderror
                </fieldset>

                <div class="field">
                    <label for="school_year">Tahun ajaran yang dituju <span class="req">*</span></label>
                    <select id="school_year" name="school_year" required>
                        <option value="">— Pilih tahun ajaran —</option>
                        @foreach ($schoolYears as $value => $label)
                            <option value="{{ $value }}" @selected(old('school_year') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('school_year') <p class="error">{{ $message }}</p> @enderror
                </div>

                <div class="field">
                    <label for="current_school">Asal sekolah saat ini</label>
                    <input id="current_school" name="current_school" type="text" value="{{ old('current_school') }}" maxlength="150"
                           placeholder='Isi "-" jika belum bersekolah'>
                    @error('current_school') <p class="error">{{ $message }}</p> @enderror
                </div>

                <fieldset class="field">
                    <legend>Saya tertarik menghadiri</legend>
                    <label class="check">
                        <input type="checkbox" name="interest_open_house" value="1" @checked(old('_token') ? old('interest_open_house') : true)>
                        <span>Open House</span>
                    </label>
                    <label class="check">
                        <input type="checkbox" name="interest_kk_fair" value="1" @checked(old('interest_kk_fair'))>
                        <span>KK Fair</span>
                    </label>
                </fieldset>

                <fieldset class="field">
                    <legend>Tahu {{ config('crm.school_short') }} dari</legend>
                    <p class="hint hint--top">Boleh pilih lebih dari satu.</p>
                    <div class="option-list">
                        @foreach ($heardFromOptions as $code => $option)
                            <label class="option">
                                <input type="checkbox" name="heard_from[]" value="{{ $code }}"
                                       @checked(in_array($code, $oldHeardFrom, true))
                                       @if ($code === 'lainnya') data-toggle-other @endif>
                                <span>
                                    <strong>{{ $option['label'] }}</strong>
                                    @if (! empty($option['desc']))
                                        <small>{{ $option['desc'] }}</small>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <div class="field other-field" id="heard-from-other-field" @unless (in_array('lainnya', $oldHeardFrom, true)) hidden @endunless>
                        <label for="heard_from_other">Sebutkan lainnya <span class="req">*</span></label>
                        <input id="heard_from_other" name="heard_from_other" type="text" value="{{ old('heard_from_other') }}" maxlength="150"
                               placeholder="Contoh: brosur di gereja">
                    </div>
                    @error('heard_from') <p class="error">{{ $message }}</p> @enderror
                    @error('heard_from.*') <p class="error">{{ $message }}</p> @enderror
                    @error('heard_from_other') <p class="error">{{ $message }}</p> @enderror
                </fieldset>

                <label class="check consent">
                    <input type="checkbox" id="privacy_accepted" name="privacy_accepted" value="1" @checked(old('privacy_accepted')) required>
                    <span>Saya menyetujui <a href="{{ route('privacy') }}" data-open-privacy>Kebijakan Privasi</a> {{ config('crm.school_short') }}. <span class="req">*</span></span>
                </label>
                @error('privacy_accepted') <p class="error">{{ $message }}</p> @enderror

                <label class="check consent">
                    <input type="checkbox" name="consent_whatsapp" value="1" @checked(old('consent_whatsapp')) required>
                    <span>Saya bersedia menerima informasi PMB dan undangan acara melalui WhatsApp, dan dapat berhenti kapan saja dengan membalas <strong>STOP</strong>. <span class="req">*</span></span>
                </label>
                @error('consent_whatsapp') <p class="error">{{ $message }}</p> @enderror

                <button type="submit" class="btn btn--primary btn--block">Kirim &amp; dapatkan informasi</button>

                <p class="muted small center">
                    Sudah siap mendaftar? <a href="{{ config('crm.pmb_url') }}">Langsung ke formulir PMB</a>
                </p>
            </form>
        </div>
    </div>
</section>

{{-- Popup Kebijakan Privasi --}}
<dialog id="privacy-dialog" class="modal" aria-labelledby="privacy-title">
    <div class="modal__header">
        <h2 id="privacy-title">Kebijakan Privasi</h2>
        <button type="button" class="modal__close" data-close-privacy aria-label="Tutup">&times;</button>
    </div>
    <div class="modal__body prose">
        @include('public.partials.privacy-content')
    </div>
    <div class="modal__footer">
        <button type="button" class="btn btn--ghost" data-close-privacy>Tutup</button>
        <button type="button" class="btn btn--primary" data-accept-privacy>Saya setuju</button>
    </div>
</dialog>

<script>
(function () {
    // Popup kebijakan privasi
    var dialog = document.getElementById('privacy-dialog');
    var checkbox = document.getElementById('privacy_accepted');

    if (dialog && typeof dialog.showModal === 'function') {
        document.querySelectorAll('[data-open-privacy]').forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                dialog.showModal();
            });
        });
        dialog.querySelectorAll('[data-close-privacy]').forEach(function (btn) {
            btn.addEventListener('click', function () { dialog.close(); });
        });
        dialog.querySelector('[data-accept-privacy]').addEventListener('click', function () {
            checkbox.checked = true;
            dialog.close();
        });
        // Klik di luar kotak popup menutupnya
        dialog.addEventListener('click', function (e) {
            if (e.target === dialog) dialog.close();
        });
    }

    // Tooltip jenjang: tampil sebentar saat dipilih (berguna di HP yang tidak punya hover)
    document.querySelectorAll('.chip input').forEach(function (input) {
        input.addEventListener('change', function () {
            var chip = input.closest('.chip');
            document.querySelectorAll('.chip.show-tip').forEach(function (c) { c.classList.remove('show-tip'); });
            if (input.checked && chip.querySelector('.tip')) {
                chip.classList.add('show-tip');
                clearTimeout(chip._tipTimer);
                chip._tipTimer = setTimeout(function () { chip.classList.remove('show-tip'); }, 2500);
            }
        });
    });

    // "Lainnya" dicentang → tampilkan kolom keterangan (wajib diisi)
    var otherToggle = document.querySelector('[data-toggle-other]');
    var otherField = document.getElementById('heard-from-other-field');
    var otherInput = document.getElementById('heard_from_other');
    if (otherToggle && otherField) {
        var syncOther = function () {
            otherField.hidden = !otherToggle.checked;
            otherInput.required = otherToggle.checked;
            if (otherToggle.checked) otherInput.focus();
        };
        otherToggle.addEventListener('change', syncOther);
        otherInput.required = otherToggle.checked;
    }

    // Nomor WA: buang awalan 0 / 62 / +62 yang terlanjur diketik
    var wa = document.getElementById('whatsapp');
    wa.addEventListener('blur', function () {
        wa.value = wa.value.replace(/[^\d\s-]/g, '').replace(/^\s*(0|62)/, '').trim();
    });

    @if ($errors->any())
        document.getElementById('form').scrollIntoView({ behavior: 'smooth' });
    @endif
})();
</script>
@endsection
