<?php

namespace App\Http\Controllers\Configuration;

use App\Http\Controllers\Controller;
use App\Models\CoficarteApporteur;
use App\Services\Integrations\FlexcubeApporteurSync;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ApporteurAffaireController extends Controller
{
    public function index(Request $request)
    {
        $filters = array_filter([
            'q' => $request->input('q'),
            'statut' => $request->input('statut'),
        ], static fn ($v) => $v !== null && $v !== '');

        $query = CoficarteApporteur::query()
            ->whereNull('agence_id')
            ->orderBy('nom');

        if (! empty($filters['q'])) {
            $term = '%'.trim((string) $filters['q']).'%';
            $query->where(function ($w) use ($term) {
                $w->where('code', 'like', $term)->orWhere('nom', 'like', $term);
            });
        }

        if (($filters['statut'] ?? null) === 'actif') {
            $query->where('actif', true);
        } elseif (($filters['statut'] ?? null) === 'inactif') {
            $query->where('actif', false);
        }

        $apporteurs = $query
            ->paginate(15)
            ->withQueryString()
            ->through(fn (CoficarteApporteur $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'nom' => $a->nom,
                'actif' => (bool) $a->actif,
            ]);

        return Inertia::render('Configuration/ApporteursAffaires/Index', [
            'apporteurs' => $apporteurs,
            'filters' => $filters,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:64', Rule::unique('coficarte_apporteurs', 'code')],
            'nom' => 'required|string|max:191',
        ]);

        CoficarteApporteur::create([
            'agence_id' => null,
            'code' => $validated['code'],
            'nom' => $validated['nom'],
            'telephone' => null,
            'email' => null,
            'actif' => true,
        ]);

        return redirect()->back()->with('success', 'Apporteur d’affaires créé.');
    }

    public function update(Request $request, CoficarteApporteur $coficarteApporteur)
    {
        if ($coficarteApporteur->agence_id !== null) {
            abort(404);
        }

        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:64',
                Rule::unique('coficarte_apporteurs', 'code')->ignore($coficarteApporteur->id),
            ],
            'nom' => 'required|string|max:191',
        ]);

        $coficarteApporteur->update([
            ...$validated,
            'actif' => $request->boolean('actif'),
        ]);

        return redirect()->back()->with('success', 'Apporteur d’affaires mis à jour.');
    }

    public function destroy(CoficarteApporteur $coficarteApporteur)
    {
        if ($coficarteApporteur->agence_id !== null) {
            abort(404);
        }

        $coficarteApporteur->update(['actif' => false]);

        return redirect()->back()->with('success', 'Apporteur d’affaires désactivé.');
    }

    public function syncFlexcube(FlexcubeApporteurSync $sync)
    {
        try {
            $resultat = $sync->synchroniser();
        } catch (\RuntimeException $e) {
            return back()->with('error', 'Synchronisation Flexcube impossible : '.$e->getMessage());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Synchronisation Flexcube échouée. Contactez le support.');
        }

        $message = "Synchronisation Flexcube : {$resultat['crees']} créé(s), {$resultat['mis_a_jour']} mis à jour, {$resultat['inchanges']} inchangé(s)";
        if ($resultat['ignores'] > 0) {
            $message .= ", {$resultat['ignores']} ignoré(s)";
        }
        $message .= " sur {$resultat['total_flexcube']} lu(s) dans Flexcube.";

        $redirect = back()->with('success', $message);
        if ($resultat['erreurs'] !== []) {
            $redirect->with('warning', implode(' ', array_slice($resultat['erreurs'], 0, 5)));
        }

        return $redirect;
    }
}
