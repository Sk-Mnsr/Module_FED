<?php

use App\Models\PodOperation;
use App\Models\PodProduit;
use App\Models\User;
use Database\Seeders\PodFraisDemandeCreditSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PodCircuitProduitSeeder;

test('la purge supprime tous les produits sauf FDC, avec opérations et pièces', function () {
    Storage::fake('local');
    $this->seed(PodFraisDemandeCreditSeeder::class);
    $this->seed(PodCircuitProduitSeeder::class);

    $autre = PodProduit::query()->where('code', PodCircuitProduitSeeder::CODE)->firstOrFail();
    $operation = PodOperation::query()->create([
        'pod_produit_id' => $autre->id,
        'user_id' => User::factory()->create()->id,
        'statut' => PodOperation::STATUT_EN_COURS,
    ]);
    $path = UploadedFile::fake()->create('piece.pdf', 5)->store('pod/operations/'.$operation->id, 'local');
    $operation->pieces()->create(['champ_code' => 'PIECES_DEMANDE', 'path' => $path, 'original_name' => 'piece.pdf']);

    $this->artisan('pod:purger-produits', ['--force' => true])->assertSuccessful();

    expect(PodProduit::query()->pluck('code')->all())->toBe(['FDC'])
        ->and(PodOperation::count())->toBe(0);
    Storage::disk('local')->assertMissing($path);
});
