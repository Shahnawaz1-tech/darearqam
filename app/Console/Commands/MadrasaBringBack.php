<?php

namespace App\Console\Commands;

use App\Services\MadrasaReturn;
use Illuminate\Console\Command;

/** Only on the server: it needs the backup folder, and brings back people's data that was erased on purpose. */
class MadrasaBringBack extends Command
{
    protected $signature = 'madrasa:bring-back {folder : The backup, for example backups/madrasa-000007-20270401-081500}';

    protected $description = 'Bring an erased madrasa back from its last backup. It stays closed until the owner restores it';

    public function handle(MadrasaReturn $return): int
    {
        $folder = trim(str_replace('\\', '/', (string) $this->argument('folder')), '/');
        if (! $this->confirm("Bring back everything in {$folder}?", ! $this->input->isInteractive())) {
            return self::FAILURE;
        }

        try {
            $left = $return->run($folder);
        } catch (\Throwable $exception) {
            // A database error can contain people's data; the log has the whole message.
            report($exception);
            $this->error($exception::class === \RuntimeException::class ? $exception->getMessage() : 'Nothing was brought back. The cause is in the log.');

            return self::FAILURE;
        }

        foreach ($left as $line) {
            $this->warn($line);
        }
        $this->info('It is back and still closed. The owner can restore it on its page.');

        return self::SUCCESS;
    }
}
