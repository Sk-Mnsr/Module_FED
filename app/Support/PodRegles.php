<?php

namespace App\Support;

use App\Models\PodOperation;
use App\Models\PodProduit;
use App\Models\PodProduitChamp;

/**
 * Règles de gestion d’un produit (colonne pod_produits.regles), contrôlées à la soumission,
 * à chaque validation d’étape et à la reprise :
 *
 *  - blocages   : [{champ, valeurs[], message, suspendre?, si?: {CHAMP: [valeurs]}}]
 *                 la valeur du champ figure dans « valeurs » → étape refusée (ou dossier suspendu si « suspendre »).
 *  - plafonds   : [{champ, max, message}] la valeur de « champ » ne doit pas dépasser celle du champ « max ».
 *  - uniques    : [{champ, statuts[], message}] aucune autre opération du produit, dans ces statuts, avec la même valeur.
 *  - rafraichir : bool — relance toutes les recherches Flexcube déjà faites avant chaque validation.
 *  - instantane : [codes] — valeurs conservées à chaque contrôle (historique des soldes utilisés pour décider).
 *
 * Les messages acceptent des variables {CODE} remplacées par la valeur du champ.
 */
final class PodRegles
{
    /**
     * À la reprise, seuls les blocages « suspendre » comptent : les autres portent sur des étapes
     * qui seront de nouveau traitées.
     *
     * @param  array<string, mixed>  $saisies
     * @return list<array{message: string, suspendre: bool}>
     */
    public static function violations(PodProduit $produit, array $saisies, ?PodOperation $operation = null, bool $reprise = false): array
    {
        $regles = self::regles($produit);
        $out = [];

        foreach ($regles['blocages'] ?? [] as $regle) {
            if ($reprise && ! ($regle['suspendre'] ?? false)) {
                continue;
            }
            $code = strtoupper((string) ($regle['champ'] ?? ''));
            $valeur = $saisies[$code] ?? null;
            if ($valeur === null || $valeur === '' || ! self::conditionRemplie($regle['si'] ?? [], $saisies)) {
                continue;
            }
            $interdites = array_map(fn ($v) => strtoupper((string) $v), (array) ($regle['valeurs'] ?? []));
            if (in_array(strtoupper(trim((string) $valeur)), $interdites, true)) {
                $out[] = [
                    'message' => self::message($produit, (string) ($regle['message'] ?? "Valeur bloquante pour {$code}."), $saisies),
                    'suspendre' => (bool) ($regle['suspendre'] ?? false),
                ];
            }
        }

        foreach ($regles['plafonds'] ?? [] as $regle) {
            $valeur = $saisies[strtoupper((string) ($regle['champ'] ?? ''))] ?? null;
            $max = $saisies[strtoupper((string) ($regle['max'] ?? ''))] ?? null;
            if (is_numeric($valeur) && is_numeric($max) && (float) $valeur > (float) $max) {
                $out[] = [
                    'message' => self::message($produit, (string) ($regle['message'] ?? 'Montant supérieur au plafond.'), $saisies),
                    'suspendre' => false,
                ];
            }
        }

        foreach ($regles['uniques'] ?? [] as $regle) {
            $code = strtoupper((string) ($regle['champ'] ?? ''));
            $valeur = trim((string) ($saisies[$code] ?? ''));
            if ($code === '' || $valeur === '') {
                continue;
            }
            $doublon = PodOperation::query()
                ->where('pod_produit_id', $produit->id)
                ->whereIn('statut', (array) ($regle['statuts'] ?? []))
                ->when($operation?->id, fn ($q, $id) => $q->whereKeyNot($id))
                ->whereRaw('upper(trim(champs_saisis->>?)) = ?', [$code, strtoupper($valeur)])
                ->exists();
            if ($doublon) {
                $out[] = [
                    'message' => self::message($produit, (string) ($regle['message'] ?? "« {$valeur} » est déjà utilisé par un autre dossier."), $saisies),
                    'suspendre' => false,
                ];
            }
        }

        return $out;
    }

    public static function rafraichir(PodProduit $produit): bool
    {
        return (bool) (self::regles($produit)['rafraichir'] ?? false);
    }

    /**
     * @param  array<string, mixed>  $saisies
     * @return array<string, mixed>|null
     */
    public static function instantane(PodProduit $produit, array $saisies, ?string $etape): ?array
    {
        $codes = (array) (self::regles($produit)['instantane'] ?? []);
        if ($codes === []) {
            return null;
        }

        $valeurs = [];
        foreach ($codes as $code) {
            $code = strtoupper((string) $code);
            $valeurs[$code] = $saisies[$code] ?? null;
        }

        return ['etape' => $etape, 'date' => now()->toIso8601String(), 'valeurs' => $valeurs];
    }

    /**
     * @return array<string, mixed>
     */
    private static function regles(PodProduit $produit): array
    {
        return is_array($produit->regles) ? $produit->regles : [];
    }

    /**
     * @param  array<string, list<string>>  $conditions
     * @param  array<string, mixed>  $saisies
     */
    private static function conditionRemplie(array $conditions, array $saisies): bool
    {
        foreach ($conditions as $code => $valeurs) {
            $valeur = strtoupper(trim((string) ($saisies[strtoupper((string) $code)] ?? '')));
            if (! in_array($valeur, array_map(fn ($v) => strtoupper((string) $v), (array) $valeurs), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $saisies
     */
    private static function message(PodProduit $produit, string $modele, array $saisies): string
    {
        $produit->loadMissing('champs');

        return (string) preg_replace_callback('/\{([A-Z0-9_]+)\}/', function (array $m) use ($produit, $saisies) {
            $valeur = $saisies[$m[1]] ?? null;
            if ($valeur === null || $valeur === '') {
                return '—';
            }
            $champ = $produit->champs->firstWhere('code', $m[1]);
            if ($champ?->type === PodProduitChamp::TYPE_NUMERIQUE && is_numeric($valeur)) {
                return number_format((float) $valeur, 0, ',', ' ');
            }

            return (string) $valeur;
        }, $modele);
    }
}
