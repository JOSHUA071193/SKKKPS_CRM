<?php

namespace Database\Seeders;

use App\Models\MessageTemplate;
use App\Services\TemplateParameters;
use Illuminate\Database\Seeder;

/**
 * 6 template sesuai "Strategi Komunikasi Bertahap".
 * Isi body_example inilah yang diajukan ke Meta (WhatsApp Manager → Message templates).
 * Aman dijalankan ulang: template yang sudah ada tidak ditimpa.
 */
class MessageTemplateSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            'thank_you' => [
                'wa_template_name' => 'pmb_terima_kasih',
                'category' => 'utility',
                'body_example' => "Halo Bapak/Ibu {{1}}, terima kasih telah mengisi formulir informasi Penerimaan Murid Baru Sekolah Kristen Kalam Kudus Pematangsiantar.\n\nData Anda sudah kami terima. Tim PMB kami akan mengirimkan informasi sekolah dan jadwal acara melalui nomor ini.\n\nBalas STOP jika tidak ingin menerima pesan lagi.",
            ],
            'school_intro' => [
                'wa_template_name' => 'pmb_pengenalan_sekolah',
                'category' => 'marketing',
                'body_example' => "Shalom Bapak/Ibu {{1}}!\n\nBerikut sekilas tentang jenjang {{2}} di Sekolah Kristen Kalam Kudus Pematangsiantar:\n• Pendidikan berlandaskan nilai-nilai Kristiani\n• Guru berpengalaman dan lingkungan belajar yang aman\n• Program akademik dan non-akademik yang seimbang\n\nInformasi lengkap: https://skkkps.sch.id\nAda pertanyaan? Silakan balas pesan ini.\n\nBalas STOP untuk berhenti.",
            ],
            'event_invite' => [
                'wa_template_name' => 'pmb_undangan_acara',
                'category' => 'marketing',
                'body_example' => "Halo Bapak/Ibu {{1}},\n\nKami mengundang Anda dan keluarga ke {{2}}:\n🗓 {{3}}\n📍 {{4}}\n\nKenali lingkungan sekolah, bertemu para guru, dan konsultasikan kebutuhan pendidikan putra/putri Anda.\n\nBalas HADIR untuk konfirmasi. Balas STOP untuk berhenti.",
            ],
            'reminder_h7' => [
                'wa_template_name' => 'pmb_pengingat_h7',
                'category' => 'utility',
                'body_example' => "Halo Bapak/Ibu {{1}}, pengingat bahwa {{2}} akan berlangsung satu minggu lagi:\n🗓 {{3}}\n📍 {{4}}\n\nKami menantikan kehadiran Anda. Balas pesan ini jika ada pertanyaan.",
            ],
            'reminder_h1' => [
                'wa_template_name' => 'pmb_pengingat_h1',
                'category' => 'utility',
                'body_example' => "Halo Bapak/Ibu {{1}}, sampai jumpa besok di {{2}}!\n🗓 {{3}}\n📍 {{4}}\n\nSilakan datang 15 menit lebih awal untuk registrasi.",
            ],
            'post_event' => [
                'wa_template_name' => 'pmb_tindak_lanjut',
                'category' => 'marketing',
                'body_example' => "Halo Bapak/Ibu {{1}}, terima kasih sudah hadir di {{2}}.\n\nBagaimana kesan Anda dan keluarga? Kami senang mendengar masukan Anda.\n\nJika ingin melanjutkan ke pendaftaran atau berkonsultasi dengan tim PMB, cukup balas pesan ini. Pendaftaran online: https://jibas.skkkps.sch.id/my/anjungan/\n\nBalas STOP untuk berhenti.",
            ],
        ];

        foreach ($templates as $key => $attributes) {
            MessageTemplate::firstOrCreate(
                ['key' => $key],
                $attributes + [
                    'name' => MessageTemplate::KEYS[$key],
                    'language' => config('crm.whatsapp.default_language', 'id'),
                    'parameters_hint' => TemplateParameters::hint($key),
                    'is_active' => true,
                ],
            );
        }
    }
}
