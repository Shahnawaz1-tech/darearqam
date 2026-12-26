<?php

namespace App\Console\Commands;

use App\Services\ServerCheck as Checks;
use Illuminate\Console\Command;

class ServerCheck extends Command
{
    protected $signature = 'server:check';

    protected $description = 'Say what this server still needs before real people use it. Changes nothing';

    public function handle(Checks $checks): int
    {
        $marks = [Checks::GOOD => '<info>  ok  </info>', Checks::LOOK => '<comment> look </comment>', Checks::BAD => '<error> BAD  </error>'];
        $items = $checks->all();

        foreach ($items as $item) {
            $this->line($marks[$item['state']]." {$item['title']}: ".preg_replace('/[\x{2066}\x{2069}]/u', '', $item['text']));
        }

        $bad = count(array_filter($items, fn (array $item): bool => $item['state'] === Checks::BAD));
        $this->newLine();
        $this->line($bad === 0 ? 'Nothing stands in the way.' : "To put right first: {$bad}.");
        $this->line('The page "Server" of the platform sees more: the connection, the proxy and the size of files.');

        return $bad === 0 ? self::SUCCESS : self::FAILURE;
    }
}
