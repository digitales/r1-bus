<?php

namespace App\Console\Commands;

use App\Accounts\CurrentHousehold;
use App\Accounts\Households;
use App\School\SchoolStore;
use Illuminate\Console\Command;
use Throwable;

class DeleteOldEmails extends Command
{
    protected $signature = 'bus:delete-old-emails';

    protected $description = 'Delete the school emails every household has had for too long';

    public function handle(Households $households, CurrentHousehold $current, SchoolStore $school): int
    {
        $ids = $households->ids();
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $current->during($id, $school->pruneEmails(...));
            } catch (Throwable $exception) {
                // One bad file must not keep the other households' emails.
                report($exception);
                $this->error("{$id}: {$exception->getMessage()}");
                $failed++;
            }
        }

        $this->info('Households checked: '.(count($ids) - $failed).'.');

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
