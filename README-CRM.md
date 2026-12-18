# SKKKPS CRM — Lead Collection & WhatsApp Nurturing

Landing page untuk mengumpulkan lead PMB, admin panel (Filament 5) untuk mengelola dan menganalisis
lead, serta alur WhatsApp otomatis sesuai *Strategi Komunikasi Bertahap*:

| Waktu | Pesan | Template key |
|---|---|---|
| H+0 (saat daftar) | Ucapan terima kasih | `thank_you` |
| H+2 | Pengenalan sekolah | `school_intro` |
| Setelah jadwal final | Undangan Open House / KK Fair | `event_invite` |
| H-7 & H-1 | Pengingat acara | `reminder_h7`, `reminder_h1` |
| H+1 setelah acara | Tindak lanjut (hanya yang hadir) | `post_event` |

Stack: Laravel 13 · Filament 5 · MySQL/MariaDB · PHP ≥ 8.3 · tanpa Node/npm build.

---

## 1. Setup lokal (XAMPP)

1. Jalankan **MySQL** dari XAMPP Control Panel, lalu buat database `skkkps_crm` (utf8mb4_unicode_ci).
2. Edit `.env`:

   ```env
   APP_NAME="SKKKPS CRM"
   APP_URL=http://127.0.0.1:8000
   APP_LOCALE=id
   APP_TIMEZONE=Asia/Jakarta

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=skkkps_crm
   DB_USERNAME=root
   DB_PASSWORD=

   # --- CRM ---
   CRM_SCHOOL_WHATSAPP=62xxxxxxxxxx     # nomor WA sekolah untuk tombol konfirmasi

   # --- WhatsApp Cloud API ---
   WA_DRY_RUN=true                      # true = hanya simulasi, tidak ada pesan terkirim
   WA_PHONE_NUMBER_ID=
   WA_ACCESS_TOKEN=
   WA_APP_SECRET=
   WA_VERIFY_TOKEN=isi-string-acak-bebas
   ```

3. Jalankan:

   ```bash
   php artisan migrate --seed          # tabel + 6 template pesan
   php artisan make:filament-user      # akun admin
   php artisan serve
   ```

4. Buka:
   - Landing page: http://127.0.0.1:8000  (coba juga `/?src=kkcup` dan `/?jenjang=SD-1`)
   - Admin panel: http://127.0.0.1:8000/admin

5. (Opsional) Data contoh untuk mencoba dashboard:

   ```bash
   php artisan db:seed --class=DemoLeadSeeder
   ```

   Bersihkan lagi dengan `php artisan migrate:fresh --seed` (akun admin ikut terhapus).

6. Uji alur WhatsApp tanpa biaya (dry-run):

   ```bash
   php artisan crm:send-due-messages
   ```

   Pesan jatuh tempo akan berstatus **Simulasi** di menu *WhatsApp → Antrian pesan*,
   dan isi parameternya tercatat di `storage/logs/laravel.log`.

## 2. Link kampanye (atribusi sumber)

Tambahkan `?src=` pada link yang disebar, misalnya:

- `https://info.skkkps.sch.id/?src=kkcup` → sumber **KK Cup**
- `https://info.skkkps.sch.id/?src=ig&utm_campaign=pmb2027` → **Instagram**, kampanye `pmb2027`
- `https://info.skkkps.sch.id/?jenjang=SMP` → jenjang SMP langsung tercentang (bisa beberapa: `?jenjang=KB-TK,SD-1`)

Kode sumber dan alias diatur di `config/crm.php`.

## 2b. Isian formulir yang bisa diatur

Semua di `config/crm.php`:

- **Jenjang** (`levels`) dan **tooltip**-nya (`level_hints`). Orang tua boleh memilih lebih dari satu.
- **Tahun ajaran** (`school_years`): otomatis 2 tahun ajaran berikutnya (ganti tahun setiap Juli).
  Bisa diisi manual lewat `.env`: `CRM_SCHOOL_YEARS="2027-2028,2028-2029"`.
- **Kebijakan privasi**: teks di `resources/views/public/partials/privacy-content.blade.php`
  (tampil sebagai popup di formulir dan di halaman `/kebijakan-privasi`).
- **Nomor WhatsApp** diisi tanpa 0 di belakang prefix `+62`, disimpan dan diekspor sebagai `62xxx`.
- **Tahu SKKKPS dari** (`heard_from_options`): multi-pilihan; opsi *Lainnya* wajib disertai keterangan.
  Ini jawaban orang tua, terpisah dari **Sumber link** (`?src=`) yang tercatat otomatis.

## 3. Alur kerja admin

1. **Leads**: lihat, filter (jenjang/sumber/status/segmen/tanggal), ubah status langsung dari tabel,
   dan **Export CSV** mengikuti filter yang sedang aktif. Tombol *Chat* membuka tab **Percakapan WhatsApp**
   di halaman lead: riwayat chat + tombol **Balas** (bisa memakai **Balasan cepat**) dari nomor sekolah.
   Tab **Riwayat status** mencatat setiap perubahan status, otomatis maupun oleh admin.
   - Status funnel (sesuai strategi PMB): Baru → Sudah dihubungi → **Tertarik acara** (mencentang minat
     Open House/KK Fair atau membalas HADIR) → Hadir acara → Konsultasi PMB → Daftar PMB → **Diterima**.
     Status hanya naik otomatis, tidak pernah mundur.
   - Segmen A–D mengikuti minat acara; segmen **D** (tidak minat acara) = lead jangka panjang.
2. **Acara**: setelah jadwal Open House/KK Fair final, buat acara, lalu klik **Kirim undangan**.
   Undangan, pengingat H-7/H-1, dan tindak lanjut H+1 terjadwal otomatis.
   Jika tanggal acara diubah, pengingat yang belum terkirim ikut bergeser.
3. Di hari-H, buka acara → tab **Peserta**, lalu tandai yang hadir. Hanya yang hadir yang menerima pesan H+1.
4. **Template pesan**: isi nama template persis seperti yang disetujui Meta. Isi teksnya sudah disiapkan
   untuk diajukan ke Meta.
5. Orang tua yang membalas **STOP** otomatis berhenti menerima pesan (perlu webhook aktif).
   Balasan **HADIR** mengubah undangan acara terdekat menjadi *Konfirmasi hadir* dan dibalas otomatis
   (jika balasan otomatis aktif).
6. **Balasan cepat** (menu WhatsApp): teks siap pakai untuk tahap Admission Follow-up, bebas ditambah admin.
   Isian `{nama_ortu}`, `{jenjang}`, `{link_pendaftaran}`, `{jam_layanan}`, dll. terisi otomatis. Hanya bisa
   dikirim dalam 24 jam sejak pesan terakhir orang tua (aturan WhatsApp); di luar itu gunakan template.
   Teks dalam `[kurung siku]` wajib diganti dulu: selama masih ada, balasan tidak bisa dikirim dan tidak tampil di menu.
7. **Balasan otomatis** (Koneksi WhatsApp → Pengaturan → Balasan otomatis). Saat aktif, orang tua yang mengirim
   pesan dibalas dengan **menu tombol pilihan** (balasan cepat + *Chat dengan admin*, maks. sekali per 24 jam),
   dan kata kunci seperti `SYARAT` / `DAFTAR` langsung dijawab. Ketik `MENU` untuk membuka pilihan lagi.
   Pesan yang tidak bisa dijawab otomatis atau memilih *Chat dengan admin* masuk ke **WhatsApp → Belum dibalas**
   dan hilang dari daftar setelah dibalas. Balasan otomatis tidak terpengaruh mode simulasi.

## 4. Deploy ke vHosta (cPanel)

1. Buat subdomain, misalnya `info.skkkps.sch.id`.
2. Upload seluruh folder project **di luar** `public_html`, misalnya `/home/<user>/skkkps-crm`,
   lalu arahkan **Document Root** subdomain ke `/home/<user>/skkkps-crm/public`.
3. Pastikan versi PHP subdomain ≥ 8.3 (cPanel → *MultiPHP Manager*) dengan ekstensi
   `intl`, `zip`, `pdo_mysql`, `mbstring`, `fileinfo` aktif.
4. Buat database MySQL di cPanel, isi `.env` server (`APP_ENV=production`, `APP_DEBUG=false`,
   `APP_URL=https://info.skkkps.sch.id`, kredensial DB).
5. Lewat Terminal cPanel (atau jalankan di lokal lalu upload `vendor/`):

   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate        # hanya jika APP_KEY kosong
   php artisan migrate --force --seed
   php artisan make:filament-user
   php artisan optimize
   php artisan filament:optimize
   ```

6. **Cron Job** (cPanel → Cron Jobs, setiap menit):

   ```
   * * * * * /usr/local/bin/php /home/<user>/skkkps-crm/artisan schedule:run >> /dev/null 2>&1
   ```

   Path PHP bisa berbeda; cek di cPanel atau tanya support vHosta.
7. Di website utama, tambahkan tombol **"Info & Jadwal Open House"** yang mengarah ke
   `https://info.skkkps.sch.id/?src=website`.

## 5. Mengaktifkan WhatsApp sungguhan

1. Buat Meta Business Portfolio → WhatsApp Business Account → daftarkan nomor sekolah.
2. Ajukan 6 template (isi dari menu *Template pesan*) di WhatsApp Manager.
3. Isi `WA_PHONE_NUMBER_ID`, `WA_ACCESS_TOKEN` (System User token permanen), dan `WA_APP_SECRET`.
4. Daftarkan webhook di Meta App Dashboard:
   - Callback URL: `https://info.skkkps.sch.id/webhook/whatsapp`
   - Verify token: isi yang sama dengan `WA_VERIFY_TOKEN`
   - Subscribe field: `messages`
5. Di admin, buka **WhatsApp → Koneksi WhatsApp**, coba **Tes kirim**, lalu klik **Aktifkan mode live**.

### Halaman Koneksi WhatsApp

- **Tes kirim**: mengirim satu pesan sungguhan ke nomor pilihan, juga saat mode simulasi aktif.
- **Aktifkan mode live / Kembali ke simulasi**: menentukan apakah pesan ke lead benar-benar dikirim.
- **Pengaturan → Kredensial**: mengganti Phone Number ID, token, dan app secret tanpa mengubah `.env`.
  Nilai di sini (tabel `settings`, token terenkripsi) diutamakan daripada `.env`.
- Tabel di bawahnya mencatat hasil tes dan pesan masuk; pesan masuk bisa dibalas dalam 24 jam.

### Demo dengan nomor tes Meta

1. Meta App Dashboard → WhatsApp → **API Setup**: buat access token sementara (berlaku singkat) dan
   daftarkan HP tujuan di bagian **To**.
2. Simpan token di **Pengaturan → Kredensial**, lalu **Tes kirim** dengan pesan `hello_world`.
3. Untuk webhook, jalankan `scripts/demo-online.ps1`, buka admin lewat URL tunnel, dan salin Callback URL
   dari halaman ini ke Meta. URL tunnel berganti setiap kali skrip dijalankan, jadi daftarkan ulang setiap demo.

Pesan hanya dikirim pukul 08.00–20.00 (atur di `.env`: `WA_SEND_HOUR_START` / `WA_SEND_HOUR_END`),
kecuali ucapan terima kasih H+0.

## Struktur file penting

```
config/crm.php                         ← jenjang, sumber, status, jadwal nurturing, WhatsApp
app/Http/Controllers/LeadController.php
app/Http/Controllers/WhatsAppWebhookController.php
app/Services/NurtureScheduler.php      ← logika H+0 … H+1
app/Services/MessageDispatcher.php     ← pengiriman + dry-run + retry
app/Services/TemplateParameters.php    ← isi {{1}}, {{2}}, … per template
app/Filament/Resources/…               ← admin panel
app/Filament/Widgets/…                 ← dashboard analisis
resources/views/public/…               ← landing page & halaman terima kasih
public/css/landing.css
```
