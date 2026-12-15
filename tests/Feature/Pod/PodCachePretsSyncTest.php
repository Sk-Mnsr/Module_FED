<?php

use App\Models\PodCachePret;
use App\Models\Role;
use App\Models\User;
use App\Services\Integrations\FlexcubePretCacheSync;
use App\Services\Integrations\FlexcubeQueryRunner;
use App\Support\ModuleAccess;

function cachePretLigne(array $surcharge = []): array
{
    return [
        'CODE_AGENCE' => '501',
        'NOM_AGENCE' => 'AGENCE PRINCIPALE',
        'NO_PRET' => '501000325253644',
        'MATRICULE_CLIENT' => '402329',
        'NOM_CLIENT' => 'SARR SEYNABOU',
        'COMPTE' => '251402329001',
        'TYPE_PRET' => 'CREDIT MOYEN TERME',
        'DATE_DEBLOCAGE' => '2024-01-15',
        'MONTANT_CAPITAL_ACCORDE' => 7500000,
        'ENCOURS_TOTAL' => 2490116,
        'ENCOURS_SAIN' => 2490116,
        'ENCOURS_IMPAYE' => 0,
        'POURCENTAGE_REMBOURSEMENT' => 66.8,
        'STATUT_PRET' => 'FINANCER',
        'STATUT_DECLASSEMENT' => 'NORM',
        'CODE_GESTION_PRET' => 'G01',
        'CHARGE_AFFAIRE' => 'CAF TEST',
        'CPT_DEPOT_GARANTIE' => '254402329001',
        'CPT_PEP' => null,
        'MONTANT_DEPOT_GARANTIE_INITIAL' => 1125000,
        'SOLDE_DEPOT_GARANTIE' => 1125000,
        'SOLDE_CPTE' => 440908,
        'MT_GLOBAL_DUE_A_DATE' => 0,
        'ETAT_EXIGIBLE_M_1' => 0,
        'TOTAL_CHARGE' => 0,
        'TELEPHONE' => '776434524',
        ...$surcharge,
    ];
}

beforeEach(function () {
    $this->mock(FlexcubeQueryRunner::class, function ($mock) {
        $mock->shouldReceive('select')->andReturn([
            cachePretLigne(),
            cachePretLigne(['NO_PRET' => '501000425253300', 'MATRICULE_CLIENT' => '474587', 'NOM_CLIENT' => 'AHMAD GLOBAL']),
            cachePretLigne(), // doublon du premier prêt : doit être ignoré
            cachePretLigne(['NO_PRET' => '']),
            // Montant hors decimal(18,2) : ligne conservée, montant mis à null
            cachePretLigne([
                'NO_PRET' => '512000326114005',
                'MONTANT_DEPOT_GARANTIE_INITIAL' => '48000000000000008192',
            ]),
        ]);
    });
});

test('la synchro remplace le cache local des prêts', function () {
    PodCachePret::query()->create([
        'no_pret' => 'ANCIEN',
        'nom_client' => 'À supprimer',
        'synced_at' => now()->subDay(),
    ]);

    $resultat = app(FlexcubePretCacheSync::class)->synchroniser();

    expect($resultat['total_flexcube'])->toBe(5)
        ->and($resultat['inseres'])->toBe(3)
        ->and($resultat['ignores'])->toBe(2)
        ->and(PodCachePret::query()->pluck('no_pret')->sort()->values()->all())->toBe([
            '501000325253644',
            '501000425253300',
            '512000326114005',
        ])
        ->and(PodCachePret::query()->where('no_pret', '501000325253644')->value('solde_depot_garantie'))->toBe('1125000.00')
        ->and(PodCachePret::query()->where('no_pret', '512000326114005')->value('montant_depot_garantie_initial'))->toBeNull()
        ->and(FlexcubePretCacheSync::etat()['last_status'])->toBe('ok')
        ->and(FlexcubePretCacheSync::etat()['total'])->toBe(3);
});

test('la commande artisan synchronise le cache', function () {
    $this->artisan('flexcube:sync-prets')->assertSuccessful();

    expect(PodCachePret::count())->toBe(3);
});

test('un utilisateur du module POD peut lancer une actualisation manuelle', function () {
    $role = Role::query()->firstOrCreate(['slug' => 'pod'], ['nom' => 'Produits divers', 'module' => 'pod', 'actif' => true]);
    $role->syncModuleKeys(['pod']);
    ModuleAccess::clearModuleRolesCache();
    $user = User::factory()->create();
    $user->roles()->attach($role->id);

    $this->actingAs($user)
        ->post('/pod/parametres/sync-cache-prets')
        ->assertRedirect()
        ->assertSessionHas('success');

    // QUEUE_CONNECTION=sync en tests : le job s’exécute immédiatement.
    expect(PodCachePret::count())->toBe(3)
        ->and(FlexcubePretCacheSync::etat()['last_status'])->toBe('ok');
});

test('une seconde synchronisation est refusée si une autre est déjà en cours', function () {
    Illuminate\Support\Facades\Cache::lock('pod.cache_prets.sync', 60)->get();

    expect(fn () => app(FlexcubePretCacheSync::class)->synchroniser())
        ->toThrow(RuntimeException::class, 'déjà en cours');
});

test('lancerEnFile refuse si le statut est déjà en_cours', function () {
    App\Models\AppSetting::set(FlexcubePretCacheSync::SETTING_LAST_STATUS, 'en_cours');

    expect(fn () => app(FlexcubePretCacheSync::class)->lancerEnFile())
        ->toThrow(RuntimeException::class, 'déjà en cours');
});
