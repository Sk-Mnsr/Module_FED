<?php

use App\Models\PodCachePret;
use App\Models\PodOperation;
use App\Models\PodProduit;
use App\Models\Role;
use App\Models\User;
use App\Services\Integrations\FlexcubeQueryRunner;
use Database\Seeders\PodFraisDemandeCreditSeeder;
use Database\Seeders\PodLiberationPepDepotSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

function libPepUser(string $roleSlug): User
{
    $user = User::factory()->create();
    $user->roles()->attach(Role::query()->where('slug', $roleSlug)->value('id'));

    return $user->fresh();
}

function libPepCache(array $surcharge = []): PodCachePret
{
    return PodCachePret::query()->updateOrCreate(
        ['no_pret' => $surcharge['no_pret'] ?? 'PR-001'],
        [
            'code_agence' => '501',
            'nom_agence' => 'AGENCE PRINCIPALE',
            'matricule_client' => '402329',
            'nom_client' => 'SARR SEYNABOU',
            'telephone' => '770000000',
            'compte' => '251402329001',
            'type_pret' => 'CREDIT MOYEN TERME',
            'date_deblocage' => '2024-01-15',
            'montant_capital_accorde' => 5000000,
            'encours_total' => 1550000,
            'encours_sain' => 1550000,
            'encours_impaye' => 0,
            'pourcentage_remboursement' => 69,
            'statut_pret' => 'FINANCER',
            'statut_declassement' => 'NORM',
            'code_gestion_pret' => 'GP-M0001',
            'charge_affaire' => 'CAF TEST',
            'cpt_depot_garantie' => '254402329001',
            'cpt_pep' => '253402329001',
            'montant_depot_garantie_initial' => 2000000,
            'solde_depot_garantie' => 0,
            'solde_cpte' => 0,
            'mt_global_due_a_date' => 1600000,
            'etat_exigible_m_1' => 0,
            'total_charge' => 0,
            'synced_at' => now(),
            ...$surcharge,
        ],
    );
}

function libPepSoumettre(User $agence, array $champs = []): TestResponse
{
    return test()->actingAs($agence)->post('/pod/operations', [
        'pod_produit_id' => PodProduit::query()->where('code', PodLiberationPepDepotSeeder::CODE)->value('id'),
        'champs_saisis' => ['NUMERO_PRET' => 'PR-001', 'TYPE_DEMANDE' => 'LIB_PEP', 'MOTIF_DEMANDE' => 'CLOTURE', ...$champs],
        'fichiers' => ['PIECES_DEMANDE' => [UploadedFile::fake()->create('demande.pdf', 20, 'application/pdf')]],
    ]);
}

function libPepValider(User $user, PodOperation $operation, array $champs = [], array $fichiers = []): TestResponse
{
    return test()->actingAs($user)->post("/pod/operations/{$operation->id}/valider", [
        'champs_saisis' => $champs,
        'fichiers' => $fichiers,
    ]);
}

beforeEach(function () {
    Storage::fake('local');
    PodOperation::query()->whereHas('produit', fn ($q) => $q->where('code', PodLiberationPepDepotSeeder::CODE))->delete();
    $this->seed(PodLiberationPepDepotSeeder::class);
    libPepCache();

    $this->flexcube = new ArrayObject([
        'soldes' => [
            '251402329001' => 0,
            '253402329001' => 0,
            '254402329001' => 2000000,
        ],
        'encours' => 1600000,
        'ecriture' => ['REF_TROUVEE' => 'FT26341ABC', 'DATE_ECRITURE' => '07/12/2026', 'MONTANT_DEBITE_GARANTIE' => 2000000, 'ECRITURE_AUTORISEE' => 'OUI'],
    ]);
    $etat = $this->flexcube;
    $this->mock(FlexcubeQueryRunner::class, function ($mock) use ($etat) {
        $mock->shouldReceive('select')->andReturnUsing(function (string $sql, array $binds) use ($etat) {
            if (str_contains($sql, 'ACVW_ALL_AC_ENTRIES')) {
                return $etat['ecriture'] && ($binds['REF_FLEXCUBE'] ?? null) === $etat['ecriture']['REF_TROUVEE']
                    ? [$etat['ecriture']]
                    : [];
            }

            if (str_contains($sql, 'actb_vd_bal') || str_contains($sql, 'SOLDE_NET')) {
                $rows = [];
                foreach (['COMPTE', 'CPT_PEP', 'CPT_DEPOT_GARANTIE'] as $cle) {
                    $acc = $binds[$cle] ?? null;
                    if ($acc === null || $acc === '' || $acc === '__AUCUN__') {
                        continue;
                    }
                    $rows[] = [
                        'NO_COMPTE' => $acc,
                        'SOLDE_NET' => $etat['soldes'][$acc] ?? 0,
                        'ENCOURS_GLOBAL_DUE' => $etat['encours'],
                    ];
                }

                return $rows;
            }

            return [];
        });
    });

    $this->agence = libPepUser('pep_agence');
});

test('la demande couverte lit le cache puis les soldes Flexcube', function () {
    libPepSoumettre($this->agence)->assertSessionHasNoErrors();

    $operation = PodOperation::query()->latest('id')->firstOrFail();
    expect($operation->etape_code)->toBe('ECR02')
        ->and($operation->compte_client)->toBe('251402329001')
        ->and($operation->champs_saisis['COUVERTURE'])->toBe('SUFFISANTE')
        ->and($operation->champs_saisis['SOLDE_DEPOT_GARANTIE'])->toEqual(2000000)
        ->and($operation->champs_saisis['SOLDE_PEP'])->toEqual(0)
        ->and($operation->champs_saisis['ENCOURS_GLOBAL_DUE'])->toEqual(1600000)
        ->and($operation->champs_saisis['RELIQUAT'])->toEqual(400000);
});

test('une couverture insuffisante (soldes live) bloque la demande', function () {
    $this->flexcube['soldes'] = [
        '251402329001' => 0,
        '253402329001' => 0,
        '254402329001' => 1000000,
    ];

    libPepSoumettre($this->agence)->assertSessionHasErrors(['calcul' => 'Couverture insuffisante : il manque 600 000 FCFA pour solder le prêt PR-001 (montant à solder 1 600 000, disponibilités mobilisables 1 000 000). Le client doit régulariser avant toute libération.']);

    expect(PodOperation::count())->toBe(0);
});

test('le montant demandé ne peut pas dépasser le montant libérable', function () {
    libPepSoumettre($this->agence, ['MONTANT_SOLLICITE' => 500000])->assertSessionHasErrors('calcul');
    libPepSoumettre($this->agence, ['MONTANT_SOLLICITE' => 400000])->assertSessionHasNoErrors();
});

test('un prêt absent du cache bloque la demande', function () {
    libPepSoumettre($this->agence, ['NUMERO_PRET' => 'INCONNU'])->assertSessionHasErrors('champs_saisis.NUMERO_PRET');
});

test('une seule demande en cours par prêt', function () {
    libPepSoumettre($this->agence)->assertSessionHasNoErrors();
    libPepSoumettre(libPepUser('pep_agence'))->assertSessionHasErrors(['calcul' => 'Une demande est déjà en cours pour le prêt PR-001.']);
});

test('une opposition saisie par Crédit / Risque empêche de valider l’étape', function () {
    libPepSoumettre($this->agence);
    $operation = PodOperation::query()->latest('id')->firstOrFail();

    libPepValider(libPepUser('credit_risque'), $operation, [
        'AUTRES_ENGAGEMENTS_COUVERTS' => 'NON', 'OPPOSITION' => 'OUI', 'CONDITIONS_CONTRACTUELLES' => 'CONFORMES', 'AVIS_RISQUE' => 'FAVORABLE',
    ])->assertSessionHas('error');

    expect($operation->fresh()->etape_code)->toBe('ECR02');
});

test('une baisse des soldes Flexcube suspend le dossier au contrôle suivant', function () {
    libPepSoumettre($this->agence);
    $operation = PodOperation::query()->latest('id')->firstOrFail();

    $this->flexcube['soldes']['254402329001'] = 1500000;

    libPepValider(libPepUser('credit_risque'), $operation, [
        'AUTRES_ENGAGEMENTS_COUVERTS' => 'NON', 'OPPOSITION' => 'NON', 'CONDITIONS_CONTRACTUELLES' => 'CONFORMES', 'AVIS_RISQUE' => 'FAVORABLE',
    ])->assertSessionHas('error');

    $operation->refresh();
    expect($operation->statut)->toBe(PodOperation::STATUT_SUSPENDUE)
        ->and($operation->motif_decision)->toContain('il manque 100 000 FCFA')
        ->and($operation->champs_saisis['DEFICIT'])->toEqual(100000);

    $this->actingAs($this->agence)->post("/pod/operations/{$operation->id}/reprendre", [
        'champs_saisis' => ['NUMERO_PRET' => 'PR-001', 'TYPE_DEMANDE' => 'LIB_PEP', 'MOTIF_DEMANDE' => 'CLOTURE'],
    ])->assertSessionHas('error');

    $this->flexcube['soldes']['254402329001'] = 2000000;
    $this->actingAs($this->agence)->post("/pod/operations/{$operation->id}/reprendre", [
        'champs_saisis' => ['NUMERO_PRET' => 'PR-001', 'TYPE_DEMANDE' => 'LIB_PEP', 'MOTIF_DEMANDE' => 'CLOTURE'],
    ])->assertSessionHas('success');
    expect($operation->fresh()->statut)->toBe(PodOperation::STATUT_EN_COURS);
});

test('circuit complet : l’exécution doit être confirmée par une écriture Flexcube autorisée', function () {
    libPepSoumettre($this->agence);
    $operation = PodOperation::query()->latest('id')->firstOrFail();

    libPepValider(libPepUser('credit_risque'), $operation, [
        'AUTRES_ENGAGEMENTS_COUVERTS' => 'NON', 'OPPOSITION' => 'NON', 'CONDITIONS_CONTRACTUELLES' => 'CONFORMES', 'AVIS_RISQUE' => 'FAVORABLE',
    ])->assertSessionHas('success');
    libPepValider(libPepUser('pod_operations'), $operation, ['CONTROLE_SOLDES' => 'CONFORME', 'MONTANT_AFFECTE_REMB' => 1600000])->assertSessionHas('success');
    libPepValider(libPepUser('pod_responsable'), $operation)->assertSessionHas('success');

    expect($operation->fresh()->etape_code)->toBe('ECR05');

    $executant = libPepUser('pod_juridique');
    $attestation = fn () => ['ATTESTATION' => [UploadedFile::fake()->create('attestation.pdf', 20, 'application/pdf')]];

    libPepValider($executant, $operation, ['REF_FLEXCUBE' => 'INCONNUE', 'DOSSIER_JURIDIQUE' => 'SANS_OBJET'], $attestation())
        ->assertSessionHas('error');

    $this->flexcube['ecriture'] = [...$this->flexcube['ecriture'], 'ECRITURE_AUTORISEE' => 'NON'];
    libPepValider($executant, $operation, ['REF_FLEXCUBE' => 'FT26341ABC', 'DOSSIER_JURIDIQUE' => 'SANS_OBJET'], $attestation())
        ->assertSessionHas('error');

    $this->flexcube['ecriture'] = [...$this->flexcube['ecriture'], 'ECRITURE_AUTORISEE' => 'OUI'];
    libPepValider($executant, $operation, ['REF_FLEXCUBE' => 'FT26341ABC', 'DOSSIER_JURIDIQUE' => 'SANS_OBJET'], $attestation())
        ->assertSessionHas('success');

    expect($operation->fresh()->statut)->toBe(PodOperation::STATUT_VALIDE);
});

test('la purge conserve FDC et le produit libération PEP / dépôt', function () {
    $this->seed(PodFraisDemandeCreditSeeder::class);
    PodProduit::query()->create(['code' => 'ANCIEN', 'libelle' => 'Ancien produit', 'statut' => PodProduit::STATUT_VALIDE, 'mode_frais' => PodProduit::MODE_GRATUIT, 'devise' => 'XOF', 'actif' => true]);

    $this->artisan('pod:purger-produits', ['--force' => true])->assertSuccessful();

    expect(PodProduit::query()->orderBy('code')->pluck('code')->all())->toBe(['FDC', PodLiberationPepDepotSeeder::CODE]);
});
