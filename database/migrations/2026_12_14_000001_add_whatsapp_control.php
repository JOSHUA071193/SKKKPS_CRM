<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pengaturan yang bisa diubah dari admin panel (menimpa nilai .env).
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        // Pesan keluar di luar antrian (tes kirim & balasan admin) ikut dicatat di sini.
        Schema::table('whatsapp_events', function (Blueprint $table) {
            $table->string('to', 20)->nullable()->after('from');
            $table->string('status', 20)->nullable()->after('type');
            $table->text('error')->nullable()->after('body');
            $table->index('wa_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_events', function (Blueprint $table) {
            $table->dropIndex(['wa_message_id']);
            $table->dropColumn(['to', 'status', 'error']);
        });

        Schema::dropIfExists('settings');
    }
};
