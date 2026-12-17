<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class Deliver implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [2, 4];

    public function __construct(public int $id, public int $generation) {}

    public function handle(): void
    {
        $retry = DB::transaction(function () {
            $q = DB::table('deliveries')->where('id', $this->id);
            $event = $q->lockForUpdate()->first();
            if (! $event || $event->generation != $this->generation || ! in_array($event->status, ['queued', 'retrying'])) {
                return false;
            }
            $attempts = $event->attempts + 1;
            // Simulate a machine endpoint outage. Manual replay assumes service recovery.
            $outage = $event->generation === 0 && ($event->mode === 'offline' || ($event->mode === 'flaky' && $attempts === 1));
            $status = $outage ? ($attempts >= 3 ? 'dead' : 'retrying') : 'sent';
            if (! $outage) {
                DB::table('receipts')->insert(['delivery_id' => $event->id, 'completed_at' => now()]);
            }
            $q->update(compact('attempts', 'status') + ['updated_at' => now()]);

            return $status === 'retrying';
        });
        if ($retry) {
            throw new \RuntimeException('Simulated outage');
        }
    }

    public function failed(?\Throwable $e): void
    {
        DB::table('deliveries')->where(['id' => $this->id, 'generation' => $this->generation])->whereIn('status', ['queued', 'retrying'])->update(['status' => 'dead', 'updated_at' => now()]);
    }
}
