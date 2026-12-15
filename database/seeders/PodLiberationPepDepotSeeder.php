<?php

namespace Database\Seeders;

use App\Models\PodOperation;
use App\Models\PodProduit;
use App\Models\PodProduitChamp;
use App\Models\PodProduitEcran;
use App\Models\PodProduitScript;
use App\Models\Role;
use App\Support\ModuleAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Produit « Libération PEP / dépôt de garantie / mainlevée »
 * (docs/cahier des charges fonctionnel lib PEP -DEPOT.docx).
 *
 * Le n° de prêt déclenche la récupération Flexcube du client, du prêt, des comptes PEP / dépôt
 * et le calcul de couverture ; les règles du produit bloquent toute libération non couverte.
 */
class PodLiberationPepDepotSeeder extends Seeder
{
    public const CODE = 'LIB-PEP-DG';

    private const SCRIPT_PRET = 'INFOS_PRET';

    private const SCRIPT_EXECUTION = 'VERIF_EXECUTION';

    private const ROLES = [
        ['slug' => 'pep_agence', 'nom' => 'Agence / CAF', 'description' => 'Crée les demandes de libération PEP / dépôt de garantie'],
        ['slug' => 'credit_risque', 'nom' => 'Crédit / Risque', 'description' => 'Vérifie crédits, impayés et engagements'],
        ['slug' => 'pod_operations', 'nom' => 'Opérations (produits divers)', 'description' => 'Contrôle des soldes et exécution'],
        ['slug' => 'pod_responsable', 'nom' => 'Responsable habilité', 'description' => 'Décision de validation ou de rejet'],
        ['slug' => 'pod_juridique', 'nom' => 'Juridique', 'description' => 'Exécution des mainlevées et contrôle du dossier juridique'],
    ];

    private const OUI_NON = [
        ['code' => 'NON', 'libelle' => 'Non'],
        ['code' => 'OUI', 'libelle' => 'Oui'],
    ];

    private const REGLES = [
        'rafraichir' => true,
        'instantane' => ['MONTANT_A_SOLDER', 'DISPONIBILITES', 'COUVERTURE', 'RELIQUAT', 'DEFICIT', 'MONTANT_LIBERABLE'],
        'blocages' => [
            [
                'champ' => 'COUVERTURE',
                'valeurs' => ['INSUFFISANTE', 'IMPOSSIBLE'],
                'suspendre' => true,
                'message' => 'Couverture insuffisante : il manque {DEFICIT} FCFA pour solder le prêt {NUMERO_PRET} (montant à solder {MONTANT_A_SOLDER}, disponibilités mobilisables {DISPONIBILITES}). Le client doit régulariser avant toute libération.',
            ],
            [
                'champ' => 'OPPOSITION',
                'valeurs' => ['OUI'],
                'message' => 'Opposition ou restriction en cours sur le dossier : suspendez-le ou rejetez-le avec motif.',
            ],
            [
                'champ' => 'CONDITIONS_CONTRACTUELLES',
                'valeurs' => ['NON_CONFORMES'],
                'message' => 'Conditions contractuelles de déblocage non remplies : suspendez ou rejetez le dossier.',
            ],
            [
                'champ' => 'AVIS_RISQUE',
                'valeurs' => ['DEFAVORABLE'],
                'message' => 'Avis Crédit / Risque défavorable : le dossier doit être rejeté avec motif.',
            ],
            [
                'champ' => 'CONTROLE_SOLDES',
                'valeurs' => ['NON_CONFORME'],
                'message' => 'Contrôle des soldes non conforme : suspendez le dossier pour régularisation.',
            ],
            [
                'champ' => 'ECRITURE_AUTORISEE',
                'valeurs' => ['NON'],
                'message' => 'L’écriture {REF_FLEXCUBE} n’est pas encore autorisée dans Flexcube : l’exécution n’est pas confirmée.',
            ],
            [
                'champ' => 'DOSSIER_JURIDIQUE',
                'valeurs' => ['INCOMPLET'],
                'si' => ['TYPE_DEMANDE' => ['MAINLEVEE']],
                'message' => 'Mainlevée impossible : le dossier juridique est incomplet.',
            ],
        ],
        'plafonds' => [
            [
                'champ' => 'MONTANT_SOLLICITE',
                'max' => 'MONTANT_LIBERABLE',
                'message' => 'Le montant demandé ({MONTANT_SOLLICITE} FCFA) dépasse le montant libérable ({MONTANT_LIBERABLE} FCFA).',
            ],
        ],
        'uniques' => [
            [
                'champ' => 'NUMERO_PRET',
                'statuts' => [PodOperation::STATUT_EN_COURS, PodOperation::STATUT_SUSPENDUE],
                'message' => 'Une demande est déjà en cours pour le prêt {NUMERO_PRET}.',
            ],
            [
                'champ' => 'REF_FLEXCUBE',
                'statuts' => [PodOperation::STATUT_EN_COURS, PodOperation::STATUT_SUSPENDUE, PodOperation::STATUT_VALIDE],
                'message' => 'La référence Flexcube {REF_FLEXCUBE} est déjà rattachée à un autre dossier (double exécution).',
            ],
        ],
    ];

    public function run(): void
    {
        DB::transaction(function () {
            foreach (self::ROLES as $data) {
                $role = Role::updateOrCreate(
                    ['slug' => $data['slug']],
                    [
                        'nom' => $data['nom'],
                        'module' => 'pod',
                        'access_profile' => 'other',
                        'description' => $data['description'],
                        'actif' => true,
                    ],
                );
                $role->syncModuleKeys(['pod']);
            }

            $produit = PodProduit::query()->firstOrNew(['code' => self::CODE]);
            $produit->fill([
                'libelle' => 'LIBÉRATION PEP / DÉPÔT DE GARANTIE / MAINLEVÉE',
                'type_operation' => 'Libération de garantie',
                'devise' => 'XOF',
                'mode_frais' => PodProduit::MODE_GRATUIT,
                'initiateur' => 'pep_agence',
                'validateur' => 'pod_responsable',
                'compte_client_mask' => '251XXXXXX',
                'base_calcul' => null,
                'regles' => self::REGLES,
                'statut' => PodProduit::STATUT_VALIDE,
                'actif' => true,
            ]);
            $produit->save();

            $produit->scripts()->delete();
            PodProduitScript::create([
                'pod_produit_id' => $produit->id,
                'code' => self::SCRIPT_PRET,
                'libelle' => 'Prêt / client (cache) + soldes temps réel (Flexcube)',
                'moteur' => 'cache_prets',
                'parametres' => [
                    'cle' => 'NUMERO_PRET',
                    'soldes' => file_get_contents(database_path('seeders/sql/pod_lib_pep_soldes_comptes.sql')),
                ],
                'actif' => true,
                'sort_order' => 0,
            ]);
            PodProduitScript::create([
                'pod_produit_id' => $produit->id,
                'code' => self::SCRIPT_EXECUTION,
                'libelle' => 'Confirmation de l’écriture d’exécution (Flexcube)',
                'moteur' => 'requete',
                'parametres' => ['requete' => file_get_contents(database_path('seeders/sql/pod_lib_pep_verif_execution.sql'))],
                'actif' => true,
                'sort_order' => 1,
            ]);

            $produit->champs()->delete();
            $produit->ecrans()->delete();

            foreach ($this->ecrans() as $order => $def) {
                $ecran = PodProduitEcran::create([
                    'pod_produit_id' => $produit->id,
                    'code' => $def['code'],
                    'libelle' => $def['libelle'],
                    'description' => $def['description'],
                    'profils' => $def['roles'],
                    'actif' => true,
                    'sort_order' => $order,
                ]);

                foreach ($def['champs'] as $i => $champ) {
                    PodProduitChamp::create([
                        'pod_produit_id' => $produit->id,
                        'pod_produit_ecran_id' => $ecran->id,
                        'code' => $champ['code'],
                        'libelle' => $champ['libelle'],
                        'type' => $champ['type'],
                        'obligatoire' => $champ['obligatoire'] ?? false,
                        'visible' => true,
                        'gris' => $champ['gris'] ?? false,
                        'valeur_defaut' => null,
                        'options' => $champ['options'] ?? [],
                        'sort_order' => $order * 100 + $i,
                    ]);
                }
            }
        });

        ModuleAccess::clearModuleRolesCache();
    }

    /**
     * @return list<array{code: string, libelle: string, description: string, roles: list<string>, champs: list<array<string, mixed>>}>
     */
    private function ecrans(): array
    {
        return [
            [
                'code' => 'ECR01',
                'libelle' => 'Demande agence',
                'description' => 'Saisie de la demande, lecture du cache local (KYC, prêt, comptes) et contrôle de couverture',
                'roles' => ['pep_agence'],
                'champs' => [
                    ['code' => 'NUMERO_PRET', 'libelle' => 'Numéro de prêt', 'type' => 'texte', 'obligatoire' => true, 'options' => ['max_length' => 30, 'recherche' => self::SCRIPT_PRET]],

                    ...$this->lecture('Client', [
                        ['CODE_AGENCE', 'Code agence', 'texte'],
                        ['NOM_AGENCE', 'Agence', 'texte'],
                        ['MATRICULE_CLIENT', 'Matricule client', 'texte'],
                        ['NOM_CLIENT', 'Client', 'texte'],
                        ['TELEPHONE', 'Téléphone', 'texte'],
                    ]),

                    ...$this->lecture('Prêt', [
                        ['CODE_GESTION_PRET', 'Code gestion prêt', 'texte'],
                        ['CHARGE_AFFAIRE', 'Chargé d’affaires', 'texte'],
                        ['TYPE_PRET', 'Type de prêt', 'texte'],
                        ['COMPTE', 'Compte de remboursement', 'texte'],
                        ['MONTANT_CAPITAL_ACCORDE', 'Montant capital accordé', 'numerique'],
                        ['ENCOURS_TOTAL', 'Encours total', 'numerique'],
                        ['ENCOURS_SAIN', 'Encours sain', 'numerique'],
                        ['ENCOURS_IMPAYE', 'Encours impayé', 'numerique', ['alerte_si' => '>0']],
                        ['POURCENTAGE_REMBOURSEMENT', '% remboursement', 'numerique'],
                        ['MT_GLOBAL_DUE_A_DATE', 'Montant global dû à date', 'numerique', ['mise_en_avant' => true]],
                        ['ETAT_EXIGIBLE_M_1', 'Exigible M-1', 'numerique'],
                        ['TOTAL_CHARGE', 'Total charges', 'numerique'],
                        ['STATUT_PRET', 'Statut du prêt', 'texte'],
                        ['STATUT_DECLASSEMENT', 'Statut déclassement', 'texte', ['alerte_si' => ['IMPA', 'DCL1', 'DCL2', 'DCL3', 'DCL4', 'IMMO']]],
                    ]),

                    ...$this->lecture('Comptes et soldes', [
                        ['CPT_PEP', 'Compte PEP', 'texte'],
                        ['CPT_DEPOT_GARANTIE', 'Compte dépôt de garantie', 'texte'],
                        ['MONTANT_DEPOT_GARANTIE_INITIAL', 'Dépôt de garantie initial', 'numerique'],
                        ['SOLDE_CPTE', 'Solde compte (Flexcube)', 'numerique', ['mise_en_avant' => true]],
                        ['SOLDE_PEP', 'Solde PEP (Flexcube)', 'numerique', ['mise_en_avant' => true]],
                        ['SOLDE_DEPOT_GARANTIE', 'Solde dépôt de garantie (Flexcube)', 'numerique', ['mise_en_avant' => true]],
                        ['ENCOURS_GLOBAL_DUE', 'Encours global dû (Flexcube)', 'numerique', ['mise_en_avant' => true]],
                    ]),

                    ...$this->lecture('Couverture', [
                        ['DISPONIBILITES', 'Disponibilités (compte + PEP + dépôt)', 'numerique', ['mise_en_avant' => true]],
                        ['MONTANT_A_SOLDER', 'Montant à solder', 'numerique', ['mise_en_avant' => true]],
                        ['COUVERTURE', 'Couverture', 'texte', ['mise_en_avant' => true, 'alerte_si' => ['INSUFFISANTE', 'IMPOSSIBLE']]],
                        ['DEFICIT', 'Déficit à régulariser', 'numerique', ['alerte_si' => '>0']],
                        ['RELIQUAT', 'Reliquat après remboursement', 'numerique'],
                        ['MONTANT_LIBERABLE', 'Montant libérable', 'numerique', ['mise_en_avant' => true]],
                    ]),

                    ['code' => 'TYPE_DEMANDE', 'libelle' => 'Type de demande', 'type' => 'liste', 'obligatoire' => true, 'options' => ['section' => 'Demande', 'valeurs' => $this->valeurs([
                        ['code' => 'LIB_PEP', 'libelle' => 'Libération PEP'],
                        ['code' => 'LIB_DEPOT', 'libelle' => 'Libération dépôt de garantie'],
                        ['code' => 'MAINLEVEE', 'libelle' => 'Mainlevée de garantie'],
                    ])]],
                    ['code' => 'MOTIF_DEMANDE', 'libelle' => 'Motif de la demande', 'type' => 'liste', 'obligatoire' => true, 'options' => ['section' => 'Demande', 'valeurs' => $this->valeurs([
                        ['code' => 'ECHEANCE_FINALE', 'libelle' => 'Échéance finale'],
                        ['code' => 'REMB_ANTICIPE', 'libelle' => 'Remboursement anticipé'],
                        ['code' => 'CLOTURE', 'libelle' => 'Clôture du crédit'],
                        ['code' => 'AUTRE', 'libelle' => 'Autre'],
                    ])]],
                    ['code' => 'MONTANT_SOLLICITE', 'libelle' => 'Montant demandé', 'type' => 'numerique', 'options' => ['section' => 'Demande', 'min' => 0, 'decimales' => 0]],
                    ['code' => 'COMPTE_BENEFICIAIRE', 'libelle' => 'Compte bénéficiaire du reliquat', 'type' => 'texte', 'options' => ['section' => 'Demande', 'max_length' => 30]],
                    ['code' => 'COMMENTAIRE_CAF', 'libelle' => 'Commentaire du CAF', 'type' => 'texte', 'options' => ['section' => 'Demande', 'max_length' => 1000]],
                    ['code' => 'PIECES_DEMANDE', 'libelle' => 'Demande du client et justificatifs', 'type' => 'fichier', 'obligatoire' => true, 'options' => ['section' => 'Demande']],
                ],
            ],
            [
                'code' => 'ECR02',
                'libelle' => 'Contrôle Crédit / Risque',
                'description' => 'Autres crédits, impayés, engagements croisés et conditions contractuelles',
                'roles' => ['credit_risque'],
                'champs' => [
                    ['code' => 'AUTRES_ENGAGEMENTS_COUVERTS', 'libelle' => 'Autres engagements couverts par la même garantie', 'type' => 'liste', 'obligatoire' => true, 'options' => ['valeurs' => $this->valeurs(self::OUI_NON)]],
                    ['code' => 'OPPOSITION', 'libelle' => 'Opposition, restriction ou mesure conservatoire', 'type' => 'liste', 'obligatoire' => true, 'options' => ['valeurs' => $this->valeurs(self::OUI_NON)]],
                    ['code' => 'CONDITIONS_CONTRACTUELLES', 'libelle' => 'Conditions contractuelles de déblocage', 'type' => 'liste', 'obligatoire' => true, 'options' => ['valeurs' => $this->valeurs([
                        ['code' => 'CONFORMES', 'libelle' => 'Remplies'],
                        ['code' => 'NON_CONFORMES', 'libelle' => 'Non remplies'],
                    ])]],
                    ['code' => 'AVIS_RISQUE', 'libelle' => 'Avis Crédit / Risque', 'type' => 'liste', 'obligatoire' => true, 'options' => ['valeurs' => $this->valeurs([
                        ['code' => 'FAVORABLE', 'libelle' => 'Favorable'],
                        ['code' => 'DEFAVORABLE', 'libelle' => 'Défavorable'],
                    ])]],
                    ['code' => 'OBS_RISQUE', 'libelle' => 'Observations Crédit / Risque', 'type' => 'texte', 'options' => ['max_length' => 1000]],
                ],
            ],
            [
                'code' => 'ECR03',
                'libelle' => 'Contrôle Opérations',
                'description' => 'Soldes, affectation des fonds et conformité opérationnelle (soldes relus dans Flexcube)',
                'roles' => ['pod_operations'],
                'champs' => [
                    ['code' => 'CONTROLE_SOLDES', 'libelle' => 'Contrôle des soldes et de l’affectation', 'type' => 'liste', 'obligatoire' => true, 'options' => ['valeurs' => $this->valeurs([
                        ['code' => 'CONFORME', 'libelle' => 'Conforme'],
                        ['code' => 'NON_CONFORME', 'libelle' => 'Non conforme'],
                    ])]],
                    ['code' => 'MONTANT_AFFECTE_REMB', 'libelle' => 'Montant affecté au remboursement', 'type' => 'numerique', 'options' => ['min' => 0, 'decimales' => 0]],
                    ['code' => 'OBS_OPERATIONS', 'libelle' => 'Observations Opérations', 'type' => 'texte', 'options' => ['max_length' => 1000]],
                ],
            ],
            [
                'code' => 'ECR04',
                'libelle' => 'Décision du responsable',
                'description' => 'Validation ou rejet motivé',
                'roles' => ['pod_responsable'],
                'champs' => [
                    ['code' => 'OBS_DECISION', 'libelle' => 'Observation de décision', 'type' => 'texte', 'options' => ['max_length' => 1000]],
                ],
            ],
            [
                'code' => 'ECR05',
                'libelle' => 'Exécution et attestation',
                'description' => 'Exécution confirmée par Flexcube, dossier juridique et attestation',
                'roles' => ['pod_operations', 'pod_juridique'],
                'champs' => [
                    ['code' => 'REF_FLEXCUBE', 'libelle' => 'Référence de l’écriture Flexcube', 'type' => 'texte', 'obligatoire' => true, 'options' => ['max_length' => 50, 'recherche' => self::SCRIPT_EXECUTION]],
                    ...$this->lecture('Exécution', [
                        ['DATE_ECRITURE', 'Date de l’écriture', 'texte'],
                        ['MONTANT_DEBITE_GARANTIE', 'Montant débité PEP / dépôt', 'numerique'],
                        ['ECRITURE_AUTORISEE', 'Écriture autorisée', 'texte'],
                    ]),
                    ['code' => 'DOSSIER_JURIDIQUE', 'libelle' => 'Dossier juridique (mainlevée)', 'type' => 'liste', 'obligatoire' => true, 'options' => ['valeurs' => $this->valeurs([
                        ['code' => 'SANS_OBJET', 'libelle' => 'Sans objet'],
                        ['code' => 'COMPLET', 'libelle' => 'Complet'],
                        ['code' => 'INCOMPLET', 'libelle' => 'Incomplet'],
                    ])]],
                    ['code' => 'ATTESTATION', 'libelle' => 'Attestation signée', 'type' => 'fichier', 'obligatoire' => true],
                ],
            ],
        ];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: array<string, mixed>}>  $champs
     * @return list<array<string, mixed>>
     */
    private function lecture(string $section, array $champs): array
    {
        return array_map(fn (array $c) => [
            'code' => $c[0],
            'libelle' => $c[1],
            'type' => $c[2],
            'gris' => true,
            'options' => [
                'section' => $section,
                ...($c[2] === 'numerique' ? ['decimales' => 0] : ['max_length' => 255]),
                ...($c[3] ?? []),
            ],
        ], $champs);
    }

    /**
     * @param  list<array{code: string, libelle: string}>  $valeurs
     * @return list<array{code: string, libelle: string, actif: bool, ordre: int}>
     */
    private function valeurs(array $valeurs): array
    {
        return array_map(
            fn (array $v, int $i) => [...$v, 'actif' => true, 'ordre' => $i],
            $valeurs,
            array_keys($valeurs),
        );
    }
}
