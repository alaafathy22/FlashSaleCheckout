<?php

namespace App\Jobs;

use App\Services\HoldService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ReleaseExpiredHoldsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $timeout = 60;

    /**
     * Execute the job.
     */
    public function handle(HoldService $holdService): void
    {
        try {
            $count = $holdService->releaseExpiredHolds();
            
            if ($count > 0) {
                Log::info('ReleaseExpiredHoldsJob completed', [
                    'released_count' => $count,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('ReleaseExpiredHoldsJob failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            
            throw $e;
        }
    }
}
