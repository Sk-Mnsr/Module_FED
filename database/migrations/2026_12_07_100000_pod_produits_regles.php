<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pod_produits', function (Blueprint $table) {
            /** Règles de gestion contrôlées à chaque étape (blocages, plafonds, unicité…) : voir App\Support\PodRegles. */
            $table->json('regles')->nullable()->after('base_calcul');
        });
    }

    public function down(): void
    {
        Schema::table('pod_produits', function (Blueprint $table) {
            $table->dropColumn('regles');
        });
    }
};
