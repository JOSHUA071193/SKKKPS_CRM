<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Tahu SKKKPS dari" menjadi multi-pilihan + keterangan untuk opsi "Lainnya".
 * (Kolom `source` tetap dipakai untuk sumber kampanye dari link ?src=.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->json('heard_from')->nullable()->after('question');
            $table->string('heard_from_other', 150)->nullable()->after('heard_from');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['heard_from', 'heard_from_other']);
        });
    }
};
