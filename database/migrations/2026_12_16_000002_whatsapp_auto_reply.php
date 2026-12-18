<?php

use Database\Seeders\QuickReplySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Balasan otomatis WhatsApp:
 * - balasan cepat punya kata kunci & tampil di menu tombol pilihan
 * - pesan masuk yang perlu ditangani staf ditandai (daftar "Belum dibalas")
 */
return new class extends Migration
{
    /** Nilai awal untuk balasan cepat bawaan (judul => [kata kunci, label menu, deskripsi menu]). */
    protected const DEFAULTS = [
        'Info penerimaan' => ['INFO', 'Info penerimaan', 'Jadwal & kuota penerimaan murid baru'],
        'Syarat & prosedur pendaftaran' => ['SYARAT', 'Syarat pendaftaran', 'Dokumen & langkah pendaftaran'],
        'Ajak konsultasi PMB' => ['KONSULTASI', 'Konsultasi PMB', 'Atur jadwal konsultasi dengan Tim PMB'],
        'Undangan school tour' => ['TOUR', 'School tour', 'Kunjungi sekolah bersama keluarga'],
        'Link pendaftaran online' => ['DAFTAR', 'Daftar online', 'Link formulir pendaftaran'],
    ];

    public function up(): void
    {
        Schema::table('quick_replies', function (Blueprint $table) {
            $table->string('keyword', 30)->nullable()->unique()->after('title');
            $table->boolean('show_in_menu')->default(true)->after('set_status');
            $table->string('menu_label', 24)->nullable()->after('show_in_menu');
            $table->string('menu_description', 72)->nullable()->after('menu_label');
        });

        Schema::table('whatsapp_events', function (Blueprint $table) {
            // pertanyaan = pesan bebas / kata kunci yang belum bisa dijawab otomatis; minta_admin = pilih "Chat dengan admin"
            $table->string('attention', 20)->nullable()->after('status');
            $table->timestamp('resolved_at')->nullable()->after('attention');
            $table->index(['attention', 'resolved_at']);
        });

        // Database baru: isi balasan cepat bawaan. Database yang sudah punya: lengkapi kolom barunya.
        (new QuickReplySeeder)->run();

        foreach (self::DEFAULTS as $title => [$keyword, $label, $description]) {
            DB::table('quick_replies')->where('title', $title)->whereNull('keyword')->update([
                'keyword' => $keyword,
                'menu_label' => $label,
                'menu_description' => $description,
            ]);
        }

        // Jam layanan kini diisi otomatis dari pengaturan.
        DB::table('quick_replies')->where('body', 'like', '%[jam layanan]%')->get(['id', 'body'])
            ->each(fn ($row) => DB::table('quick_replies')->where('id', $row->id)->update([
                'body' => str_replace('(Senin–Jumat, pukul [jam layanan])', 'pada jam layanan ({jam_layanan})', $row->body),
            ]));
    }

    public function down(): void
    {
        Schema::table('whatsapp_events', function (Blueprint $table) {
            $table->dropIndex(['attention', 'resolved_at']);
            $table->dropColumn(['attention', 'resolved_at']);
        });

        Schema::table('quick_replies', function (Blueprint $table) {
            $table->dropUnique(['keyword']);
            $table->dropColumn(['keyword', 'show_in_menu', 'menu_label', 'menu_description']);
        });
    }
};
