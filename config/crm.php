<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi CRM SKKKPS
|--------------------------------------------------------------------------
| Semua pilihan (jenjang, sumber, status) dikumpulkan di sini supaya mudah
| diubah tanpa menyentuh kode form, admin panel, maupun dashboard.
*/

return [

    'school_name' => env('CRM_SCHOOL_NAME', 'Sekolah Kristen Kalam Kudus Pematangsiantar'),
    'school_short' => env('CRM_SCHOOL_SHORT', 'SKKKPS'),
    'website_url' => env('CRM_WEBSITE_URL', 'https://skkkps.sch.id'),
    'pmb_url' => env('CRM_PMB_URL', 'https://jibas.skkkps.sch.id/my/anjungan/'),

    // Nomor WhatsApp sekolah untuk tombol "Konfirmasi via WhatsApp" (format 62xxx).
    'school_whatsapp' => env('CRM_SCHOOL_WHATSAPP', '6281234567890'),

    // Jenjang yang dibuka sekolah (kode => label). Orang tua boleh memilih lebih dari satu.
    'levels' => [
        'KB-TK' => 'KB-TK',
        'SD-1' => 'SD-1',
        'SD-2' => 'SD-2',
        'SMP' => 'SMP',
        'SMA' => 'SMA',
    ],

    // Keterangan yang muncul sebagai tooltip saat memilih jenjang. SESUAIKAN isinya.
    'level_hints' => [
        'KB-TK' => 'Kelompok Bermain & Taman Kanak-kanak (usia ±3–6 tahun)',
        'SD-1' => 'Regular Christian School',
        'SD-2' => 'Regular Christian Class',
        'SMP' => 'Sekolah Menengah Pertama, kelas 7–9',
        'SMA' => 'Sekolah Menengah Atas, kelas 10–12',
    ],

    /*
    | Tahun ajaran yang bisa dipilih di formulir.
    | Otomatis: 2 tahun ajaran berikutnya. Tahun ajaran baru dianggap mulai bulan Juli,
    | jadi pada Nov 2026 pilihannya 2027-2028 dan 2028-2029.
    | Untuk mengisi manual, set CRM_SCHOOL_YEARS="2027-2028,2028-2029" di .env.
    */
    'school_years' => [
        'manual' => env('CRM_SCHOOL_YEARS'),
        'count' => 2,
        'start_month' => 7,
    ],

    /*
    | Pilihan "Tahu SKKKPS dari" di formulir (boleh pilih lebih dari satu).
    | 'lainnya' wajib disertai keterangan bebas.
    */
    'heard_from_options' => [
        'sosmed' => ['label' => 'Sosial Media Resmi', 'desc' => 'Instagram, TikTok, YouTube, & Facebook'],
        'event' => ['label' => 'Event & Kegiatan Sekolah', 'desc' => 'KK Fair, KK Cup, Open House, dsb.'],
        'website' => ['label' => 'Website Resmi', 'desc' => null],
        'search' => ['label' => 'Search Engine', 'desc' => 'Google Search, Google Maps, dsb.'],
        'rekomendasi' => ['label' => 'Rekomendasi / Word of Mouth', 'desc' => 'Teman, keluarga, kerabat, orang tua murid, dsb.'],
        'media_online' => ['label' => 'Online Media & Content Creator', 'desc' => 'Portal berita online, media digital, kreator konten seperti @tentangsiantar'],
        'media_cetak' => ['label' => 'Media Cetak & Koran Lokal', 'desc' => 'Metro Siantar dan media cetak lainnya'],
        'radio' => ['label' => 'Radio Lokal', 'desc' => 'Boss FM Siantar 102.8 FM dan stasiun radio lainnya'],
        'reklame' => ['label' => 'Reklame Luar Ruang', 'desc' => 'Billboard, baliho, videotron'],
        'promosi' => ['label' => 'Distribusi Materi Promosi & Branding Lokasi', 'desc' => 'Brosur, poster, X-Banner di Siantar Plaza, Suzuya Merdeka Mall, kafe dan area publik'],
        'iklan_digital' => ['label' => 'Iklan Digital / Paid Ads', 'desc' => 'Instagram Ads, Facebook Ads, Google Ads'],
        'lainnya' => ['label' => 'Lainnya', 'desc' => null],
    ],

    // Kode sumber kampanye dari link (?src=kode / utm_source). Terpisah dari "Tahu SKKKPS dari".
    'sources' => [
        'kkcup' => 'KK Cup',
        'instagram' => 'Instagram',
        'facebook' => 'Facebook',
        'tiktok' => 'TikTok',
        'youtube' => 'YouTube',
        'website' => 'Website sekolah',
        'whatsapp' => 'WhatsApp',
        'teman' => 'Teman / keluarga',
        'gereja' => 'Gereja',
        'lainnya' => 'Lainnya',
    ],

    // Alias kode ?src= / utm_source yang sering dipakai → kode sumber di atas.
    'source_aliases' => [
        'ig' => 'instagram',
        'fb' => 'facebook',
        'tt' => 'tiktok',
        'yt' => 'youtube',
        'web' => 'website',
        'wa' => 'whatsapp',
        'kk-cup' => 'kkcup',
    ],

    /*
    | Tahapan funnel lead, urut dari awal sampai akhir (sesuai "Lead Status Tracking" di strategi PMB):
    | New Lead → Contacted → Interested → Event Attended → Admission Follow-up → Applicant → Enrolled.
    | Status hanya naik otomatis, tidak pernah mundur; admin tetap bisa mengubah manual.
    |   tertarik    : mencentang minat Open House / KK Fair, atau membalas HADIR
    |   hadir_acara : ditandai hadir di daftar peserta acara
    | Status undangan per acara (diundang / konfirmasi / hadir) dicatat terpisah di invitation_statuses.
    */
    'lead_statuses' => [
        'baru' => 'Baru',
        'dihubungi' => 'Sudah dihubungi',
        'tertarik' => 'Tertarik acara',
        'hadir_acara' => 'Hadir acara',
        'konsultasi' => 'Konsultasi PMB',
        'daftar_pmb' => 'Daftar PMB',
        'diterima' => 'Diterima',
        'tidak_berminat' => 'Tidak berminat',
    ],

    /*
    | Segmentasi berdasarkan minat acara (slide "Lead Segmentation").
    | Segmen D tidak ikut undangan acara → dirawat sebagai lead jangka panjang (lead dingin).
    */
    'segments' => [
        'A' => 'A · Open House & KK Fair',
        'B' => 'B · Open House saja',
        'C' => 'C · KK Fair saja',
        'D' => 'D · Belum minat acara',
    ],

    // Tindak lanjut tiap segmen (legenda grafik segmen di dashboard).
    'segment_hints' => [
        'A' => 'Diundang ke Open House dan KK Fair',
        'B' => 'Diundang ke Open House',
        'C' => 'Diundang ke KK Fair',
        'D' => 'Tidak diundang acara; dirawat sebagai lead jangka panjang',
    ],

    // Warna segmen, dipakai bersama oleh badge tabel lead dan grafik dashboard.
    // A–C: slot 1–3 palet kategorikal tervalidasi (aman buta warna); D: abu-abu konteks.
    'segment_colors' => [
        'A' => '#257de0',
        'B' => '#f47230',
        'C' => '#00b894',
        'D' => '#9aa5b1',
    ],

    'event_types' => [
        'open_house' => 'Open House',
        'kk_fair' => 'KK Fair',
        'lainnya' => 'Acara lainnya',
    ],

    'invitation_statuses' => [
        'diundang' => 'Diundang',
        'konfirmasi' => 'Konfirmasi hadir',
        'hadir' => 'Hadir',
        'tidak_hadir' => 'Tidak hadir',
    ],

    /*
    |--------------------------------------------------------------------------
    | Jadwal lead nurturing (sesuai slide "Strategi Komunikasi Bertahap")
    |--------------------------------------------------------------------------
    | Jam dalam zona waktu aplikasi (APP timezone Asia/Jakarta).
    */
    'nurture' => [
        'school_intro_after_days' => 2,   // H+2
        'school_intro_time' => '09:00',
        'reminder_days_before' => [7, 1], // H-7 dan H-1
        'reminder_time' => '09:00',
        'post_event_after_days' => 1,     // H+1 setelah acara
        'post_event_time' => '10:00',
        // Undangan dikirim ± sekian menit setelah tombol "Kirim undangan", supaya undangan acara sejenis
        // di tanggal yang sama (mis. Open House KB-TK & SD-2) yang dikirim berdekatan tergabung jadi satu pesan.
        'invite_merge_delay_minutes' => 15,
        // Batas keterlambatan (jam): lewat dari ini pesan dilewati, mis. server mati beberapa hari.
        // H-7 yang baru terkirim di H-3 isinya sudah tidak sesuai; H-1 tetap dikirim.
        'max_late_hours' => [
            'reminder_h7' => 24,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Cloud API (Meta)
    |--------------------------------------------------------------------------
    | Selama WA_DRY_RUN=true, pesan TIDAK dikirim: hanya dicatat sebagai
    | "simulated" supaya alur bisa diuji tanpa biaya.
    */
    'whatsapp' => [
        'dry_run' => env('WA_DRY_RUN', true),
        'api_version' => env('WA_API_VERSION', 'v23.0'),
        'phone_number_id' => env('WA_PHONE_NUMBER_ID'),
        'access_token' => env('WA_ACCESS_TOKEN'),
        'app_secret' => env('WA_APP_SECRET'),
        'verify_token' => env('WA_VERIFY_TOKEN'),
        'default_language' => env('WA_TEMPLATE_LANGUAGE', 'id'),
        'batch_size' => (int) env('WA_BATCH_SIZE', 50),
        // Pesan dikirim hanya di jam ini (kecuali ucapan terima kasih H+0).
        'send_hour_start' => (int) env('WA_SEND_HOUR_START', 8),
        'send_hour_end' => (int) env('WA_SEND_HOUR_END', 20),
        // Balasan orang tua yang dianggap permintaan berhenti.
        'opt_out_keywords' => ['STOP', 'BERHENTI', 'UNSUBSCRIBE'],
        // Balasan yang dianggap konfirmasi hadir untuk undangan acara terdekat.
        'confirm_keywords' => ['HADIR', 'YA HADIR', 'SAYA HADIR', 'KAMI HADIR'],

        /*
        | Balasan otomatis untuk pesan masuk (menu tombol pilihan, balasan cepat berdasarkan kata kunci,
        | konfirmasi HADIR). Hanya membalas orang tua yang mengirim pesan lebih dulu, jadi tidak
        | terpengaruh mode simulasi. Bisa diubah di menu Koneksi WhatsApp → Pengaturan.
        */
        'auto_reply' => env('WA_AUTO_REPLY', false),
        'service_hours' => env('WA_SERVICE_HOURS', 'Senin–Jumat, pukul 08.00–16.00 WIB'),
        // Ketik salah satu kata ini untuk membuka menu pilihan lagi.
        'menu_keywords' => ['MENU', 'PILIHAN'],
        'menu' => [
            'body' => "Halo Bapak/Ibu {nama_ortu}, terima kasih telah menghubungi Tim PMB {nama_sekolah} 🙏\n\nSilakan pilih informasi yang Anda butuhkan. Untuk bertanya langsung, pilih *Chat dengan admin*.",
            'button' => 'Lihat pilihan',
            'section' => 'Informasi PMB',
            'footer' => 'Ketik MENU untuk membuka pilihan ini lagi',
            'admin_title' => 'Chat dengan admin',
            'admin_description' => 'Tanya langsung ke Tim PMB',
            'admin_ack' => "Baik, Bapak/Ibu {nama_ortu}. Pesan Anda sudah kami teruskan ke Tim PMB dan akan dibalas pada jam layanan ({jam_layanan}).\n\nSilakan tuliskan pertanyaan Anda di sini.",
        ],
    ],

];
