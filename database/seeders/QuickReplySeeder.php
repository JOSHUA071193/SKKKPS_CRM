<?php

namespace Database\Seeders;

use App\Models\QuickReply;
use Illuminate\Database\Seeder;

/**
 * Balasan cepat awal untuk tahap Admission Follow-up.
 * Teks dalam [kurung siku] perlu dilengkapi tim PMB lewat menu WhatsApp → Balasan cepat.
 * Aman dijalankan ulang: balasan dengan judul yang sama tidak ditimpa.
 */
class QuickReplySeeder extends Seeder
{
    public function run(): void
    {
        $replies = [
            [
                'title' => 'Info penerimaan',
                'keyword' => 'INFO',
                'menu_label' => 'Info penerimaan',
                'menu_description' => 'Jadwal & kuota penerimaan murid baru',
                'body' => "Halo Bapak/Ibu {nama_ortu}, terima kasih atas minatnya pada jenjang {jenjang} di {nama_sekolah}.\n\nBerikut informasi penerimaan murid baru tahun ajaran {tahun_ajaran}:\n• Jadwal pendaftaran: [isi jadwal]\n• Kuota & kelas: [isi]\n\nInformasi lengkap: {website}\nSilakan balas pesan ini jika ada pertanyaan.",
                'set_status' => null,
            ],
            [
                'title' => 'Syarat & prosedur pendaftaran',
                'keyword' => 'SYARAT',
                'menu_label' => 'Syarat pendaftaran',
                'menu_description' => 'Dokumen & langkah pendaftaran',
                'body' => "Halo Bapak/Ibu {nama_ortu}, berikut syarat pendaftaran jenjang {jenjang}:\n1. [isi syarat 1]\n2. [isi syarat 2]\n3. [isi syarat 3]\n\nPendaftaran dilakukan secara online di: {link_pendaftaran}\nKami siap membantu jika ada kendala.",
                'set_status' => null,
            ],
            [
                'title' => 'Ajak konsultasi PMB',
                'keyword' => 'KONSULTASI',
                'menu_label' => 'Konsultasi PMB',
                'menu_description' => 'Atur jadwal konsultasi dengan Tim PMB',
                'body' => "Halo Bapak/Ibu {nama_ortu}, tim PMB {nama_sekolah} dengan senang hati mengatur sesi konsultasi untuk membahas kebutuhan pendidikan putra/putri Anda di jenjang {jenjang}.\n\nMohon balas dengan hari dan jam yang Bapak/Ibu inginkan pada jam layanan ({jam_layanan}).",
                'set_status' => 'konsultasi',
            ],
            [
                'title' => 'Undangan school tour',
                'keyword' => 'TOUR',
                'menu_label' => 'School tour',
                'menu_description' => 'Kunjungi sekolah bersama keluarga',
                'body' => "Halo Bapak/Ibu {nama_ortu}, kami mengundang Bapak/Ibu dan keluarga untuk school tour: melihat langsung kelas, fasilitas, dan bertemu guru jenjang {jenjang}.\n\nSilakan balas dengan tanggal yang Bapak/Ibu inginkan, nanti kami konfirmasi jadwalnya.",
                'set_status' => 'konsultasi',
            ],
            [
                'title' => 'Link pendaftaran online',
                'keyword' => 'DAFTAR',
                'menu_label' => 'Daftar online',
                'menu_description' => 'Link formulir pendaftaran',
                'body' => "Halo Bapak/Ibu {nama_ortu}, pendaftaran murid baru {nama_sekolah} dapat dilakukan secara online di:\n{link_pendaftaran}\n\nJika sudah mendaftar, mohon kabari kami agar dapat kami bantu proses selanjutnya.",
                'set_status' => null,
            ],
        ];

        foreach ($replies as $i => $reply) {
            QuickReply::firstOrCreate(['title' => $reply['title']], $reply + ['sort' => $i + 1, 'is_active' => true]);
        }
    }
}
