<?php

namespace App\Console\Commands;

use App\Services\Integrations\FlexcubePretCacheSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncFlexcubePretsCommand extends Command
{
    protected $signature = 'flexcube:sync-prets';

    protected $description = 'Synchronise le cache local des prêts (pod_cache_prets) depuis Flexcube';

    public function handle(FlexcubePretCacheSync $sync): int
    {
        $this->info('Synchronisation du cache prêts depuis Flexcube…');

        try {
            $resultat = $sync->synchroniser();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            Log::warning('flexcube:sync-prets échouée', ['error' => $e->getMessage()]);

            return self::FAILURE;
        } catch (Throwable $e) {
            report($e);
            $this->error('Synchronisation Flexcube échouée : '.$e->getMessage());

            return self::FAILURE;
        }

        $message = sprintf(
            'Flexcube : %d prêt(s) lu(s), %d inséré(s), %d ignoré(s) en %d ms.',
            $resultat['total_flexcube'],
            $resultat['inseres'],
            $resultat['ignores'],
            $resultat['duree_ms'],
        );

        $this->info($message);
        Log::info('flexcube:sync-prets', $resultat);

        return self::SUCCESS;
    }
}
