<?php

namespace App\Console\Commands;

use App\Models\DataImport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ExpireDataImports extends Command
{
    protected $signature = 'imports:expire';

    protected $description = 'Clear expired spreadsheet previews while retaining import history';

    public function handle(): int
    {
        $count = 0;
        DataImport::query()->whereIn('status', ['ready', 'invalid'])->where('expires_at', '<=', now())
            ->select('id')->chunkById(100, function (Collection $imports) use (&$count): void {
                foreach ($imports as $import) {
                    DB::transaction(function () use ($import, &$count): void {
                        $batch = DataImport::query()->lockForUpdate()->find($import->id);
                        if ($batch && in_array($batch->status, ['ready', 'invalid'], true) && $batch->expires_at->isPast()) {
                            $batch->status = 'expired';
                            $batch->payload = [];
                            $batch->errors = [];
                            $batch->save();
                            $count++;
                        }
                    });
                }
            });
        $this->info($count.' expired previews cleared.');

        return self::SUCCESS;
    }
}
