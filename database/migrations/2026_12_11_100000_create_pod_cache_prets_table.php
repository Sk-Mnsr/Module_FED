<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pod_cache_prets', function (Blueprint $table) {
            $table->id();
            $table->string('no_pret', 40)->unique();
            $table->string('code_agence', 10)->nullable()->index();
            $table->string('nom_agence', 120)->nullable();
            $table->string('matricule_client', 30)->nullable()->index();
            $table->string('nom_client', 255)->nullable();
            $table->string('telephone', 40)->nullable();
            $table->string('compte', 40)->nullable()->index();
            $table->string('type_pret', 120)->nullable();
            $table->date('date_deblocage')->nullable();
            $table->decimal('montant_capital_accorde', 18, 2)->nullable();
            $table->decimal('encours_total', 18, 2)->nullable();
            $table->decimal('encours_sain', 18, 2)->nullable();
            $table->decimal('encours_impaye', 18, 2)->nullable();
            $table->decimal('pourcentage_remboursement', 8, 2)->nullable();
            $table->string('statut_pret', 40)->nullable()->index();
            $table->string('statut_declassement', 20)->nullable()->index();
            $table->string('code_gestion_pret', 40)->nullable();
            $table->string('charge_affaire', 120)->nullable();
            $table->string('cpt_depot_garantie', 40)->nullable();
            $table->string('cpt_pep', 40)->nullable();
            $table->decimal('montant_depot_garantie_initial', 18, 2)->nullable();
            $table->decimal('solde_depot_garantie', 18, 2)->nullable();
            $table->decimal('solde_cpte', 18, 2)->nullable();
            $table->decimal('mt_global_due_a_date', 18, 2)->nullable();
            $table->decimal('etat_exigible_m_1', 18, 2)->nullable();
            $table->decimal('total_charge', 18, 2)->nullable();
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pod_cache_prets');
    }
};
