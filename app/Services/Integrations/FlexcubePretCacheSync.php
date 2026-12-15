<?php

namespace App\Services\Integrations;

use App\Jobs\SyncPodCachePretsJob;
use App\Models\AppSetting;
use App\Models\PodCachePret;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Remplit la table locale pod_cache_prets depuis Flexcube (snapshot matin).
 * Remplacement complet à chaque synchro : le contenu est cohérent avec une seule date.
 */
final class FlexcubePretCacheSync
{
    public const SETTING_LAST_AT = 'pod.cache_prets.last_at';

    public const SETTING_LAST_COUNT = 'pod.cache_prets.last_count';

    public const SETTING_LAST_STATUS = 'pod.cache_prets.last_status';

    private const MAX_ROWS = 50000;

    private const TIMEOUT_SECONDS = 600;

    private const CHUNK = 250;

    private const LOCK_KEY = 'pod.cache_prets.sync';

    public function __construct(private readonly FlexcubeQueryRunner $runner) {}

    /**
     * Lance la synchro en file d’attente (worker). La requête HTTP peut se terminer immédiatement.
     *
     * @throws RuntimeException
     */
    public function lancerEnFile(): void
    {
        if (self::etat()['en_cours']) {
            throw new RuntimeException('Une synchronisation du cache prêts est déjà en cours. Réessayez plus tard.');
        }

        AppSetting::set(self::SETTING_LAST_STATUS, 'en_cours');
        SyncPodCachePretsJob::dispatch();
    }

    /**
     * @return array{total_flexcube: int, inseres: int, ignores: int, duree_ms: int}
     *
     * @throws RuntimeException
     */
    public function synchroniser(): array
    {
        $lock = Cache::lock(self::LOCK_KEY, self::TIMEOUT_SECONDS);
        if (! $lock->get()) {
            throw new RuntimeException('Une synchronisation du cache prêts est déjà en cours. Réessayez plus tard.');
        }

        $debut = microtime(true);
        AppSetting::set(self::SETTING_LAST_STATUS, 'en_cours');

        try {
            return $this->executerSync($debut);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array{total_flexcube: int, inseres: int, ignores: int, duree_ms: int}
     */
    private function executerSync(float $debut): array
    {
        try {
            $sql = $this->sql();
            $lignes = $this->runner->select($sql, [], self::MAX_ROWS, self::TIMEOUT_SECONDS);
        } catch (RuntimeException $e) {
            AppSetting::set(self::SETTING_LAST_STATUS, 'echec : '.$e->getMessage());
            throw $e;
        }

        $syncedAt = now();
        $inseres = 0;
        $ignores = 0;
        $buffer = [];
        $dejaVus = [];

        try {
            DB::transaction(function () use ($lignes, $syncedAt, &$inseres, &$ignores, &$buffer, &$dejaVus) {
                PodCachePret::query()->delete();

                foreach ($lignes as $ligne) {
                    $row = $this->mapLigne($ligne, $syncedAt);
                    if ($row === null) {
                        $ignores++;

                        continue;
                    }
                    // Plusieurs lignes Flexcube pour un même prêt (déblocages multiples) : première gagne.
                    $noPret = $row['no_pret'];
                    if (isset($dejaVus[$noPret])) {
                        $ignores++;

                        continue;
                    }
                    $dejaVus[$noPret] = true;
                    $buffer[] = $row;
                    if (count($buffer) >= self::CHUNK) {
                        PodCachePret::query()->insert($buffer);
                        $inseres += count($buffer);
                        $buffer = [];
                    }
                }

                if ($buffer !== []) {
                    PodCachePret::query()->insert($buffer);
                    $inseres += count($buffer);
                }
            });
        } catch (\Throwable $e) {
            AppSetting::set(self::SETTING_LAST_STATUS, 'echec : '.$e->getMessage());
            throw $e instanceof RuntimeException
                ? $e
                : new RuntimeException('Écriture du cache prêts échouée : '.$e->getMessage(), 0, $e);
        }

        $dureeMs = (int) round((microtime(true) - $debut) * 1000);
        AppSetting::set(self::SETTING_LAST_AT, $syncedAt->toIso8601String());
        AppSetting::set(self::SETTING_LAST_COUNT, (string) $inseres);
        AppSetting::set(self::SETTING_LAST_STATUS, 'ok');

        return [
            'total_flexcube' => count($lignes),
            'inseres' => $inseres,
            'ignores' => $ignores,
            'duree_ms' => $dureeMs,
        ];
    }

    /**
     * @return array{last_at: string|null, last_count: int, last_status: string|null, total: int, en_cours: bool}
     */
    public static function etat(): array
    {
        $status = AppSetting::get(self::SETTING_LAST_STATUS);

        return [
            'last_at' => AppSetting::get(self::SETTING_LAST_AT),
            'last_count' => (int) AppSetting::get(self::SETTING_LAST_COUNT, 0),
            'last_status' => $status,
            'total' => Schema::hasTable('pod_cache_prets')
                ? PodCachePret::query()->count()
                : 0,
            'en_cours' => $status === 'en_cours',
        ];
    }

    private function sql(): string
    {
        $path = database_path('seeders/sql/pod_cache_prets_flexcube.sql');
        $sql = @file_get_contents($path);
        if ($sql === false || trim($sql) === '') {
            throw new RuntimeException('Fichier SQL introuvable : '.$path);
        }

        return $sql;
    }

    /**
     * @param  array<string, mixed>  $ligne
     * @return array<string, mixed>|null
     */
    private function mapLigne(array $ligne, Carbon $syncedAt): ?array
    {
        $noPret = trim((string) ($ligne['NO_PRET'] ?? ''));
        if ($noPret === '') {
            return null;
        }

        $now = $syncedAt->toDateTimeString();

        return [
            'no_pret' => mb_substr($noPret, 0, 40),
            'code_agence' => $this->str($ligne['CODE_AGENCE'] ?? null, 10),
            'nom_agence' => $this->str($ligne['NOM_AGENCE'] ?? null, 120),
            'matricule_client' => $this->str($ligne['MATRICULE_CLIENT'] ?? null, 30),
            'nom_client' => $this->str($ligne['NOM_CLIENT'] ?? null, 255),
            'telephone' => $this->str($ligne['TELEPHONE'] ?? null, 40),
            'compte' => $this->str($ligne['COMPTE'] ?? null, 40),
            'type_pret' => $this->str($ligne['TYPE_PRET'] ?? null, 120),
            'date_deblocage' => $this->date($ligne['DATE_DEBLOCAGE'] ?? null),
            'montant_capital_accorde' => $this->num($ligne['MONTANT_CAPITAL_ACCORDE'] ?? null),
            'encours_total' => $this->num($ligne['ENCOURS_TOTAL'] ?? null),
            'encours_sain' => $this->num($ligne['ENCOURS_SAIN'] ?? null),
            'encours_impaye' => $this->num($ligne['ENCOURS_IMPAYE'] ?? null),
            'pourcentage_remboursement' => $this->num($ligne['POURCENTAGE_REMBOURSEMENT'] ?? null),
            'statut_pret' => $this->str($ligne['STATUT_PRET'] ?? null, 40),
            'statut_declassement' => $this->str($ligne['STATUT_DECLASSEMENT'] ?? null, 20),
            'code_gestion_pret' => $this->str($ligne['CODE_GESTION_PRET'] ?? null, 40),
            'charge_affaire' => $this->str($ligne['CHARGE_AFFAIRE'] ?? null, 120),
            'cpt_depot_garantie' => $this->compteOptionnel($ligne['CPT_DEPOT_GARANTIE'] ?? null),
            'cpt_pep' => $this->compteOptionnel($ligne['CPT_PEP'] ?? null),
            'montant_depot_garantie_initial' => $this->num($ligne['MONTANT_DEPOT_GARANTIE_INITIAL'] ?? null),
            'solde_depot_garantie' => $this->num($ligne['SOLDE_DEPOT_GARANTIE'] ?? null),
            'solde_cpte' => $this->num($ligne['SOLDE_CPTE'] ?? null),
            'mt_global_due_a_date' => $this->num($ligne['MT_GLOBAL_DUE_A_DATE'] ?? null),
            'etat_exigible_m_1' => $this->num($ligne['ETAT_EXIGIBLE_M_1'] ?? null),
            'total_charge' => $this->num($ligne['TOTAL_CHARGE'] ?? null),
            'synced_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function str(mixed $value, int $max): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return mb_substr(trim((string) $value), 0, $max);
    }

    /** FIELD_NUMBER Flexcube vaut souvent 0 quand le compte n’est pas renseigné. */
    private function compteOptionnel(mixed $value): ?string
    {
        $compte = $this->str($value, 40);
        if ($compte === null || $compte === '0') {
            return null;
        }

        return $compte;
    }

    /** decimal(18,2) PostgreSQL : |valeur| doit rester sous 10^16. */
    private function num(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_numeric($value)) {
            return null;
        }

        $float = (float) $value;
        if (! is_finite($float) || abs($float) >= 1e16) {
            return null;
        }

        return number_format($float, 2, '.', '');
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        $raw = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $raw)) {
            return substr($raw, 0, 10);
        }
        try {
            return Carbon::parse($raw)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
