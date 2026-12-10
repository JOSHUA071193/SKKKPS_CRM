<?php

namespace App\Console\Commands;

use App\Services\MessageDispatcher;
use Illuminate\Console\Command;

class SendDueMessages extends Command
{
    protected $signature = 'crm:send-due-messages {--limit= : Maksimal pesan per putaran}';

    protected $description = 'Kirim pesan WhatsApp lead nurturing yang sudah jatuh tempo';

    public function handle(MessageDispatcher $dispatcher): int
    {
        $limit = $this->option('limit') !== null ? (int) $this->option('limit') : null;

        $summary = $dispatcher->dispatchDue($limit);

        if ($summary === []) {
            $this->info('Tidak ada pesan yang jatuh tempo.');

            return self::SUCCESS;
        }

        foreach ($summary as $status => $count) {
            $this->line("{$status}: {$count}");
        }

        return self::SUCCESS;
    }
}
