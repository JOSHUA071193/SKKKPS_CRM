<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Alur PMB disamakan dengan strategi:
 * - status lead "diundang" diganti "tertarik" (undangan tetap tercatat di event_invitations)
 * - riwayat perubahan status lead
 * - balasan cepat yang bisa ditambah admin
 */
return new class extends Migration
{
    public function up(): void
    {
        // Lead yang diundang pasti berminat acara → "tertarik".
        DB::table('leads')->where('status', 'diundang')->update(['status' => 'tertarik']);

        // Lead lama yang mencentang minat Open House / KK Fair = tahap "Interested".
        DB::table('leads')
            ->whereIn('status', ['baru', 'dihubungi'])
            ->where(fn ($q) => $q->where('interest_open_house', true)->orWhere('interest_kk_fair', true))
            ->update(['status' => 'tertarik']);

        Schema::create('lead_status_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('from', 20)->nullable();
            $table->string('to', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 150)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('quick_replies', function (Blueprint $table) {
            $table->id();
            $table->string('title', 80);
            $table->text('body');
            $table->string('set_status', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        // Balasan cepat bawaan diisi di migrasi berikutnya (setelah kolom kata kunci & menu ada).
    }

    public function down(): void
    {
        Schema::dropIfExists('quick_replies');
        Schema::dropIfExists('lead_status_changes');
        DB::table('leads')->where('status', 'tertarik')->update(['status' => 'diundang']);
        DB::table('leads')->where('status', 'diterima')->update(['status' => 'daftar_pmb']);
    }
};
