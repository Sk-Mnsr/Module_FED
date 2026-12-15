<?php

namespace App\Console\Commands;

use App\Models\PodOperationPiece;
use App\Models\PodProduit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PurgerProduitsDiversCommand extends Command
{
    protected $signature = 'pod:purger-produits
        {--garder=* : Codes produits à conserver (par défaut : FDC, LIB-PEP-DG)}
        {--force : Exécuter sans confirmation}';

    protected $description = 'Supprime les produits divers (et leurs opérations) sauf ceux à conserver';

    public function handle(): int
    {
        $garder = array_map('strtoupper', $this->option('garder') ?: ['FDC', 'LIB-PEP-DG']);

        $produits = PodProduit::query()
            ->withCount('operations')
            ->whereNotIn(DB::raw('UPPER(code)'), $garder)
            ->orderBy('id')
            ->get();

        if ($produits->isEmpty()) {
            $this->info('Aucun produit à supprimer (conservés : '.implode(', ', $garder).').');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Code', 'Libellé', 'Opérations'],
            $produits->map(fn (PodProduit $p) => [$p->id, $p->code, $p->libelle, $p->operations_count])->all(),
        );

        if (! $this->option('force') && ! $this->confirm('Supprimer définitivement ces produits et leurs opérations ?')) {
            $this->warn('Annulé.');

            return self::FAILURE;
        }

        $ids = $produits->pluck('id');

        $chemins = PodOperationPiece::query()
            ->whereHas('operation', fn ($q) => $q->whereIn('pod_produit_id', $ids))
            ->pluck('path')
            ->filter()
            ->all();

        DB::transaction(function () use ($produits) {
            foreach ($produits as $produit) {
                $produit->operations()->delete();
                $produit->delete();
            }
        });

        if ($chemins !== []) {
            Storage::disk('local')->delete($chemins);
        }

        $this->info(sprintf(
            '%d produit(s) supprimé(s), %d opération(s), %d pièce(s) jointe(s). Conservés : %s.',
            $produits->count(),
            $produits->sum('operations_count'),
            count($chemins),
            implode(', ', $garder),
        ));

        return self::SUCCESS;
    }
}
