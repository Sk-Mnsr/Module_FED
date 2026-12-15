<?php

namespace App\Jobs;

use App\Models\AppSetting;
use App\Services\Integrations\FlexcubePretCacheSync;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncPodCachePretsJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'pod-cache-prets-sync';
    }

    public function handle(FlexcubePretCacheSync $sync): void
    {
        $resultat = $sync->synchroniser();

        Log::info('pod.cache_prets.sync.job', $resultat);
    }

    public function failed(?Throwable $e): void
    {
        $message = $e?->getMessage() ?: 'échec inconnu';
        AppSetting::set(
            FlexcubePretCacheSync::SETTING_LAST_STATUS,
            'echec : '.$message,
        );

        if (! $e instanceof RuntimeException) {
            report($e);
        }

        Log::warning('pod.cache_prets.sync.job échouée', ['error' => $message]);
    }
}
