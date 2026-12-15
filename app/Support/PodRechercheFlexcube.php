<?php

namespace App\Support;

use App\Models\PodCachePret;
use App\Models\PodProduit;
use App\Models\PodProduitChamp;
use App\Models\PodProduitScript;
use App\Services\Integrations\FlexcubeQueryRunner;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Recherche déclenchée par un champ (options.recherche = code script) :
 *  - moteur « requete »     → SELECT Flexcube
 *  - moteur « cache_prets » → table locale pod_cache_prets
 *
 * Les colonnes renvoyées remplissent les champs de même code et les infos client de l’opération.
 */
final class PodRechercheFlexcube
{
    /** Colonnes résultat → champs système de l’opération. */
    private const SYSTEME = [
        'compte_client' => ['COMPTE', 'COMPTE_CLIENT', 'NO_COMPTE'],
        'code_agence' => ['CODE_AGENCE'],
        'nom_client' => ['NOM_CLIENT'],
    ];

    public function __construct(private readonly FlexcubeQueryRunner $runner) {}

    public static function scriptCode(PodProduitChamp $champ): ?string
    {
        $code = strtoupper(trim((string) (($champ->options ?? [])['recherche'] ?? '')));

        return $code !== '' ? $code : null;
    }

    /**
     * @param  array<string, mixed>  $saisies
     * @return array{ligne: array<string, mixed>, valeurs: array<string, mixed>, systeme: array<string, string|null>}
     */
    public function rechercher(PodProduit $produit, PodProduitChamp $champ, array $saisies): array
    {
        $code = self::scriptCode($champ);
        if ($code === null) {
            throw new RuntimeException("Le champ « {$champ->libelle} » n’a pas de recherche.");
        }

        $produit->loadMissing(['scripts', 'champs']);
        /** @var PodProduitScript|null $script */
        $script = $produit->scripts->first(fn (PodProduitScript $s) => strtoupper($s->code) === $code);
        if (! $script || ! $script->actif) {
            throw new RuntimeException("Script de recherche « {$code} » introuvable ou inactif.");
        }

        $ligne = match ($script->moteur) {
            'cache_prets' => $this->depuisCache($produit, $champ, $script, $saisies),
            'requete' => $this->depuisFlexcube($produit, $champ, $script, $saisies),
            default => throw new RuntimeException("Le script « {$code} » n’est pas un script de recherche (moteur {$script->moteur})."),
        };

        $codesChamps = $produit->champs->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();

        $valeurs = [];
        foreach ($ligne as $colonne => $valeur) {
            $col = strtoupper((string) $colonne);
            if (in_array($col, $codesChamps, true) && $col !== strtoupper($champ->code)) {
                $valeurs[$col] = $valeur;
            }
        }

        $systeme = [];
        foreach (self::SYSTEME as $cible => $colonnes) {
            foreach ($colonnes as $colonne) {
                if (array_key_exists($colonne, $ligne) && $ligne[$colonne] !== null && $ligne[$colonne] !== '') {
                    $systeme[$cible] = (string) $ligne[$colonne];
                    break;
                }
            }
        }

        return ['ligne' => $ligne, 'valeurs' => $valeurs, 'systeme' => $systeme];
    }

    /**
     * @param  Collection<int, PodProduitChamp>  $champs
     * @param  array<string, mixed>  $saisies
     * @return array{saisies: array<string, mixed>, systeme: array<string, string|null>}
     *
     * @throws ValidationException
     */
    public function appliquer(PodProduit $produit, Collection $champs, array $saisies): array
    {
        $systeme = [];

        foreach ($champs as $champ) {
            if (self::scriptCode($champ) === null) {
                continue;
            }
            $valeur = $saisies[$champ->code] ?? null;
            if (($valeur === null || $valeur === '') && ! $champ->obligatoire) {
                continue;
            }

            try {
                $resultat = $this->rechercher($produit, $champ, $saisies);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(["champs_saisis.{$champ->code}" => $e->getMessage()]);
            }

            $saisies = array_merge($saisies, $resultat['valeurs']);
            $systeme = array_merge($systeme, $resultat['systeme']);
        }

        return ['saisies' => $saisies, 'systeme' => $systeme];
    }

    /**
     * @param  array<string, mixed>  $saisies
     * @return array<string, mixed>
     */
    private function depuisCache(PodProduit $produit, PodProduitChamp $champ, PodProduitScript $script, array $saisies): array
    {
        $cle = strtoupper(trim((string) (($script->parametres ?? [])['cle'] ?? $champ->code)));
        $valeur = trim((string) ($saisies[$cle] ?? $saisies[$champ->code] ?? ''));
        if ($valeur === '') {
            $libelle = $produit->champs->firstWhere('code', $cle)?->libelle ?? $cle;
            throw new RuntimeException("Renseignez « {$libelle} » avant la recherche.");
        }

        $pret = PodCachePret::query()->where('no_pret', $valeur)->first();
        if ($pret === null) {
            throw new RuntimeException(
                "Le prêt {$valeur} est introuvable dans le cache local. Vérifiez le numéro ou lancez une actualisation du cache."
            );
        }

        $compte = $this->compteRenseigne($pret->compte);
        $pep = $this->compteRenseigne($pret->cpt_pep);
        $depot = $this->compteRenseigne($pret->cpt_depot_garantie);

        $soldes = $this->soldesLive($script, $compte, $pep, $depot);

        $soldeCpte = $soldes['par_compte'][$compte] ?? 0.0;
        $soldePep = $pep !== null ? ($soldes['par_compte'][$pep] ?? 0.0) : 0.0;
        $soldeDepot = $depot !== null ? ($soldes['par_compte'][$depot] ?? 0.0) : 0.0;
        $besoin = $soldes['encours_global_due'] ?? (float) ($pret->mt_global_due_a_date ?? 0);
        $dispo = $soldeCpte + $soldePep + $soldeDepot;
        $garanties = $soldePep + $soldeDepot;
        $couverture = match (true) {
            $besoin < 0 => 'IMPOSSIBLE',
            $dispo > $besoin => 'SUFFISANTE',
            abs($dispo - $besoin) < 0.005 => 'EXACTE',
            default => 'INSUFFISANTE',
        };

        return [
            'NO_PRET' => $pret->no_pret,
            'CODE_AGENCE' => $pret->code_agence,
            'NOM_AGENCE' => $pret->nom_agence,
            'MATRICULE_CLIENT' => $pret->matricule_client,
            'NOM_CLIENT' => $pret->nom_client,
            'TELEPHONE' => $pret->telephone,
            'CODE_GESTION_PRET' => $pret->code_gestion_pret,
            'CHARGE_AFFAIRE' => $pret->charge_affaire,
            'TYPE_PRET' => $pret->type_pret,
            'COMPTE' => $pret->compte,
            'MONTANT_CAPITAL_ACCORDE' => $this->num($pret->montant_capital_accorde),
            'ENCOURS_TOTAL' => $this->num($pret->encours_total),
            'ENCOURS_SAIN' => $this->num($pret->encours_sain),
            'ENCOURS_IMPAYE' => $this->num($pret->encours_impaye),
            'POURCENTAGE_REMBOURSEMENT' => $this->num($pret->pourcentage_remboursement),
            'MT_GLOBAL_DUE_A_DATE' => $this->num($pret->mt_global_due_a_date),
            'ETAT_EXIGIBLE_M_1' => $this->num($pret->etat_exigible_m_1),
            'TOTAL_CHARGE' => $this->num($pret->total_charge),
            'STATUT_PRET' => $pret->statut_pret,
            'STATUT_DECLASSEMENT' => $pret->statut_declassement,
            'CPT_PEP' => $pret->cpt_pep,
            'CPT_DEPOT_GARANTIE' => $pret->cpt_depot_garantie,
            'MONTANT_DEPOT_GARANTIE_INITIAL' => $this->num($pret->montant_depot_garantie_initial),
            // Soldes toujours lus en direct dans Flexcube
            'SOLDE_CPTE' => $this->num($soldeCpte),
            'SOLDE_PEP' => $this->num($soldePep),
            'SOLDE_DEPOT_GARANTIE' => $this->num($soldeDepot),
            'ENCOURS_GLOBAL_DUE' => $this->num($besoin),
            'DISPONIBILITES' => $this->num($dispo),
            'MONTANT_A_SOLDER' => $this->num($besoin),
            'COUVERTURE' => $couverture,
            'RELIQUAT' => $this->num(max($dispo - $besoin, 0)),
            'DEFICIT' => $this->num(max($besoin - $dispo, 0)),
            'MONTANT_LIBERABLE' => $this->num(min($garanties, max($dispo - $besoin, 0))),
        ];
    }

    /**
     * Relit les soldes nets Flexcube pour le compte de remboursement, le PEP et le dépôt.
     *
     * @return array{par_compte: array<string, float>, encours_global_due: float|null}
     */
    private function soldesLive(PodProduitScript $script, ?string $compte, ?string $pep, ?string $depot): array
    {
        if ($compte === null && $pep === null && $depot === null) {
            return ['par_compte' => [], 'encours_global_due' => null];
        }

        $sql = trim((string) (($script->parametres ?? [])['soldes'] ?? ''));
        if ($sql === '') {
            $path = database_path('seeders/sql/pod_lib_pep_soldes_comptes.sql');
            $sql = trim((string) @file_get_contents($path));
        }
        if ($sql === '') {
            throw new RuntimeException('Requête de soldes Flexcube introuvable.');
        }

        // Les binds absents reçoivent un jeton qui ne matche aucun compte.
        $binds = [
            'COMPTE' => $compte ?? '__AUCUN__',
            'CPT_PEP' => $pep ?? '__AUCUN__',
            'CPT_DEPOT_GARANTIE' => $depot ?? '__AUCUN__',
        ];

        try {
            $lignes = $this->runner->select($sql, $binds, 10);
        } catch (RuntimeException $e) {
            Log::warning('PodRechercheFlexcube: soldes live en échec', ['error' => $e->getMessage()]);
            throw new RuntimeException('Impossible de lire les soldes Flexcube. Réessayez dans quelques instants.');
        }

        $parCompte = [];
        $encours = null;
        foreach ($lignes as $ligne) {
            $no = trim((string) ($ligne['NO_COMPTE'] ?? ''));
            if ($no === '') {
                continue;
            }
            $parCompte[$no] = (float) ($ligne['SOLDE_NET'] ?? 0);
            if ($encours === null && isset($ligne['ENCOURS_GLOBAL_DUE']) && is_numeric($ligne['ENCOURS_GLOBAL_DUE'])) {
                $encours = (float) $ligne['ENCOURS_GLOBAL_DUE'];
            }
        }

        return ['par_compte' => $parCompte, 'encours_global_due' => $encours];
    }

    private function compteRenseigne(?string $compte): ?string
    {
        $compte = trim((string) $compte);
        if ($compte === '' || $compte === '0') {
            return null;
        }

        return $compte;
    }

    /**
     * @param  array<string, mixed>  $saisies
     * @return array<string, mixed>
     */
    private function depuisFlexcube(PodProduit $produit, PodProduitChamp $champ, PodProduitScript $script, array $saisies): array
    {
        $sql = trim((string) (($script->parametres ?? [])['requete'] ?? ''));
        if ($sql === '') {
            throw new RuntimeException("Script de recherche « {$script->code} » sans requête SQL.");
        }

        $binds = [];
        foreach (FlexcubeQueryRunner::bindNames($sql) as $nom) {
            $valeur = $saisies[$nom] ?? null;
            if ($valeur === null || trim((string) $valeur) === '') {
                $libelle = $produit->champs->firstWhere('code', $nom)?->libelle ?? $nom;
                throw new RuntimeException("Renseignez « {$libelle} » avant la recherche.");
            }
            $binds[$nom] = trim((string) $valeur);
        }

        try {
            $lignes = $this->runner->select($sql, $binds, 2);
        } catch (RuntimeException $e) {
            Log::warning('PodRechercheFlexcube: requête en échec', ['script' => $script->code, 'error' => $e->getMessage()]);
            throw new RuntimeException('Flexcube ne répond pas pour le moment. Réessayez dans quelques instants.');
        }

        if ($lignes === []) {
            $valeur = trim((string) ($saisies[$champ->code] ?? ''));
            throw new RuntimeException("Le numéro {$valeur} n’existe pas dans Flexcube. Vérifiez la saisie et relancez la recherche.");
        }

        return $lignes[0];
    }

    private function num(mixed $value): float
    {
        return round((float) ($value ?? 0), 2);
    }
}
