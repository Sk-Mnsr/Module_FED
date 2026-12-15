<?php

use App\Models\PodCachePret;
use App\Models\Role;
use App\Models\User;
use App\Support\ModuleAccess;
use Inertia\Testing\AssertableInertia as Assert;

function cacheTablesUser(): User
{
    $role = Role::query()->firstOrCreate(['slug' => 'pod'], ['nom' => 'Produits divers', 'module' => 'pod', 'actif' => true]);
    $role->syncModuleKeys(['pod']);
    ModuleAccess::clearModuleRolesCache();
    $user = User::factory()->create();
    $user->roles()->attach($role->id);

    return $user;
}

test('le cache prêts apparaît dans Tables sources', function () {
    PodCachePret::query()->create([
        'no_pret' => '501000426031010',
        'nom_client' => 'DEBRO',
        'synced_at' => now(),
    ]);

    $this->actingAs(cacheTablesUser())
        ->get('/pod/tables')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Pod/Tables/Index')
            ->where('cachePrets.code', 'TABLE PRETS')
            ->where('cachePrets.rows_count', 1)
            ->where('cachePrets.show_url', route('pod.tables.cache-prets'))
        );
});

test('la page détail du cache prêts liste et filtre les lignes', function () {
    PodCachePret::query()->create([
        'no_pret' => '501000426031010',
        'matricule_client' => '503205',
        'nom_client' => 'DEBRO',
        'synced_at' => now(),
    ]);
    PodCachePret::query()->create([
        'no_pret' => '501000325253644',
        'matricule_client' => '402329',
        'nom_client' => 'SARR SEYNABOU',
        'synced_at' => now(),
    ]);

    $this->actingAs(cacheTablesUser())
        ->get('/pod/tables/cache-prets?q=DEBRO')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Pod/Tables/ShowCachePrets')
            ->has('prets.data', 1)
            ->where('prets.data.0.no_pret', '501000426031010')
            ->where('etat.total', 2)
        );
});
