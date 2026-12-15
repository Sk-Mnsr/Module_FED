<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import OdConfirmDialog from '@/components/OdConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { RefreshCw, Search } from 'lucide-vue-next';

type PretRow = {
    no_pret: string;
    code_agence: string | null;
    nom_agence: string | null;
    matricule_client: string | null;
    nom_client: string | null;
    telephone: string | null;
    compte: string | null;
    type_pret: string | null;
    statut_pret: string | null;
    statut_declassement: string | null;
    charge_affaire: string | null;
    cpt_pep: string | null;
    cpt_depot_garantie: string | null;
    montant_capital_accorde: string | null;
    encours_total: string | null;
    synced_at: string | null;
};

type Etat = {
    last_at: string | null;
    last_count: number;
    last_status: string | null;
    total: number;
    en_cours?: boolean;
};

const props = defineProps<{
    etat: Etat;
    prets: {
        data: PretRow[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
        total: number;
    };
    filters: { q?: string };
}>();

const breadcrumbs = [
    { title: 'Produits divers', href: '/pod/produits' },
    { title: 'Tables sources', href: '/pod/tables' },
    { title: 'TABLE PRETS', href: '/pod/tables/cache-prets' },
];

const q = ref(props.filters.q ?? '');
const syncProcessing = ref(false);
const syncConfirmOpen = ref(false);
let pollTimer: ReturnType<typeof setInterval> | null = null;

const bloque = computed(() => syncProcessing.value || props.etat.en_cours === true);

const applyFilters = () => {
    if (bloque.value) return;
    router.get('/pod/tables/cache-prets', { q: q.value || undefined }, { preserveState: true, replace: true });
};

const demanderSync = () => {
    if (bloque.value) return;
    syncConfirmOpen.value = true;
};

const confirmerSync = () => {
    if (bloque.value) return;
    syncProcessing.value = true;
    router.post(
        '/pod/parametres/sync-cache-prets',
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                syncConfirmOpen.value = false;
            },
            onFinish: () => {
                // La requête HTTP est terminée ; le verrouillage continue via etat.en_cours (job).
                syncProcessing.value = false;
            },
            onError: () => {
                syncProcessing.value = false;
                syncConfirmOpen.value = false;
            },
        },
    );
};

const fmtDate = (v: string | null) => (v ? new Date(v).toLocaleString('fr-FR') : '—');
const fmtMontant = (v: string | null) =>
    v === null || v === '' ? '—' : Number(v).toLocaleString('fr-FR', { minimumFractionDigits: 0, maximumFractionDigits: 0 });

const statutLabel = computed(() => {
    if (props.etat.en_cours || syncProcessing.value) return 'Synchronisation en cours…';
    if (props.etat.last_status === 'ok') return 'Synchro OK';
    if (props.etat.last_status) return props.etat.last_status;
    return 'Non synchronisé';
});

const avertirQuitter = (e: BeforeUnloadEvent) => {
    if (!syncProcessing.value) return;
    e.preventDefault();
    e.returnValue = '';
};

const demarrerPoll = () => {
    if (pollTimer) return;
    pollTimer = setInterval(() => {
        if (!props.etat.en_cours || syncProcessing.value) return;
        router.reload({ only: ['etat', 'prets'], preserveScroll: true, preserveState: true });
    }, 4000);
};

const arreterPoll = () => {
    if (!pollTimer) return;
    clearInterval(pollTimer);
    pollTimer = null;
};

watch(
    () => props.etat.en_cours,
    (enCours) => {
        if (enCours && !syncProcessing.value) demarrerPoll();
        else arreterPoll();
    },
    { immediate: true },
);

onMounted(() => {
    window.addEventListener('beforeunload', avertirQuitter);
});

onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', avertirQuitter);
    arreterPoll();
});
</script>

<template>
    <Head title="TABLE PRETS — Tables sources" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="relative flex min-h-full flex-1 flex-col bg-gradient-to-b from-slate-50 via-white to-white">
            <div
                v-if="bloque"
                class="absolute inset-0 z-40 flex items-center justify-center bg-white/70 backdrop-blur-[2px]"
                aria-live="polite"
            >
                <div
                    class="mx-4 max-w-md rounded-2xl border border-slate-200 bg-white px-6 py-5 text-center shadow-lg ring-1 ring-slate-900/5"
                >
                    <RefreshCw class="mx-auto h-8 w-8 animate-spin text-primary" />
                    <p class="mt-3 text-base font-semibold text-slate-900">Remplacement de TABLE PRETS en cours</p>
                    <p class="mt-1 text-sm text-slate-500">
                        Traitement backend en cours. La page se déverrouillera automatiquement à la fin.
                    </p>
                </div>
            </div>

            <div
                class="flex w-full flex-1 flex-col gap-6 p-4 sm:p-6"
                :class="bloque ? 'pointer-events-none select-none' : ''"
                :aria-busy="bloque"
            >
                <div
                    class="flex flex-col gap-4 rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-sm ring-1 ring-slate-900/5 sm:flex-row sm:items-start sm:justify-between"
                >
                    <div>
                        <p class="text-[11px] font-semibold tracking-[0.18em] text-primary uppercase">Tables sources</p>
                        <div class="mt-1 flex flex-wrap items-center gap-2">
                            <h1 class="text-2xl font-bold tracking-tight text-slate-900">TABLE PRETS</h1>
                            <span
                                class="rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-semibold tracking-wide text-amber-900 uppercase ring-1 ring-amber-200"
                            >
                                Lecture seule
                            </span>
                        </div>
                        <p class="mt-2 text-sm text-slate-600">
                            {{ etat.total.toLocaleString('fr-FR') }} prêt(s) · dernière synchro {{ fmtDate(etat.last_at) }} ·
                            {{ statutLabel }}
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button as-child variant="outline" class="h-11 bg-white" :disabled="bloque">
                            <Link href="/pod/tables" :tabindex="bloque ? -1 : undefined">Retour</Link>
                        </Button>
                        <Button type="button" class="h-11" :disabled="bloque" @click="demanderSync">
                            <RefreshCw class="mr-2 h-4 w-4" :class="bloque ? 'animate-spin' : ''" />
                            {{ bloque ? 'Synchronisation…' : 'Lancer le remplacement (backend)' }}
                        </Button>
                    </div>
                </div>

                <OdConfirmDialog
                    v-model:open="syncConfirmOpen"
                    title="Remplacer TABLE PRETS ?"
                    description="Le remplacement sera lancé en arrière-plan (worker). La page restera verrouillée jusqu’à la fin."
                    confirm-label="Lancer"
                    cancel-label="Annuler"
                    variant="warning"
                    :loading="syncProcessing"
                    :disabled="bloque"
                    @confirm="confirmerSync"
                />

                <form
                    class="flex flex-col gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm ring-1 ring-slate-900/5 sm:flex-row sm:items-end"
                    @submit.prevent="applyFilters"
                >
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <label class="text-sm font-medium text-slate-700">Recherche</label>
                        <div class="relative">
                            <Search class="absolute top-3.5 left-3 h-4 w-4 text-slate-400" />
                            <Input
                                v-model="q"
                                class="h-11 pl-9"
                                placeholder="N° prêt, matricule, client, compte, agence…"
                                :disabled="bloque"
                            />
                        </div>
                    </div>
                    <Button type="submit" class="h-11" :disabled="bloque">Filtrer</Button>
                </form>

                <div class="overflow-x-auto rounded-2xl border border-slate-200/80 bg-white shadow-sm ring-1 ring-slate-900/5">
                    <table class="min-w-full text-sm">
                        <thead class="bg-slate-50 text-left text-[11px] font-semibold tracking-wide text-slate-500 uppercase">
                            <tr>
                                <th class="px-4 py-3">N° prêt</th>
                                <th class="px-4 py-3">Agence</th>
                                <th class="px-4 py-3">Client</th>
                                <th class="px-4 py-3">Compte</th>
                                <th class="px-4 py-3">Statut</th>
                                <th class="px-4 py-3 text-right">Capital</th>
                                <th class="px-4 py-3 text-right">Encours</th>
                                <th class="px-4 py-3">PEP / DG</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="p in prets.data"
                                :key="p.no_pret"
                                class="border-t border-slate-100 align-top transition hover:bg-slate-50/80"
                            >
                                <td class="px-4 py-3">
                                    <span class="font-mono text-xs font-semibold text-slate-900">{{ p.no_pret }}</span>
                                    <p v-if="p.type_pret" class="mt-1 max-w-[14rem] truncate text-xs text-slate-500">
                                        {{ p.type_pret }}
                                    </p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900">{{ p.code_agence || '—' }}</p>
                                    <p class="text-xs text-slate-500">{{ p.nom_agence || '' }}</p>
                                </td>
                                <td class="px-4 py-3">
                                    <p class="font-medium text-slate-900">{{ p.nom_client || '—' }}</p>
                                    <p class="font-mono text-xs text-slate-500">{{ p.matricule_client || '—' }}</p>
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-800">{{ p.compte || '—' }}</td>
                                <td class="px-4 py-3">
                                    <p class="text-slate-800">{{ p.statut_pret || '—' }}</p>
                                    <p class="text-xs text-slate-500">{{ p.statut_declassement || '' }}</p>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-slate-800">
                                    {{ fmtMontant(p.montant_capital_accorde) }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-slate-800">
                                    {{ fmtMontant(p.encours_total) }}
                                </td>
                                <td class="px-4 py-3 font-mono text-xs text-slate-600">
                                    <p>{{ p.cpt_pep || '—' }}</p>
                                    <p class="mt-0.5">{{ p.cpt_depot_garantie || '—' }}</p>
                                </td>
                            </tr>
                            <tr v-if="prets.data.length === 0">
                                <td colspan="8" class="px-4 py-16 text-center text-slate-500">
                                    Aucun prêt pour cette recherche.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="prets.links.length > 3" class="flex flex-wrap gap-2">
                    <template v-for="(link, i) in prets.links" :key="i">
                        <Button
                            v-if="link.url && !bloque"
                            as-child
                            size="sm"
                            :variant="link.active ? 'default' : 'outline'"
                        >
                            <Link :href="link.url" v-html="link.label" />
                        </Button>
                        <Button
                            v-else-if="link.url"
                            size="sm"
                            :variant="link.active ? 'default' : 'outline'"
                            disabled
                            v-html="link.label"
                        />
                        <span
                            v-else
                            class="inline-flex h-8 items-center px-2 text-sm text-slate-400"
                            v-html="link.label"
                        />
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
