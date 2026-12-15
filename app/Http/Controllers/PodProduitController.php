<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\PodDataTable;
use App\Models\PodLigneComptable;
use App\Models\PodProduit;
use App\Models\PodProduitChamp;
use App\Models\PodProduitConstante;
use App\Models\PodProduitEcran;
use App\Models\PodProduitScript;
use App\Models\PodTrancheFrais;
use App\Models\Role;
use App\Services\Integrations\FlexcubePretCacheSync;
use App\Services\Integrations\FlexcubeQueryRunner;
use App\Support\PodFicheParametrageImport;
use App\Support\PodProduitAuditor;
use App\Support\PodProduitWorkflow;
use App\Support\PodScriptRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;

class PodProduitController extends Controller
{
    public function index(Request $request): InertiaResponse
    {
        $filters = array_filter([
            'q' => $request->input('q'),
            'statut' => $request->input('statut'),
            'initiateur' => $request->input('initiateur'),
            'actif' => $request->input('actif'),
        ], static fn ($v) => $v !== null && $v !== '');

        $query = PodProduit::query()->withCount(['tranches', 'lignesComptables', 'ecrans', 'champs', 'operations']);

        if (! empty($filters['q'])) {
            $term = '%'.trim((string) $filters['q']).'%';
            $query->where(function ($w) use ($term) {
                $w->where('code', 'like', $term)
                    ->orWhere('libelle', 'like', $term)
                    ->orWhere('code_taf', 'like', $term)
                    ->orWhere('compte_produit', 'like', $term);
            });
        }

        if (! empty($filters['statut'])) {
            $query->where('statut', $filters['statut']);
        }

        if (! empty($filters['initiateur'])) {
            $query->where('initiateur', $filters['initiateur']);
        }

        if (array_key_exists('actif', $filters)) {
            $query->where('actif', filter_var($filters['actif'], FILTER_VALIDATE_BOOLEAN));
        }

        $produits = $query
            ->orderBy('code')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (PodProduit $p) => $this->listPayload($p));

        $parStatut = PodProduit::query()
            ->selectRaw('statut, count(*) as total')
            ->groupBy('statut')
            ->pluck('total', 'statut');

        return Inertia::render('Pod/Index', [
            'produits' => $produits,
            'filters' => $filters,
            'compteurs' => [
                'tous' => (int) $parStatut->sum(),
                PodProduit::STATUT_PRODUCTION => (int) ($parStatut[PodProduit::STATUT_PRODUCTION] ?? 0),
                PodProduit::STATUT_VALIDE => (int) ($parStatut[PodProduit::STATUT_VALIDE] ?? 0),
                PodProduit::STATUT_BROUILLON => (int) ($parStatut[PodProduit::STATUT_BROUILLON] ?? 0),
            ],
            'tauxTafDefaut' => (float) AppSetting::get('pod.taux_taf_defaut', 10),
            'statuts' => [
                PodProduit::STATUT_BROUILLON,
                PodProduit::STATUT_VALIDE,
                PodProduit::STATUT_PRODUCTION,
            ],
            'modesFrais' => [
                PodProduit::MODE_FIXE,
                PodProduit::MODE_TRANCHE,
                PodProduit::MODE_TAUX,
                PodProduit::MODE_MIXTE,
                PodProduit::MODE_MANUEL,
                PodProduit::MODE_GRATUIT,
            ],
            'initiateurs' => $this->roleOptions(),
        ]);
    }

    public function create(): InertiaResponse
    {
        return Inertia::render('Pod/Form', [
            'produit' => null,
            'tauxTafDefaut' => (float) AppSetting::get('pod.taux_taf_defaut', 10),
            ...$this->formMeta(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateProduit($request);

        $produit = DB::transaction(function () use ($validated) {
            $produit = PodProduit::create([
                ...$this->produitAttributes($validated),
                'created_by_user_id' => auth()->id(),
                'updated_by_user_id' => auth()->id(),
            ]);

            $this->syncChildren($produit, $validated);
            PodProduitAuditor::log(
                $produit,
                'created',
                'Création du produit '.$produit->code,
                null,
                PodProduitAuditor::snapshot($produit),
            );

            return $produit;
        });

        return redirect()
            ->route('pod.produits.show', $produit)
            ->with('success', 'Produit divers créé.');
    }

    public function show(PodProduit $produit): InertiaResponse
    {
        $produit->load([
            'tranches',
            'lignesComptables',
            'ecrans',
            'champs.ecran',
            'constantes',
            'scripts',
            'audits' => fn ($q) => $q->with('user:id,name')->limit(50),
            'createdBy:id,name',
            'updatedBy:id,name',
        ]);

        return Inertia::render('Pod/Show', [
            'produit' => $this->detailPayload($produit),
            'tauxTafDefaut' => (float) AppSetting::get('pod.taux_taf_defaut', 10),
            'profilsEcran' => PodProduitEcran::profilOptions(),
            'initiateurs' => $this->roleOptions(),
            'audits' => $produit->audits->map(fn ($a) => [
                'id' => $a->id,
                'action' => $a->action,
                'resume' => $a->resume,
                'user_name' => $a->user?->name,
                'created_at' => optional($a->created_at)->toIso8601String(),
                'avant' => $a->avant,
                'apres' => $a->apres,
            ])->values(),
        ]);
    }

    public function edit(PodProduit $produit): InertiaResponse
    {
        $produit->load(['tranches', 'lignesComptables', 'ecrans', 'champs.ecran', 'constantes', 'scripts']);

        return Inertia::render('Pod/Form', [
            'produit' => $this->detailPayload($produit),
            'tauxTafDefaut' => (float) AppSetting::get('pod.taux_taf_defaut', 10),
            ...$this->formMeta(),
        ]);
    }

    public function update(Request $request, PodProduit $produit): RedirectResponse
    {
        $validated = $this->validateProduit($request, $produit);

        DB::transaction(function () use ($produit, $validated) {
            $avant = PodProduitAuditor::snapshot($produit);

            $produit->update([
                ...$this->produitAttributes($validated),
                'updated_by_user_id' => auth()->id(),
            ]);

            $this->syncChildren($produit, $validated);
            $produit->refresh();

            PodProduitAuditor::log(
                $produit,
                'updated',
                'Mise à jour du paramétrage',
                $avant,
                PodProduitAuditor::snapshot($produit),
            );
        });

        return redirect()
            ->route('pod.produits.show', $produit)
            ->with('success', 'Produit divers mis à jour.');
    }

    public function destroy(PodProduit $produit): RedirectResponse
    {
        if ($produit->statut === PodProduit::STATUT_PRODUCTION) {
            return redirect()->back()->with('error', 'Impossible de supprimer un produit en production (repassez-le en valide).');
        }

        if ($produit->operations()->exists()) {
            return redirect()->back()->with('error', 'Impossible de supprimer ce produit : des opérations y sont rattachées.');
        }

        $produit->delete();

        return redirect()
            ->route('pod.produits.index')
            ->with('success', 'Produit divers supprimé.');
    }

    public function updateStatut(Request $request, PodProduit $produit): RedirectResponse
    {
        $validated = $request->validate([
            'statut' => ['required', 'in:brouillon,valide,production'],
        ]);

        try {
            PodProduitWorkflow::assertCanTransition($produit, $validated['statut']);
        } catch (ValidationException $e) {
            return redirect()->back()->withErrors($e->errors());
        }

        $avant = $produit->statut;
        $produit->update([
            'statut' => $validated['statut'],
            'updated_by_user_id' => auth()->id(),
        ]);

        PodProduitAuditor::log(
            $produit,
            'statut',
            "Statut {$avant} → {$validated['statut']}",
            ['statut' => $avant],
            ['statut' => $validated['statut']],
        );

        return redirect()->back()->with('success', 'Statut mis à jour.');
    }

    public function updateTauxTafDefaut(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'taux_taf_defaut' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        AppSetting::updateOrCreate(
            ['key' => 'pod.taux_taf_defaut'],
            [
                'value' => (string) $validated['taux_taf_defaut'],
                'label' => 'Taux TAF par défaut (Produits divers)',
                'description' => 'Taux de taxe sur activité financière appliqué si non défini sur le produit.',
                'type' => 'number',
            ]
        );

        return redirect()->back()->with('success', 'Taux TAF par défaut enregistré.');
    }

    public function syncCachePrets(FlexcubePretCacheSync $sync): RedirectResponse
    {
        try {
            $sync->lancerEnFile();
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', 'Synchronisation Flexcube impossible : '.$e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return redirect()->back()->with('error', 'Synchronisation Flexcube échouée. Contactez le support.');
        }

        return redirect()->back()->with(
            'success',
            'Synchronisation TABLE PRETS lancée en arrière-plan. La page se mettra à jour à la fin.',
        );
    }

    public function importForm(): InertiaResponse
    {
        return Inertia::render('Pod/Import', [
            'templateHint' => 'Sheet1 : OPERATION, PRIX UNITAIRE, COMPTE PRODUIT, NEW CODE PRODUIT, LIBELLE… Feuilles optionnelles : ECRANS, CHAMPS, SCRIPTS, CONSTANTES (colonne CODE_PRODUIT).',
        ]);
    }

    public function import(Request $request): RedirectResponse
    {
        $request->validate([
            'fichier' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        $path = $request->file('fichier')->getRealPath();
        $stats = PodFicheParametrageImport::fromPath((string) $path, auth()->user());

        $msg = sprintf(
            'Import terminé : %d créé(s), %d mis à jour, %d ignoré(s). Feuilles : %d écran(s), %d champ(s), %d script(s), %d constante(s).',
            $stats['created'],
            $stats['updated'],
            $stats['skipped'],
            $stats['ecrans'] ?? 0,
            $stats['champs'] ?? 0,
            $stats['scripts'] ?? 0,
            $stats['constantes'] ?? 0,
        );

        $redirect = redirect()->route('pod.produits.index')->with('success', $msg);

        if ($stats['errors'] !== []) {
            $redirect->with('warning', implode(' ', array_slice($stats['errors'], 0, 5)));
        }

        return $redirect;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProduit(Request $request, ?PodProduit $produit = null): array
    {
        $codeRule = $produit
            ? 'required|string|max:50|unique:pod_produits,code,'.$produit->id
            : 'required|string|max:50|unique:pod_produits,code';

        if ($request->has('champs') && is_array($request->input('champs'))) {
            $request->merge([
                'champs' => collect($request->input('champs'))
                    ->map(function ($c) {
                        if (! is_array($c)) {
                            return $c;
                        }
                        if (isset($c['code'])) {
                            $c['code'] = strtoupper(trim((string) $c['code']));
                        }
                        if (isset($c['ecran_code'])) {
                            $c['ecran_code'] = strtoupper(trim((string) $c['ecran_code']));
                        }

                        return $c;
                    })
                    ->filter(function ($c) {
                        if (! is_array($c)) {
                            return false;
                        }

                        return trim((string) ($c['code'] ?? '')) !== '' || trim((string) ($c['libelle'] ?? '')) !== '';
                    })
                    ->values()
                    ->all(),
            ]);
        }

        if ($request->has('lignes') && is_array($request->input('lignes'))) {
            $request->merge([
                'lignes' => collect($request->input('lignes'))
                    ->filter(fn ($l) => is_array($l) && trim((string) ($l['compte'] ?? '')) !== '')
                    ->values()
                    ->all(),
            ]);
        }

        if ($request->has('scripts') && is_array($request->input('scripts'))) {
            $request->merge([
                'scripts' => collect($request->input('scripts'))
                    ->filter(function ($s) {
                        if (! is_array($s)) {
                            return false;
                        }
                        $requete = trim((string) ($s['parametres']['requete'] ?? ''));

                        return trim((string) ($s['code'] ?? '')) !== ''
                            || trim((string) ($s['libelle'] ?? '')) !== ''
                            || $requete !== '';
                    })
                    ->values()
                    ->all(),
            ]);
        }

        if ($request->has('constantes') && is_array($request->input('constantes'))) {
            $request->merge([
                'constantes' => collect($request->input('constantes'))
                    ->filter(fn ($c) => is_array($c) && (trim((string) ($c['code'] ?? '')) !== '' || trim((string) ($c['libelle'] ?? '')) !== ''))
                    ->values()
                    ->all(),
            ]);
        }

        if ($request->has('ecrans') && is_array($request->input('ecrans'))) {
            $request->merge([
                'ecrans' => collect($request->input('ecrans'))
                    ->map(function ($e) {
                        if (! is_array($e)) {
                            return $e;
                        }
                        if (isset($e['code'])) {
                            $e['code'] = strtoupper(trim((string) $e['code']));
                        }

                        return $e;
                    })
                    ->all(),
            ]);
        }

        $validated = $request->validate([
            'code' => $codeRule,
            'libelle' => ['required', 'string', 'max:255'],
            'type_operation' => ['nullable', 'string', 'max:255'],
            'devise' => ['required', 'string', 'max:10'],
            'code_taf' => ['nullable', 'string', 'max:50'],
            'libelle_ecriture_produit' => ['nullable', 'string', 'max:255'],
            'libelle_ecriture_taf' => ['nullable', 'string', 'max:255'],
            'compte_produit' => ['nullable', 'string', 'max:50'],
            'compte_taf' => ['nullable', 'string', 'max:50'],
            'compte_client_mask' => ['nullable', 'string', 'max:50'],
            'initiateur' => ['nullable', 'string', 'max:50'],
            'validateur' => ['nullable', 'string', 'max:50'],
            'mode_frais' => ['required', 'in:fixe,tranche,taux,mixte,manuel,gratuit'],
            'frais_fixe' => ['nullable', 'numeric', 'min:0'],
            'taux_frais' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'frais_min' => ['nullable', 'numeric', 'min:0'],
            'frais_max' => ['nullable', 'numeric', 'min:0'],
            'taux_taf' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'bareme_champ' => ['nullable', 'string', 'max:80'],
            'taxe_champ' => ['nullable', 'string', 'max:80'],
            'base_calcul' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'statut' => ['required', 'in:brouillon,valide,production'],
            'actif' => ['boolean'],
            'tranches' => ['nullable', 'array'],
            'tranches.*.libelle' => ['nullable', 'string', 'max:255'],
            'tranches.*.critere' => ['nullable', 'string', 'max:80'],
            'tranches.*.montant_min' => ['nullable', 'numeric', 'min:0'],
            'tranches.*.montant_max' => ['nullable', 'numeric', 'min:0'],
            'tranches.*.frais_fixe' => ['nullable', 'numeric', 'min:0'],
            'tranches.*.taux' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tranches.*.frais_min' => ['nullable', 'numeric', 'min:0'],
            'tranches.*.frais_max' => ['nullable', 'numeric', 'min:0'],
            'lignes' => ['nullable', 'array'],
            'lignes.*.sens' => ['required_with:lignes', 'in:D,C'],
            'lignes.*.compte' => ['required_with:lignes', 'string', 'max:50'],
            'lignes.*.libelle_ecriture' => ['nullable', 'string', 'max:255'],
            'lignes.*.nature_compte' => ['nullable', 'in:client,produit,taf,contrepartie,autre'],
            'lignes.*.type_montant' => ['nullable', 'in:frais_ht,taf,frais_plus_taf,montant_operation,fixe,pourcentage'],
            'lignes.*.montant_fixe' => ['nullable', 'numeric', 'min:0'],
            'lignes.*.taux' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lignes.*.obligatoire' => ['nullable', 'boolean'],
            'champs' => ['nullable', 'array'],
            'champs.*.code' => [
                'required_with:champs',
                'string',
                'max:80',
                'regex:/^[A-Za-z][A-Za-z0-9_]*$/',
                Rule::notIn(PodProduitChamp::CODES_RESERVES),
            ],
            'champs.*.libelle' => ['required_with:champs', 'string', 'max:255'],
            'champs.*.type' => ['required_with:champs', Rule::in(PodProduitChamp::TYPES)],
            'champs.*.obligatoire' => ['nullable', 'boolean'],
            'champs.*.visible' => ['nullable', 'boolean'],
            'champs.*.gris' => ['nullable', 'boolean'],
            'champs.*.valeur_defaut' => ['nullable', 'string', 'max:255'],
            'champs.*.options' => ['nullable', 'array'],
            'champs.*.options.max_length' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'champs.*.options.recherche' => ['nullable', 'string', 'max:80'],
            'champs.*.options.min' => ['nullable', 'numeric'],
            'champs.*.options.max' => ['nullable', 'numeric'],
            'champs.*.options.decimales' => ['nullable', 'integer', 'min:0', 'max:6'],
            'champs.*.options.valeurs' => ['nullable', 'array'],
            'champs.*.options.valeurs.*.code' => ['required_with:champs.*.options.valeurs', 'string', 'max:80'],
            'champs.*.options.valeurs.*.libelle' => ['required_with:champs.*.options.valeurs', 'string', 'max:255'],
            'champs.*.options.valeurs.*.actif' => ['nullable', 'boolean'],
            'champs.*.options.valeurs.*.ordre' => ['nullable', 'integer', 'min:0'],
            'champs.*.options.table_code' => ['nullable', 'string', 'max:80'],
            'champs.*.options.colonne_valeur' => ['nullable', 'string', 'max:80'],
            'champs.*.options.colonne_libelle' => ['nullable', 'string', 'max:80'],
            'champs.*.options.colonnes_desactivees' => ['nullable', 'array'],
            'champs.*.options.colonnes_desactivees.*' => ['string', 'max:80'],
            'champs.*.ecran_code' => ['nullable', 'string', 'max:40'],
            'ecrans' => ['nullable', 'array'],
            'ecrans.*.code' => ['required_with:ecrans', 'string', 'max:40', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            'ecrans.*.libelle' => ['required_with:ecrans', 'string', 'max:255'],
            'ecrans.*.description' => ['nullable', 'string'],
            'ecrans.*.profils' => ['nullable', 'array'],
            'ecrans.*.profils.*' => ['string', 'max:50'],
            'ecrans.*.actif' => ['nullable', 'boolean'],
            'constantes' => ['nullable', 'array'],
            'constantes.*.code' => ['required_with:constantes', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            'constantes.*.libelle' => ['required_with:constantes', 'string', 'max:255'],
            'constantes.*.type' => ['required_with:constantes', Rule::in(PodProduitConstante::TYPES)],
            'constantes.*.mode' => ['required_with:constantes', Rule::in(PodProduitConstante::MODES)],
            'constantes.*.valeur_reference' => ['nullable', 'string', 'max:255'],
            'constantes.*.obligatoire' => ['nullable', 'boolean'],
            'scripts' => ['nullable', 'array'],
            'scripts.*.code' => ['required_with:scripts', 'string', 'max:80', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            'scripts.*.libelle' => ['required_with:scripts', 'string', 'max:255'],
            'scripts.*.moteur' => ['required_with:scripts', Rule::in(array_keys(PodScriptRegistry::MOTEURS))],
            'scripts.*.parametres' => ['nullable', 'array'],
            'scripts.*.parametres.requete' => ['nullable', 'string', 'max:20000'],
            'scripts.*.description' => ['nullable', 'string'],
            'scripts.*.actif' => ['nullable', 'boolean'],
        ]);

        foreach ($validated['champs'] ?? [] as $i => $champ) {
            if (($champ['type'] ?? '') !== PodProduitChamp::TYPE_TABLE) {
                continue;
            }
            $opts = $champ['options'] ?? [];
            if (empty($opts['table_code']) || empty($opts['colonne_valeur']) || empty($opts['colonne_libelle'])) {
                throw ValidationException::withMessages([
                    "champs.{$i}.options.table_code" => 'Pour un champ Table, renseignez la table, la colonne valeur et la colonne libellé.',
                ]);
            }
        }

        $codes = collect($validated['champs'] ?? [])
            ->map(fn ($c) => strtoupper(trim((string) ($c['code'] ?? ''))))
            ->filter();
        if ($codes->count() !== $codes->unique()->count()) {
            throw ValidationException::withMessages([
                'champs' => 'Chaque code de champ doit être unique sur le produit.',
            ]);
        }

        $ecranCodes = collect($validated['ecrans'] ?? [])
            ->map(fn ($e) => strtoupper(trim((string) ($e['code'] ?? ''))))
            ->filter();
        if ($ecranCodes->count() !== $ecranCodes->unique()->count()) {
            throw ValidationException::withMessages([
                'ecrans' => 'Chaque code d’écran doit être unique sur le produit.',
            ]);
        }

        foreach ($validated['champs'] ?? [] as $i => $champ) {
            $ecranCode = strtoupper(trim((string) ($champ['ecran_code'] ?? '')));
            if ($ecranCode !== '' && ! $ecranCodes->contains($ecranCode)) {
                throw ValidationException::withMessages([
                    "champs.{$i}.ecran_code" => "L’écran « {$ecranCode} » n’existe pas sur ce produit.",
                ]);
            }
        }

        $scriptCodes = collect($validated['scripts'] ?? [])
            ->map(fn ($s) => strtoupper(trim((string) ($s['code'] ?? ''))))
            ->filter();
        if ($scriptCodes->count() !== $scriptCodes->unique()->count()) {
            throw ValidationException::withMessages([
                'scripts' => 'Chaque code de script doit être unique.',
            ]);
        }

        foreach ($validated['scripts'] ?? [] as $i => $script) {
            $requete = trim((string) ($script['parametres']['requete'] ?? ''));
            if (($script['moteur'] ?? '') !== 'requete' || $requete === '') {
                continue;
            }
            try {
                FlexcubeQueryRunner::assertLectureSeule($requete);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages([
                    "scripts.{$i}.code" => 'Script « '.($script['code'] ?? '').' » : '.$e->getMessage(),
                ]);
            }
        }

        foreach ($validated['champs'] ?? [] as $i => $champ) {
            $recherche = strtoupper(trim((string) ($champ['options']['recherche'] ?? '')));
            if ($recherche !== '' && ! $scriptCodes->contains($recherche)) {
                throw ValidationException::withMessages([
                    "champs.{$i}.code" => "La recherche du champ « {$champ['libelle']} » utilise le script « {$recherche} », absent du produit.",
                ]);
            }
        }

        $constanteCodes = collect($validated['constantes'] ?? [])
            ->map(fn ($c) => strtoupper(trim((string) ($c['code'] ?? ''))))
            ->filter();
        if ($constanteCodes->count() !== $constanteCodes->unique()->count()) {
            throw ValidationException::withMessages([
                'constantes' => 'Chaque code de constante doit être unique.',
            ]);
        }

        foreach ($validated['constantes'] ?? [] as $i => $c) {
            $mode = $c['mode'] ?? '';
            $ref = trim((string) ($c['valeur_reference'] ?? ''));
            if (in_array($mode, ['champ', 'script', 'schema'], true) && $ref === '') {
                throw ValidationException::withMessages([
                    "constantes.{$i}.valeur_reference" => 'La référence est obligatoire pour ce mode.',
                ]);
            }
            if ($mode === 'script' && ! $scriptCodes->contains(strtoupper($ref))) {
                throw ValidationException::withMessages([
                    "constantes.{$i}.valeur_reference" => "Script « {$ref} » inconnu sur ce produit.",
                ]);
            }
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function produitAttributes(array $validated): array
    {
        return [
            'code' => $validated['code'],
            'libelle' => $validated['libelle'],
            'type_operation' => $validated['type_operation'] ?? null,
            'devise' => $validated['devise'],
            'code_taf' => $validated['code_taf'] ?? null,
            'libelle_ecriture_produit' => $validated['libelle_ecriture_produit'] ?? null,
            'libelle_ecriture_taf' => $validated['libelle_ecriture_taf'] ?? null,
            'compte_produit' => $validated['compte_produit'] ?? null,
            'compte_taf' => $validated['compte_taf'] ?? null,
            'compte_client_mask' => $validated['compte_client_mask'] ?? '251XXXXXX',
            'initiateur' => $validated['initiateur'] ?? null,
            'validateur' => $validated['validateur'] ?? null,
            'mode_frais' => $validated['mode_frais'],
            'frais_fixe' => $validated['frais_fixe'] ?? null,
            'taux_frais' => $validated['taux_frais'] ?? null,
            'frais_min' => $validated['frais_min'] ?? null,
            'frais_max' => $validated['frais_max'] ?? null,
            'taux_taf' => $validated['taux_taf'] ?? null,
            'bareme_champ' => filled($validated['bareme_champ'] ?? null) ? strtoupper(trim((string) $validated['bareme_champ'])) : null,
            'taxe_champ' => filled($validated['taxe_champ'] ?? null) ? strtoupper(trim((string) $validated['taxe_champ'])) : null,
            'base_calcul' => $validated['base_calcul'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'statut' => $validated['statut'],
            'actif' => (bool) ($validated['actif'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function syncChildren(PodProduit $produit, array $validated): void
    {
        $produit->tranches()->delete();
        $produit->lignesComptables()->delete();

        foreach ($validated['tranches'] ?? [] as $order => $tranche) {
            PodTrancheFrais::create([
                'pod_produit_id' => $produit->id,
                'libelle' => $tranche['libelle'] ?? null,
                'critere' => filled($tranche['critere'] ?? null) ? trim((string) $tranche['critere']) : null,
                'montant_min' => $tranche['montant_min'] ?? 0,
                'montant_max' => $tranche['montant_max'] ?? null,
                'frais_fixe' => $tranche['frais_fixe'] ?? null,
                'taux' => $tranche['taux'] ?? null,
                'frais_min' => $tranche['frais_min'] ?? null,
                'frais_max' => $tranche['frais_max'] ?? null,
                'sort_order' => $order,
            ]);
        }

        foreach ($validated['lignes'] ?? [] as $order => $ligne) {
            PodLigneComptable::create([
                'pod_produit_id' => $produit->id,
                'sort_order' => $order,
                'sens' => $ligne['sens'],
                'compte' => $ligne['compte'],
                'libelle_ecriture' => $ligne['libelle_ecriture'] ?? null,
                'nature_compte' => $ligne['nature_compte'] ?? 'autre',
                'type_montant' => $ligne['type_montant'] ?? 'frais_ht',
                'montant_fixe' => $ligne['montant_fixe'] ?? null,
                'taux' => $ligne['taux'] ?? null,
                'obligatoire' => (bool) ($ligne['obligatoire'] ?? true),
            ]);
        }

        $produit->champs()->delete();
        $produit->ecrans()->delete();

        $ecranIdsByCode = [];
        foreach ($validated['ecrans'] ?? [] as $order => $ecran) {
            $code = strtoupper(trim((string) $ecran['code']));
            $created = PodProduitEcran::create([
                'pod_produit_id' => $produit->id,
                'code' => $code,
                'libelle' => $ecran['libelle'],
                'description' => $ecran['description'] ?? null,
                'profils' => array_values($ecran['profils'] ?? []),
                'actif' => array_key_exists('actif', $ecran) ? (bool) $ecran['actif'] : true,
                'sort_order' => $order,
            ]);
            $ecranIdsByCode[$code] = $created->id;
        }

        foreach ($validated['champs'] ?? [] as $order => $champ) {
            $type = $champ['type'];
            $options = $this->normalizeChampOptions($type, $champ['options'] ?? []);
            $ecranCode = strtoupper(trim((string) ($champ['ecran_code'] ?? '')));

            PodProduitChamp::create([
                'pod_produit_id' => $produit->id,
                'pod_produit_ecran_id' => $ecranCode !== '' ? ($ecranIdsByCode[$ecranCode] ?? null) : null,
                'code' => strtoupper(trim((string) $champ['code'])),
                'libelle' => $champ['libelle'],
                'type' => $type,
                'obligatoire' => (bool) ($champ['obligatoire'] ?? false),
                'visible' => array_key_exists('visible', $champ) ? (bool) $champ['visible'] : true,
                'gris' => (bool) ($champ['gris'] ?? false),
                'valeur_defaut' => $champ['valeur_defaut'] ?? null,
                'options' => $options,
                'sort_order' => $order,
            ]);
        }

        $produit->scripts()->delete();
        foreach ($validated['scripts'] ?? [] as $order => $script) {
            PodProduitScript::create([
                'pod_produit_id' => $produit->id,
                'code' => strtoupper(trim((string) $script['code'])),
                'libelle' => $script['libelle'],
                'moteur' => $script['moteur'],
                'parametres' => $script['parametres'] ?? [],
                'description' => $script['description'] ?? null,
                'actif' => array_key_exists('actif', $script) ? (bool) $script['actif'] : true,
                'sort_order' => $order,
            ]);
        }

        $produit->constantes()->delete();
        foreach ($validated['constantes'] ?? [] as $order => $constante) {
            PodProduitConstante::create([
                'pod_produit_id' => $produit->id,
                'code' => strtoupper(trim((string) $constante['code'])),
                'libelle' => $constante['libelle'],
                'type' => $constante['type'],
                'mode' => $constante['mode'],
                'valeur_reference' => $constante['valeur_reference'] ?? null,
                'obligatoire' => (bool) ($constante['obligatoire'] ?? false),
                'sort_order' => $order,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function normalizeChampOptions(string $type, array $options): array
    {
        return match ($type) {
            PodProduitChamp::TYPE_TEXTE => [
                'max_length' => isset($options['max_length']) ? (int) $options['max_length'] : null,
                'recherche' => filled($options['recherche'] ?? null) ? strtoupper(trim((string) $options['recherche'])) : null,
            ],
            PodProduitChamp::TYPE_NUMERIQUE => [
                'min' => $options['min'] ?? null,
                'max' => $options['max'] ?? null,
                'decimales' => isset($options['decimales']) ? (int) $options['decimales'] : 2,
            ],
            PodProduitChamp::TYPE_LISTE => [
                'valeurs' => collect($options['valeurs'] ?? [])
                    ->values()
                    ->map(function ($v, $i) {
                        return [
                            'code' => trim((string) ($v['code'] ?? '')),
                            'libelle' => (string) ($v['libelle'] ?? ''),
                            'actif' => array_key_exists('actif', $v) ? (bool) $v['actif'] : true,
                            'ordre' => (int) ($v['ordre'] ?? $i),
                        ];
                    })
                    ->filter(fn ($v) => $v['code'] !== '')
                    ->values()
                    ->all(),
            ],
            PodProduitChamp::TYPE_TABLE => [
                'table_code' => strtoupper(trim((string) ($options['table_code'] ?? ''))),
                'colonne_valeur' => strtoupper(trim((string) ($options['colonne_valeur'] ?? ''))),
                'colonne_libelle' => strtoupper(trim((string) ($options['colonne_libelle'] ?? ''))),
                'colonnes_desactivees' => collect($options['colonnes_desactivees'] ?? [])
                    ->map(fn ($c) => strtoupper(trim((string) $c)))
                    ->filter()
                    ->values()
                    ->all(),
            ],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function listPayload(PodProduit $p): array
    {
        return [
            'id' => $p->id,
            'code' => $p->code,
            'libelle' => $p->libelle,
            'type_operation' => $p->type_operation,
            'code_taf' => $p->code_taf,
            'compte_produit' => $p->compte_produit,
            'initiateur' => $p->initiateur,
            'mode_frais' => $p->mode_frais,
            'frais_fixe' => $p->frais_fixe,
            'taux_frais' => $p->taux_frais,
            'taux_taf_effectif' => $p->tauxTafEffectif(),
            'taxe_champ' => $p->taxe_champ,
            'bareme_champ' => $p->bareme_champ,
            'statut' => $p->statut,
            'actif' => $p->actif,
            'tranches_count' => $p->tranches_count ?? 0,
            'lignes_count' => $p->lignes_comptables_count ?? 0,
            'ecrans_count' => $p->ecrans_count ?? 0,
            'champs_count' => $p->champs_count ?? 0,
            'operations_count' => $p->operations_count ?? 0,
            'show_url' => route('pod.produits.show', $p),
            'edit_url' => route('pod.produits.edit', $p),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detailPayload(PodProduit $p): array
    {
        return [
            'id' => $p->id,
            'code' => $p->code,
            'libelle' => $p->libelle,
            'type_operation' => $p->type_operation,
            'devise' => $p->devise,
            'code_taf' => $p->code_taf,
            'libelle_ecriture_produit' => $p->libelle_ecriture_produit,
            'libelle_ecriture_taf' => $p->libelle_ecriture_taf,
            'compte_produit' => $p->compte_produit,
            'compte_taf' => $p->compte_taf,
            'compte_client_mask' => $p->compte_client_mask,
            'initiateur' => $p->initiateur,
            'validateur' => $p->validateur,
            'mode_frais' => $p->mode_frais,
            'frais_fixe' => $p->frais_fixe,
            'taux_frais' => $p->taux_frais,
            'frais_min' => $p->frais_min,
            'frais_max' => $p->frais_max,
            'taux_taf' => $p->taux_taf,
            'taux_taf_effectif' => $p->tauxTafEffectif(),
            'bareme_champ' => $p->bareme_champ,
            'taxe_champ' => $p->taxe_champ,
            'base_calcul' => $p->base_calcul,
            'notes' => $p->notes,
            'statut' => $p->statut,
            'actif' => $p->actif,
            'created_by_name' => $p->createdBy?->name,
            'updated_by_name' => $p->updatedBy?->name,
            'tranches' => $p->tranches->map(fn (PodTrancheFrais $t) => [
                'id' => $t->id,
                'libelle' => $t->libelle,
                'critere' => $t->critere,
                'montant_min' => $t->montant_min,
                'montant_max' => $t->montant_max,
                'frais_fixe' => $t->frais_fixe,
                'taux' => $t->taux,
                'frais_min' => $t->frais_min,
                'frais_max' => $t->frais_max,
                'sort_order' => $t->sort_order,
            ])->values(),
            'lignes' => $p->lignesComptables->map(fn (PodLigneComptable $l) => [
                'id' => $l->id,
                'sens' => $l->sens,
                'compte' => $l->compte,
                'libelle_ecriture' => $l->libelle_ecriture,
                'nature_compte' => $l->nature_compte,
                'type_montant' => $l->type_montant,
                'montant_fixe' => $l->montant_fixe,
                'taux' => $l->taux,
                'obligatoire' => $l->obligatoire,
                'sort_order' => $l->sort_order,
            ])->values(),
            'champs' => $p->champs->map(fn (PodProduitChamp $c) => [
                'id' => $c->id,
                'code' => $c->code,
                'libelle' => $c->libelle,
                'type' => $c->type,
                'obligatoire' => $c->obligatoire,
                'visible' => $c->visible,
                'gris' => $c->gris,
                'valeur_defaut' => $c->valeur_defaut,
                'options' => $c->options ?? [],
                'sort_order' => $c->sort_order,
                'ecran_code' => $c->ecran?->code,
                'valeurs' => match ($c->type) {
                    PodProduitChamp::TYPE_LISTE => $c->valeursListeActives(),
                    PodProduitChamp::TYPE_TABLE => $c->valeursTableActives(),
                    default => [],
                },
            ])->values(),
            'ecrans' => ($p->relationLoaded('ecrans') ? $p->ecrans : $p->ecrans()->get())->map(fn (PodProduitEcran $e) => [
                'id' => $e->id,
                'code' => $e->code,
                'libelle' => $e->libelle,
                'description' => $e->description,
                'profils' => $e->profils ?? [],
                'actif' => $e->actif,
                'sort_order' => $e->sort_order,
            ])->values(),
            'constantes' => ($p->relationLoaded('constantes') ? $p->constantes : collect())->map(fn (PodProduitConstante $c) => [
                'code' => $c->code,
                'libelle' => $c->libelle,
                'type' => $c->type,
                'mode' => $c->mode,
                'valeur_reference' => $c->valeur_reference,
                'obligatoire' => $c->obligatoire,
            ])->values(),
            'scripts' => ($p->relationLoaded('scripts') ? $p->scripts : collect())->map(fn (PodProduitScript $s) => [
                'code' => $s->code,
                'libelle' => $s->libelle,
                'moteur' => $s->moteur,
                'parametres' => $s->parametres ?? [],
                'description' => $s->description,
                'actif' => $s->actif,
            ])->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * @return list<array{slug: string, nom: string}>
     */
    private function roleOptions(): array
    {
        return Role::query()
            ->where('actif', true)
            ->orderBy('nom')
            ->get(['slug', 'nom', 'label'])
            ->map(fn (Role $role) => [
                'slug' => (string) $role->slug,
                'nom' => (string) ($role->nom ?: $role->label ?: $role->slug),
            ])
            ->filter(fn (array $role) => $role['slug'] !== '')
            ->values()
            ->all();
    }

    private function formMeta(): array
    {
        return [
            'statuts' => [
                PodProduit::STATUT_BROUILLON,
                PodProduit::STATUT_VALIDE,
                PodProduit::STATUT_PRODUCTION,
            ],
            'modesFrais' => [
                PodProduit::MODE_FIXE,
                PodProduit::MODE_TRANCHE,
                PodProduit::MODE_TAUX,
                PodProduit::MODE_MIXTE,
                PodProduit::MODE_MANUEL,
                PodProduit::MODE_GRATUIT,
            ],
            'naturesCompte' => ['client', 'produit', 'taf', 'contrepartie', 'autre'],
            'typesMontant' => ['frais_ht', 'taf', 'frais_plus_taf', 'montant_operation', 'fixe', 'pourcentage'],
            'initiateurs' => $this->roleOptions(),
            'typesChamp' => PodProduitChamp::TYPES,
            'profilsEcran' => PodProduitEcran::profilOptions(),
            'ecranTemplates' => PodProduitEcran::TEMPLATES,
            'modesConstante' => PodProduitConstante::MODES,
            'typesConstante' => PodProduitConstante::TYPES,
            'moteursScript' => PodScriptRegistry::options(),
            'tablesSources' => PodDataTable::query()
                ->where('actif', true)
                ->with(['columns' => fn ($q) => $q->where('actif', true)->orderBy('sort_order')])
                ->orderBy('code')
                ->get()
                ->map(fn (PodDataTable $t) => [
                    'code' => $t->code,
                    'libelle' => $t->libelle,
                    'columns' => $t->columns->map(fn ($c) => [
                        'code' => $c->code,
                        'libelle' => $c->libelle,
                    ])->values(),
                ])
                ->values(),
        ];
    }
}
