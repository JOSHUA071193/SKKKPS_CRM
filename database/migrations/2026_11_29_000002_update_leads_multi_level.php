<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * - Jenjang menjadi multi-pilihan (kolom JSON `levels`).
 * - Kode jenjang baru: TK → KB-TK, SD → SD-1.
 * - Tambah tahun ajaran & waktu persetujuan kebijakan privasi.
 */
return new class extends Migration
{
    private array $map = ['TK' => 'KB-TK', 'SD' => 'SD-1'];

    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->json('levels')->nullable()->after('child_name');
            $table->string('school_year', 9)->nullable()->after('levels')->index();
            $table->timestamp('privacy_accepted_at')->nullable()->after('consent_at');
        });

        DB::table('leads')->select('id', 'level')->orderBy('id')->each(function ($row) {
            $level = $this->map[$row->level] ?? $row->level;

            DB::table('leads')->where('id', $row->id)->update([
                'levels' => json_encode($level ? [$level] : []),
            ]);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['level']);
            $table->dropColumn('level');
        });

        foreach ($this->map as $old => $new) {
            DB::table('events')->where('level', $old)->update(['level' => $new]);
        }
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->string('level', 10)->nullable()->index()->after('child_name');
        });

        DB::table('leads')->select('id', 'levels')->orderBy('id')->each(function ($row) {
            $levels = json_decode((string) $row->levels, true) ?: [];
            DB::table('leads')->where('id', $row->id)->update(['level' => $levels[0] ?? null]);
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['levels', 'school_year', 'privacy_accepted_at']);
        });

        foreach ($this->map as $old => $new) {
            DB::table('events')->where('level', $new)->update(['level' => $old]);
        }
    }
};
