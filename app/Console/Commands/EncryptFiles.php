<?php

namespace App\Console\Commands;

use App\Accounts\Households;
use App\Services\JsonFile;
use Illuminate\Console\Command;
use Throwable;

class EncryptFiles extends Command
{
    protected $signature = 'bus:encrypt-files
        {--undo : Save them unencrypted, to go back to a release that cannot decrypt them}';

    protected $description = 'Encrypt every saved file with the current APP_KEY';

    public function handle(Households $households): int
    {
        $encrypt = ! $this->option('undo');
        $done = 0;
        $failed = 0;

        $households->eachFile(function (JsonFile $file, string $name) use ($encrypt, &$done, &$failed) {
            try {
                $done += (int) $file->rewrite($encrypt);
            } catch (Throwable $exception) {
                // One bad file must not leave the rest as they were.
                $this->error("{$name}: {$exception->getMessage()}");
                $failed++;
            }
        });

        $this->info(($encrypt ? 'Encrypted' : 'Decrypted')." files: {$done}.");

        if ($failed > 0) {
            $this->error("Left as they were: {$failed}.");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
