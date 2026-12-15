<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PodCachePret extends Model
{
    protected $table = 'pod_cache_prets';

    protected $fillable = [
        'no_pret',
        'code_agence',
        'nom_agence',
        'matricule_client',
        'nom_client',
        'telephone',
        'compte',
        'type_pret',
        'date_deblocage',
        'montant_capital_accorde',
        'encours_total',
        'encours_sain',
        'encours_impaye',
        'pourcentage_remboursement',
        'statut_pret',
        'statut_declassement',
        'code_gestion_pret',
        'charge_affaire',
        'cpt_depot_garantie',
        'cpt_pep',
        'montant_depot_garantie_initial',
        'solde_depot_garantie',
        'solde_cpte',
        'mt_global_due_a_date',
        'etat_exigible_m_1',
        'total_charge',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'date_deblocage' => 'date',
            'montant_capital_accorde' => 'decimal:2',
            'encours_total' => 'decimal:2',
            'encours_sain' => 'decimal:2',
            'encours_impaye' => 'decimal:2',
            'pourcentage_remboursement' => 'decimal:2',
            'montant_depot_garantie_initial' => 'decimal:2',
            'solde_depot_garantie' => 'decimal:2',
            'solde_cpte' => 'decimal:2',
            'mt_global_due_a_date' => 'decimal:2',
            'etat_exigible_m_1' => 'decimal:2',
            'total_charge' => 'decimal:2',
            'synced_at' => 'datetime',
        ];
    }
}
