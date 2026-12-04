<?php

namespace App\Console\Commands;

use App\Services\Integrations\FlexcubeApporteurSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SyncFlexcubeApporteursCommand extends Command
{
    protected $signature = 'flexcube:sync-apporteurs';

    protected $description = 'Synchronise le référentiel national des apporteurs d’affaires depuis Flexcube (UDTM_LOV)';

    public function handle(FlexcubeApporteurSync $sync): int
    {
        $this->info('Synchronisation des apporteurs depuis Flexcube…');

        try {
            $resultat = $sync->synchroniser();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            Log::warning('flexcube:sync-apporteurs échouée', ['error' => $e->getMessage()]);

            return self::FAILURE;
        } catch (Throwable $e) {
            report($e);
            $this->error('Synchronisation Flexcube échouée : '.$e->getMessage());

            return self::FAILURE;
        }

        $message = sprintf(
            'Flexcube : %d créé(s), %d mis à jour, %d inchangé(s), %d ignoré(s) sur %d lu(s).',
            $resultat['crees'],
            $resultat['mis_a_jour'],
            $resultat['inchanges'],
            $resultat['ignores'],
            $resultat['total_flexcube'],
        );

        $this->info($message);
        Log::info('flexcube:sync-apporteurs', $resultat);

        if ($resultat['erreurs'] !== []) {
            foreach (array_slice($resultat['erreurs'], 0, 5) as $erreur) {
                $this->warn($erreur);
            }
        }

        return self::SUCCESS;
    }
}
