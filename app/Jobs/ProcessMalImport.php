<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\MalImportService;
use App\Support\RunningImport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessMalImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(
        public readonly int $userId,
        public readonly string $importToken,
        public readonly bool $overwrite,
    ) {}

    public function handle(MalImportService $importService): void
    {
        $entries = $importService->getPreview($this->userId, $this->importToken);
        $user = User::find($this->userId);

        if ($entries === null || $user === null) {
            $this->report('failed', 0, count($entries ?? []));

            return;
        }

        $total = count($entries);

        $result = $importService->importEntries(
            $user,
            $entries,
            $this->overwrite,
            fn (string $status, int $processed) => $this->report($status, $processed, $total),
        );

        $importService->forgetPreview($this->userId, $this->importToken);
        $this->report('done', $total, $total, $result);
    }

    public function failed(Throwable $e): void
    {
        $this->report('failed', 0, 0);

        Log::error('ProcessMalImport failed', [
            'user_id' => $this->userId,
            'import_token' => $this->importToken,
            // The worker reports the exception itself.
            'exception' => $e::class,
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $result
     */
    private function report(string $status, int $processed, int $total, ?array $result = null): void
    {
        RunningImport::put($this->userId, $this->importToken, $status, $processed, $total, $result);
    }
}
