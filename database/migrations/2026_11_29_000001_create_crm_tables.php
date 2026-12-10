<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->string('parent_name', 120);
            $table->string('whatsapp', 20)->index();          // dinormalisasi ke format 62xxxx
            $table->string('email', 150)->nullable();
            $table->string('child_name', 120)->nullable();
            $table->string('level', 10)->index();              // TK / SD / SMP / SMA
            $table->string('current_school', 150)->nullable();
            $table->boolean('interest_open_house')->default(false);
            $table->boolean('interest_kk_fair')->default(false);
            $table->text('question')->nullable();

            // Atribusi sumber
            $table->string('source', 30)->nullable()->index();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_medium', 100)->nullable();
            $table->string('utm_campaign', 100)->nullable();
            $table->string('referrer', 255)->nullable();

            // Persetujuan & status CRM
            $table->boolean('consent_whatsapp')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->timestamp('opted_out_at')->nullable();
            $table->string('status', 30)->default('baru')->index();
            $table->text('admin_notes')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('last_reply_at')->nullable();

            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index('created_at');
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('type', 30)->index();               // open_house / kk_fair / lainnya
            $table->string('level', 10)->nullable();           // null = semua jenjang
            $table->dateTime('starts_at');
            $table->string('location', 200)->nullable();
            $table->string('maps_url', 255)->nullable();
            $table->text('description')->nullable();
            $table->timestamp('invitations_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('event_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->default('diundang');  // diundang / konfirmasi / hadir / tidak_hadir
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('attended_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'lead_id']);
        });

        Schema::create('message_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();                // thank_you, school_intro, ...
            $table->string('name', 100);
            $table->string('wa_template_name', 100);           // nama template yang disetujui Meta
            $table->string('language', 10)->default('id');
            $table->string('category', 20)->default('marketing'); // marketing / utility
            $table->text('body_example');                       // contoh isi, {{1}} {{2}} ...
            $table->string('parameters_hint', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('scheduled_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('template_key', 40)->index();
            $table->dateTime('scheduled_at')->index();
            // pending / sent / delivered / read / failed / cancelled / skipped / simulated
            $table->string('status', 20)->default('pending')->index();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('wa_message_id', 120)->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->text('error')->nullable();
            $table->json('parameters')->nullable();             // parameter yang benar-benar dikirim
            $table->timestamps();
        });

        Schema::create('whatsapp_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('direction', 10);                    // in / status
            $table->string('wa_message_id', 120)->nullable();
            $table->string('from', 20)->nullable();
            $table->string('type', 30)->nullable();
            $table->text('body')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_events');
        Schema::dropIfExists('scheduled_messages');
        Schema::dropIfExists('message_templates');
        Schema::dropIfExists('event_invitations');
        Schema::dropIfExists('events');
        Schema::dropIfExists('leads');
    }
};
