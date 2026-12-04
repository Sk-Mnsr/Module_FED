<script setup lang="ts">
import AppLayout from '@/layouts/AppLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Building2,
    CalendarRange,
    CreditCard,
    Download,
    Gauge,
    Inbox,
    Megaphone,
    Percent,
    RefreshCw,
    ShoppingBag,
    ShoppingCart,
    Sparkles,
    Target,
    TrendingUp,
    UserCircle,
    Users,
    Wallet,
} from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Monétique', href: '/monetique/coficarte' },
    { title: 'Pilotage', href: '/monetique/pilotage' },
];

type AgenceRow = {
    agence_id: number | null;
    agence: string;
    nb_ventes: number;
    volume_ventes: number;
    montant_recharges: number;
    objectif_nb_ventes: number;
    objectif_montant_recharges: number;
    pct_ventes: number | null;
    pct_recharges: number | null;
    ecart_ventes: number;
};

const props = withDefaults(
    defineProps<{
        periode: {
            debut: string;
            fin: string;
            preset: string;
            debut_iso: string;
            fin_iso: string;
        };
        totaux: {
            nb_ventes: number;
            volume_ventes: number;
            volume_achat: number;
            nb_recharges: number;
            montant_recharges: number;
            ticket_moyen: number;
            ratio_recharges_ventes: number | null;
        };
        objectifs_reseau: { nb_ventes: number; montant_recharges: number };
        ventes_par_agence: AgenceRow[];
        ventes_par_cc: { nom: string; nb_ventes: number }[];
        ventes_par_apporteur: { apporteur: string; nb_ventes: number }[];
        campagnes: {
            id: number;
            nom: string;
            objectif_ventes: number;
            ventes_realisees: number;
            objectif_montant_recharges: number;
            montant_recharges: number;
        }[];
        serie_journaliere: {
            date: string;
            label: string;
            nb_ventes: number;
            montant_recharges: number;
        }[];
        alertes: {
            agence: string;
            pct_ventes: number | null;
            nb_ventes: number;
            objectif_nb_ventes: number;
        }[];
        perimetre: 'reseau' | 'agence';
        filtre_agence: { valeur: string; peut_filtrer: boolean; libelle: string };
        agences: { id: number; nom: string; code: string | null }[];
        inclure_siege: boolean;
    }>(),
    {
        objectifs_reseau: () => ({ nb_ventes: 0, montant_recharges: 0 }),
        ventes_par_agence: () => [],
        ventes_par_cc: () => [],
        ventes_par_apporteur: () => [],
        campagnes: () => [],
        serie_journaliere: () => [],
        alertes: () => [],
        perimetre: 'reseau',
        filtre_agence: () => ({ valeur: 'all', peut_filtrer: false, libelle: 'Réseau' }),
        agences: () => [],
        inclure_siege: false,
    },
);

type Onglet360 = 'vue' | 'reseau' | 'acteurs' | 'campagnes';

const onglet = ref<Onglet360>('vue');
const preset = ref(props.periode.preset || 'all');
const fromIso = ref(props.periode.debut_iso);
const toIso = ref(props.periode.fin_iso);
const agence = ref(props.filtre_agence.valeur || 'all');

watch(
    () => props.periode,
    (p) => {
        preset.value = p.preset;
        fromIso.value = p.debut_iso;
        toIso.value = p.fin_iso;
    },
);

watch(
    () => props.filtre_agence.valeur,
    (valeur) => {
        agence.value = valeur || 'all';
    },
);

const fieldClass =
    'h-10 border-slate-300 bg-white text-slate-900 shadow-sm focus-visible:border-primary focus-visible:ring-primary/30 dark:border-slate-600 dark:bg-card dark:text-foreground';

const queryParams = () => ({
    preset: preset.value,
    from: preset.value === 'custom' ? fromIso.value : undefined,
    to: preset.value === 'custom' ? toIso.value : undefined,
    agence: props.filtre_agence.peut_filtrer && agence.value !== 'all' ? agence.value : undefined,
});

const applyPeriode = () => {
    router.get('/monetique/pilotage', queryParams(), { preserveState: true, preserveScroll: true });
};

const exportUrl = computed(() => {
    const params = new URLSearchParams();
    const query = queryParams();
    params.set('preset', query.preset);
    if (query.from) params.set('from', query.from);
    if (query.to) params.set('to', query.to);
    if (query.agence) params.set('agence', query.agence);
    return `/monetique/pilotage/export?${params.toString()}`;
});

const formatCfa = (n: number) => `${n.toLocaleString('fr-FR')} F CFA`;
const formatCompact = (n: number) => n.toLocaleString('fr-FR');

const marge = computed(() => props.totaux.volume_ventes - props.totaux.volume_achat);

const periodeLabel = computed(() =>
    props.periode.preset === 'all'
        ? 'Toutes les périodes'
        : `${props.periode.debut} — ${props.periode.fin}`,
);

const maxCc = computed(() => Math.max(1, ...props.ventes_par_cc.map((r) => r.nb_ventes), 0));
const maxApporteur = computed(() =>
    Math.max(1, ...props.ventes_par_apporteur.map((r) => r.nb_ventes), 0),
);
const maxSerieVentes = computed(() =>
    Math.max(1, ...props.serie_journaliere.map((d) => d.nb_ventes), 0),
);
const maxSerieRecharges = computed(() =>
    Math.max(1, ...props.serie_journaliere.map((d) => d.montant_recharges), 0),
);

const hasSerieData = computed(() =>
    props.serie_journaliere.some((d) => d.nb_ventes > 0 || d.montant_recharges > 0),
);

const serieActive = computed(() =>
    props.serie_journaliere.filter((d) => d.nb_ventes > 0 || d.montant_recharges > 0),
);

const hasRechargesSerie = computed(() =>
    props.serie_journaliere.some((d) => d.montant_recharges > 0),
);

const hasObjectifsAgence = computed(() =>
    props.ventes_par_agence.some(
        (r) => r.objectif_nb_ventes > 0 || r.objectif_montant_recharges > 0,
    ),
);

const joursActifs = computed(() => serieActive.value.length);

const partVentes = (nb: number) => {
    if (props.totaux.nb_ventes <= 0) return null;
    return Math.round((nb / props.totaux.nb_ventes) * 100);
};

const barPct = (value: number, max: number) =>
    `${Math.min(100, max <= 0 ? 0 : (value / max) * 100)}%`;

const pctObjectif = (realise: number, objectif: number) => {
    if (!objectif || objectif <= 0) return null;
    return Math.min(100, Math.round((realise / objectif) * 100));
};

const pctLabel = (realise: number, objectif: number) => {
    const p = pctObjectif(realise, objectif);
    return p === null ? '—' : `${p} %`;
};

const ecartClass = (ecart: number, hasObj: boolean) => {
    if (!hasObj) return 'text-muted-foreground';
    if (ecart >= 0) return 'text-emerald-700';
    return 'text-red-600';
};

const pctBadgeClass = (pct: number | null) => {
    if (pct === null) return 'bg-slate-100 text-slate-600 ring-slate-200/80';
    if (pct >= 100) return 'bg-emerald-100 text-emerald-800 ring-emerald-200/80';
    if (pct >= 70) return 'bg-amber-100 text-amber-800 ring-amber-200/80';
    return 'bg-red-100 text-red-800 ring-red-200/80';
};

const kpis = computed(() => [
    {
        key: 'ventes',
        label: 'Ventes',
        value: formatCompact(props.totaux.nb_ventes),
        hint: 'Cartes vendues',
        icon: ShoppingCart,
        tone: 'primary' as const,
        objectif: props.objectifs_reseau.nb_ventes,
        realise: props.totaux.nb_ventes,
    },
    {
        key: 'volume',
        label: 'Volume ventes',
        value: formatCompact(props.totaux.volume_ventes),
        hint: 'F CFA encaissés',
        icon: TrendingUp,
        tone: 'emerald' as const,
    },
    {
        key: 'achat',
        label: 'Volume achat',
        value: formatCompact(props.totaux.volume_achat),
        hint: 'F CFA coût cartes',
        icon: ShoppingBag,
        tone: 'slate' as const,
    },
    {
        key: 'marge',
        label: 'Marge',
        value: formatCompact(marge.value),
        hint: 'Ventes − achat',
        icon: Sparkles,
        tone: 'amber' as const,
    },
    {
        key: 'recharges',
        label: 'Recharges',
        value: formatCompact(props.totaux.nb_recharges),
        hint: formatCfa(props.totaux.montant_recharges),
        icon: RefreshCw,
        tone: 'sky' as const,
        objectif: props.objectifs_reseau.montant_recharges,
        realise: props.totaux.montant_recharges,
        objectifIsMontant: true,
    },
    {
        key: 'ticket',
        label: 'Ticket moyen',
        value: formatCompact(props.totaux.ticket_moyen),
        hint: 'F CFA / vente',
        icon: Wallet,
        tone: 'primary' as const,
    },
    {
        key: 'ratio',
        label: 'Ratio rech./ventes',
        value:
            props.totaux.ratio_recharges_ventes === null
                ? '—'
                : String(props.totaux.ratio_recharges_ventes),
        hint: 'Recharges par vente',
        icon: Percent,
        tone: 'slate' as const,
    },
]);

const toneIcon = (tone: string) => {
    switch (tone) {
        case 'emerald':
            return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300';
        case 'sky':
            return 'bg-sky-50 text-sky-700 dark:bg-sky-950/50 dark:text-sky-300';
        case 'amber':
            return 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-200';
        case 'slate':
            return 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300';
        default:
            return 'bg-primary/10 text-primary';
    }
};

const onglets = computed(() => [
    { id: 'vue' as const, label: 'Vue d’ensemble', count: null },
    {
        id: 'reseau' as const,
        label: 'Réseau',
        count: props.ventes_par_agence.length,
    },
    {
        id: 'acteurs' as const,
        label: 'Acteurs',
        count: props.ventes_par_cc.length + props.ventes_par_apporteur.length,
    },
    {
        id: 'campagnes' as const,
        label: 'Campagnes',
        count: props.campagnes.length,
    },
]);
</script>

<template>
    <Head title="Vue 360 — Pilotage Monétique" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex min-h-0 flex-1 flex-col gap-5 p-4 sm:p-6">
            <!-- Hero 360 -->
            <section class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm">
                <div
                    class="border-b border-border/80 bg-gradient-to-br from-primary/10 via-card to-sky-50/40 px-5 py-5 sm:px-6 dark:from-primary/15 dark:to-transparent"
                >
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="flex min-w-0 items-start gap-3">
                            <div
                                class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-primary text-primary-foreground shadow-sm"
                            >
                                <Gauge class="size-6" />
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h1 class="text-xl font-semibold tracking-tight text-foreground sm:text-2xl">
                                        Vue 360 Monétique
                                    </h1>
                                    <span
                                        class="rounded-full bg-primary/10 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-primary ring-1 ring-primary/20"
                                    >
                                        Coficarte
                                    </span>
                                </div>
                                <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-muted-foreground">
                                    <span class="inline-flex items-center gap-1.5">
                                        <CalendarRange class="size-3.5 text-primary" />
                                        {{ periodeLabel }}
                                    </span>
                                    <span class="inline-flex items-center gap-1.5">
                                        <Building2 class="size-3.5 text-primary" />
                                        {{ filtre_agence.libelle }}
                                    </span>
                                    <span class="inline-flex items-center gap-1.5">
                                        <CreditCard class="size-3.5 text-primary" />
                                        {{ perimetre === 'reseau' ? 'Périmètre réseau' : 'Périmètre agence' }}
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-end gap-2">
                            <div v-if="filtre_agence.peut_filtrer" class="min-w-[13rem]">
                                <label class="mb-1 block text-xs font-medium text-muted-foreground">
                                    Agence
                                </label>
                                <select
                                    v-model="agence"
                                    :class="[fieldClass, 'w-full rounded-md px-3 text-sm']"
                                    @change="applyPeriode()"
                                >
                                    <option value="all">Toutes les agences</option>
                                    <option v-if="inclure_siege" value="siege">Siège</option>
                                    <option
                                        v-for="a in agences"
                                        :key="a.id"
                                        :value="String(a.id)"
                                    >
                                        {{ a.nom }}{{ a.code ? ` (${a.code})` : '' }}
                                    </option>
                                </select>
                            </div>
                            <div class="min-w-[11rem]">
                                <label class="mb-1 block text-xs font-medium text-muted-foreground">
                                    Période
                                </label>
                                <select
                                    v-model="preset"
                                    :class="[fieldClass, 'w-full rounded-md px-3 text-sm']"
                                    @change="preset !== 'custom' && applyPeriode()"
                                >
                                    <option value="all">Toutes les périodes</option>
                                    <option value="current_month">Mois en cours</option>
                                    <option value="previous_month">Mois précédent</option>
                                    <option value="custom">Personnalisée</option>
                                </select>
                            </div>
                            <template v-if="preset === 'custom'">
                                <Input
                                    v-model="fromIso"
                                    type="date"
                                    :class="[fieldClass, 'w-36']"
                                    aria-label="Du"
                                />
                                <Input
                                    v-model="toIso"
                                    type="date"
                                    :class="[fieldClass, 'w-36']"
                                    aria-label="Au"
                                />
                                <Button type="button" class="h-10" @click="applyPeriode">
                                    Appliquer
                                </Button>
                            </template>
                            <a :href="exportUrl">
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-10 border-slate-300 bg-white"
                                >
                                    <Download class="mr-2 size-4" />
                                    Exporter
                                </Button>
                            </a>
                        </div>
                    </div>

                    <!-- Micro-stats 360 -->
                    <div class="mt-5 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                        <div
                            class="rounded-xl border border-white/60 bg-white/70 px-3 py-2.5 backdrop-blur-sm dark:border-border dark:bg-card/60"
                        >
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Agences actives
                            </p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums text-foreground">
                                {{ ventes_par_agence.length }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl border border-white/60 bg-white/70 px-3 py-2.5 backdrop-blur-sm dark:border-border dark:bg-card/60"
                        >
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Jours d’activité
                            </p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums text-foreground">
                                {{ joursActifs }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl border border-white/60 bg-white/70 px-3 py-2.5 backdrop-blur-sm dark:border-border dark:bg-card/60"
                        >
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Chargés de clientèle
                            </p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums text-foreground">
                                {{ ventes_par_cc.length }}
                            </p>
                        </div>
                        <div
                            class="rounded-xl border border-white/60 bg-white/70 px-3 py-2.5 backdrop-blur-sm dark:border-border dark:bg-card/60"
                        >
                            <p class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Apporteurs
                            </p>
                            <p class="mt-0.5 text-lg font-bold tabular-nums text-foreground">
                                {{ ventes_par_apporteur.length }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Accès rapides -->
                <div class="flex flex-wrap gap-2 border-b border-border/80 px-5 py-3 sm:px-6">
                    <Link
                        href="/monetique/ventes/historique"
                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-medium text-slate-700 transition hover:border-primary/30 hover:bg-primary/5 hover:text-primary dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-200"
                    >
                        <ShoppingCart class="size-3.5" />
                        Historique ventes
                    </Link>
                    <Link
                        href="/monetique/recharges/historique"
                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-medium text-slate-700 transition hover:border-primary/30 hover:bg-primary/5 hover:text-primary dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-200"
                    >
                        <RefreshCw class="size-3.5" />
                        Historique recharges
                    </Link>
                    <Link
                        href="/monetique/campagnes"
                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-medium text-slate-700 transition hover:border-primary/30 hover:bg-primary/5 hover:text-primary dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-200"
                    >
                        <Megaphone class="size-3.5" />
                        Campagnes
                    </Link>
                    <Link
                        href="/monetique/parametrage/seuils-stock"
                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-slate-50 px-3 py-1 text-xs font-medium text-slate-700 transition hover:border-primary/30 hover:bg-primary/5 hover:text-primary dark:border-slate-700 dark:bg-slate-900/40 dark:text-slate-200"
                    >
                        <Target class="size-3.5" />
                        Seuils & objectifs
                    </Link>
                </div>

                <!-- Onglets 360 -->
                <nav class="flex gap-1 overflow-x-auto px-5 sm:px-6" aria-label="Vues 360">
                    <button
                        v-for="o in onglets"
                        :key="o.id"
                        type="button"
                        class="relative inline-flex items-center gap-2 border-b-2 px-4 py-3 text-sm font-medium whitespace-nowrap transition"
                        :class="
                            onglet === o.id
                                ? 'border-primary text-primary'
                                : 'border-transparent text-muted-foreground hover:border-slate-300 hover:text-foreground'
                        "
                        @click="onglet = o.id"
                    >
                        {{ o.label }}
                        <span
                            v-if="o.count !== null"
                            class="rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums"
                            :class="
                                onglet === o.id
                                    ? 'bg-primary/10 text-primary'
                                    : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                            "
                        >
                            {{ o.count }}
                        </span>
                    </button>
                </nav>
            </section>

            <!-- Alertes -->
            <section
                v-if="alertes.length"
                class="rounded-2xl border border-amber-200 bg-amber-50/90 px-4 py-3 sm:px-5 dark:border-amber-900 dark:bg-amber-950/40"
            >
                <div class="mb-2 flex items-center gap-2 text-sm font-semibold text-amber-900 dark:text-amber-100">
                    <AlertTriangle class="size-4" />
                    Agences sous objectif (&lt; 70 %)
                </div>
                <ul class="flex flex-wrap gap-2">
                    <li
                        v-for="(a, i) in alertes"
                        :key="i"
                        class="rounded-full bg-white px-2.5 py-1 text-xs font-medium text-amber-900 ring-1 ring-amber-200 dark:bg-amber-950 dark:text-amber-100 dark:ring-amber-800"
                    >
                        {{ a.agence }} — {{ a.nb_ventes }}/{{ a.objectif_nb_ventes }}
                        ({{ a.pct_ventes }} %)
                    </li>
                </ul>
            </section>

            <!-- KPI strip (toujours visible) -->
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-7">
                <div
                    v-for="k in kpis"
                    :key="k.key"
                    class="rounded-2xl border border-border/80 bg-card p-4 shadow-sm"
                >
                    <div class="flex items-start justify-between gap-2">
                        <p class="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                            {{ k.label }}
                        </p>
                        <div class="rounded-lg p-2" :class="toneIcon(k.tone)">
                            <component :is="k.icon" class="size-4" />
                        </div>
                    </div>
                    <p class="mt-2 text-xl font-bold tabular-nums text-foreground sm:text-2xl">
                        {{ k.value }}
                    </p>
                    <p class="mt-1 truncate text-xs text-muted-foreground">{{ k.hint }}</p>
                    <div
                        v-if="k.objectif && k.objectif > 0 && k.realise !== undefined"
                        class="mt-3 space-y-1"
                    >
                        <div class="flex justify-between gap-2 text-xs text-muted-foreground">
                            <span class="truncate">
                                Obj.
                                {{
                                    k.objectifIsMontant
                                        ? formatCfa(k.objectif)
                                        : formatCompact(k.objectif)
                                }}
                            </span>
                            <span class="shrink-0 font-medium text-primary">
                                {{ pctLabel(k.realise, k.objectif) }}
                            </span>
                        </div>
                        <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                            <div
                                class="h-full rounded-full bg-primary transition-all"
                                :style="{
                                    width: `${pctObjectif(k.realise, k.objectif) ?? 0}%`,
                                }"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- ONGLET : Vue d'ensemble -->
            <template v-if="onglet === 'vue'">
                <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
                    <section
                        class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm xl:col-span-5"
                    >
                        <div
                            class="flex items-center gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                        >
                            <TrendingUp class="size-5 shrink-0 text-primary" />
                            <div>
                                <h2 class="font-semibold text-foreground">Activité dans le temps</h2>
                                <p class="text-xs text-muted-foreground">
                                    Ventes & recharges, jours actifs uniquement
                                </p>
                            </div>
                        </div>
                        <div
                            v-if="!hasSerieData"
                            class="flex flex-col items-center justify-center px-6 py-10 text-center"
                        >
                            <Inbox class="mx-auto mb-2 size-7 text-slate-300" />
                            <p class="text-sm text-muted-foreground">Aucune activité sur la période.</p>
                        </div>
                        <div v-else class="space-y-4 p-4">
                            <p class="text-xs text-muted-foreground">
                                {{ joursActifs }} jour{{ joursActifs > 1 ? 's' : '' }} d’activité
                                <span v-if="serie_journaliere.length">
                                    · {{ serie_journaliere[0]?.label }} —
                                    {{ serie_journaliere[serie_journaliere.length - 1]?.label }}
                                </span>
                            </p>
                            <div class="overflow-x-auto pb-1">
                                <div class="flex min-w-min items-end gap-2.5">
                                    <div
                                        v-for="d in serieActive"
                                        :key="d.date"
                                        class="group flex w-12 shrink-0 flex-col items-center gap-1"
                                        :title="`${d.label} : ${d.nb_ventes} vente(s)${d.montant_recharges > 0 ? `, ${formatCfa(d.montant_recharges)}` : ''}`"
                                    >
                                        <span
                                            class="text-[11px] font-semibold tabular-nums text-foreground opacity-80 group-hover:opacity-100"
                                        >
                                            {{ d.nb_ventes }}
                                        </span>
                                        <div class="flex h-28 w-full items-end justify-center">
                                            <div
                                                class="w-7 rounded-t-md bg-primary shadow-sm transition-all group-hover:bg-primary/90"
                                                :style="{
                                                    height: barPct(d.nb_ventes, maxSerieVentes),
                                                    minHeight: '6px',
                                                }"
                                            />
                                        </div>
                                        <span class="text-center text-[10px] leading-tight text-muted-foreground">
                                            {{ d.label }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                            <div v-if="hasRechargesSerie" class="border-t border-border/80 pt-3">
                                <p
                                    class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground"
                                >
                                    Recharges encaissées
                                </p>
                                <div class="flex items-end gap-2.5 overflow-x-auto pb-1">
                                    <div
                                        v-for="d in serieActive.filter((j) => j.montant_recharges > 0)"
                                        :key="'r-' + d.date"
                                        class="flex w-14 shrink-0 flex-col items-center gap-1"
                                    >
                                        <span class="text-[10px] font-medium tabular-nums text-emerald-700">
                                            {{ d.montant_recharges.toLocaleString('fr-FR') }}
                                        </span>
                                        <div class="flex h-14 w-full items-end justify-center">
                                            <div
                                                class="w-7 rounded-t-md bg-emerald-500"
                                                :style="{
                                                    height: barPct(
                                                        d.montant_recharges,
                                                        maxSerieRecharges,
                                                    ),
                                                    minHeight: '6px',
                                                }"
                                            />
                                        </div>
                                        <span class="text-[10px] text-muted-foreground">{{ d.label }}</span>
                                    </div>
                                </div>
                            </div>
                            <p v-else class="text-xs text-muted-foreground">
                                Aucune recharge encaissée sur la période.
                            </p>
                        </div>
                    </section>

                    <section
                        class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm xl:col-span-7"
                    >
                        <div
                            class="flex items-center justify-between gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                        >
                            <div class="flex items-center gap-2">
                                <Building2 class="size-5 shrink-0 text-primary" />
                                <div>
                                    <h2 class="font-semibold text-foreground">Top réseau</h2>
                                    <p class="text-xs text-muted-foreground">
                                        Aperçu agences — détail dans l’onglet Réseau
                                    </p>
                                </div>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                class="h-8 text-xs text-primary"
                                @click="onglet = 'reseau'"
                            >
                                Voir tout
                            </Button>
                        </div>
                        <div
                            v-if="!ventes_par_agence.length"
                            class="flex flex-col items-center justify-center px-6 py-10 text-center"
                        >
                            <Inbox class="mx-auto mb-2 size-7 text-slate-300" />
                            <p class="text-sm text-muted-foreground">Aucune vente encaissée.</p>
                        </div>
                        <ul v-else class="divide-y divide-border">
                            <li
                                v-for="(r, i) in ventes_par_agence.slice(0, 6)"
                                :key="i"
                                class="flex items-center gap-3 px-4 py-3 hover:bg-muted/30"
                            >
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary"
                                >
                                    {{ i + 1 }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-foreground">
                                        {{ r.agence }}
                                    </p>
                                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                        <div
                                            class="h-full rounded-full bg-primary/80"
                                            :style="{
                                                width: `${partVentes(r.nb_ventes) ?? 0}%`,
                                            }"
                                        />
                                    </div>
                                </div>
                                <div class="shrink-0 text-right">
                                    <p class="text-sm font-semibold tabular-nums text-foreground">
                                        {{ r.nb_ventes }}
                                        <span class="text-xs font-medium text-muted-foreground">
                                            ({{ partVentes(r.nb_ventes) ?? 0 }} %)
                                        </span>
                                    </p>
                                    <p class="text-xs tabular-nums text-primary">
                                        {{ formatCfa(r.volume_ventes) }}
                                    </p>
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>

                <div class="grid grid-cols-1 gap-4 xl:grid-cols-12">
                    <section
                        class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm xl:col-span-6"
                    >
                        <div
                            class="flex items-center justify-between gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                        >
                            <div class="flex items-center gap-2">
                                <UserCircle class="size-5 shrink-0 text-primary" />
                                <h2 class="font-semibold text-foreground">Top chargés de clientèle</h2>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                class="h-8 text-xs text-primary"
                                @click="onglet = 'acteurs'"
                            >
                                Voir tout
                            </Button>
                        </div>
                        <div
                            v-if="!ventes_par_cc.length"
                            class="px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            Aucune donnée.
                        </div>
                        <ul v-else class="divide-y divide-border p-2">
                            <li
                                v-for="(r, i) in ventes_par_cc.slice(0, 5)"
                                :key="i"
                                class="rounded-lg px-3 py-2.5 hover:bg-muted/30"
                            >
                                <div class="mb-1.5 flex items-center justify-between gap-3">
                                    <span class="truncate text-sm font-medium">{{ r.nom }}</span>
                                    <span class="shrink-0 text-sm font-semibold tabular-nums text-primary">
                                        {{ r.nb_ventes }}
                                        <span
                                            v-if="partVentes(r.nb_ventes) !== null"
                                            class="ml-1 text-xs font-medium text-muted-foreground"
                                        >
                                            {{ partVentes(r.nb_ventes) }} %
                                        </span>
                                    </span>
                                </div>
                                <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div
                                        class="h-full rounded-full bg-primary/70"
                                        :style="{ width: barPct(r.nb_ventes, maxCc) }"
                                    />
                                </div>
                            </li>
                        </ul>
                    </section>

                    <section
                        class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm xl:col-span-6"
                    >
                        <div
                            class="flex items-center justify-between gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                        >
                            <div class="flex items-center gap-2">
                                <Users class="size-5 shrink-0 text-primary" />
                                <h2 class="font-semibold text-foreground">Top apporteurs</h2>
                            </div>
                            <Button
                                type="button"
                                variant="ghost"
                                class="h-8 text-xs text-primary"
                                @click="onglet = 'acteurs'"
                            >
                                Voir tout
                            </Button>
                        </div>
                        <div
                            v-if="!ventes_par_apporteur.length"
                            class="px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            Aucune vente liée à un apporteur.
                        </div>
                        <ul v-else class="divide-y divide-border p-2">
                            <li
                                v-for="(r, i) in ventes_par_apporteur.slice(0, 5)"
                                :key="i"
                                class="rounded-lg px-3 py-2.5 hover:bg-muted/30"
                            >
                                <div class="mb-1.5 flex items-center justify-between gap-3">
                                    <span class="truncate text-sm font-medium">{{ r.apporteur }}</span>
                                    <span class="shrink-0 text-sm font-semibold tabular-nums text-emerald-700">
                                        {{ r.nb_ventes }}
                                        <span
                                            v-if="partVentes(r.nb_ventes) !== null"
                                            class="ml-1 text-xs font-medium text-muted-foreground"
                                        >
                                            {{ partVentes(r.nb_ventes) }} %
                                        </span>
                                    </span>
                                </div>
                                <div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                    <div
                                        class="h-full rounded-full bg-emerald-500/80"
                                        :style="{ width: barPct(r.nb_ventes, maxApporteur) }"
                                    />
                                </div>
                            </li>
                        </ul>
                    </section>
                </div>
            </template>

            <!-- ONGLET : Réseau -->
            <section
                v-if="onglet === 'reseau'"
                class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm"
            >
                <div
                    class="flex items-center gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                >
                    <Building2 class="size-5 shrink-0 text-primary" />
                    <div>
                        <h2 class="font-semibold text-foreground">Agences vs objectifs</h2>
                        <p class="text-xs text-muted-foreground">
                            {{
                                hasObjectifsAgence
                                    ? 'Triées par atteinte, retards en tête'
                                    : 'Part des ventes encaissées'
                            }}
                        </p>
                    </div>
                </div>
                <div
                    v-if="!ventes_par_agence.length"
                    class="flex flex-col items-center justify-center px-6 py-12 text-center"
                >
                    <Inbox class="mx-auto mb-2 size-7 text-slate-300" />
                    <p class="text-sm text-muted-foreground">Aucune vente encaissée sur la période.</p>
                </div>
                <div v-else class="max-h-[min(36rem,65vh)] overflow-auto">
                    <table class="w-full min-w-[640px] text-sm">
                        <thead
                            class="sticky top-0 z-10 bg-muted/90 text-left text-xs font-semibold uppercase tracking-wider text-muted-foreground backdrop-blur-sm"
                        >
                            <tr>
                                <th class="px-4 py-3">Agence</th>
                                <th class="px-4 py-3 text-right">Ventes</th>
                                <th class="px-4 py-3 text-right">Part</th>
                                <template v-if="hasObjectifsAgence">
                                    <th class="px-4 py-3 text-right">Atteinte</th>
                                    <th class="px-4 py-3 text-right">Écart</th>
                                </template>
                                <th class="px-4 py-3 text-right">Volume</th>
                                <th class="px-4 py-3 text-right">Recharges</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr
                                v-for="(r, i) in ventes_par_agence"
                                :key="i"
                                class="hover:bg-muted/30"
                            >
                                <td class="px-4 py-3 font-medium text-foreground">{{ r.agence }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    <span class="font-medium">{{ r.nb_ventes }}</span>
                                    <span
                                        v-if="r.objectif_nb_ventes > 0"
                                        class="block text-xs text-muted-foreground"
                                    >
                                        / {{ r.objectif_nb_ventes }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums text-muted-foreground">
                                    {{
                                        partVentes(r.nb_ventes) === null
                                            ? '—'
                                            : `${partVentes(r.nb_ventes)} %`
                                    }}
                                </td>
                                <template v-if="hasObjectifsAgence">
                                    <td class="px-4 py-3 text-right">
                                        <span
                                            class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1"
                                            :class="pctBadgeClass(r.pct_ventes)"
                                        >
                                            {{ r.pct_ventes === null ? '—' : `${r.pct_ventes} %` }}
                                        </span>
                                    </td>
                                    <td
                                        class="px-4 py-3 text-right font-semibold tabular-nums"
                                        :class="ecartClass(r.ecart_ventes, r.objectif_nb_ventes > 0)"
                                    >
                                        {{
                                            r.objectif_nb_ventes > 0
                                                ? (r.ecart_ventes > 0 ? '+' : '') + r.ecart_ventes
                                                : '—'
                                        }}
                                    </td>
                                </template>
                                <td class="px-4 py-3 text-right font-medium tabular-nums text-primary">
                                    {{ formatCfa(r.volume_ventes) }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    <span>{{ formatCfa(r.montant_recharges) }}</span>
                                    <span
                                        v-if="r.objectif_montant_recharges > 0"
                                        class="mt-0.5 block text-xs text-muted-foreground"
                                    >
                                        {{ r.pct_recharges }} % obj.
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- ONGLET : Acteurs -->
            <div v-if="onglet === 'acteurs'" class="grid grid-cols-1 gap-4 xl:grid-cols-12">
                <section
                    class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm xl:col-span-6"
                >
                    <div
                        class="flex items-center gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                    >
                        <UserCircle class="size-5 shrink-0 text-primary" />
                        <div>
                            <h2 class="font-semibold text-foreground">Chargés de clientèle</h2>
                            <p class="text-xs text-muted-foreground">
                                {{ ventes_par_cc.length }} contributeur(s)
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="!ventes_par_cc.length"
                        class="flex flex-col items-center justify-center px-6 py-12 text-center"
                    >
                        <Inbox class="mx-auto mb-2 size-7 text-slate-300" />
                        <p class="text-sm text-muted-foreground">Aucune donnée pour cette répartition.</p>
                    </div>
                    <ul
                        v-else
                        class="max-h-[min(32rem,60vh)] divide-y divide-border overflow-y-auto p-2"
                    >
                        <li
                            v-for="(r, i) in ventes_par_cc"
                            :key="i"
                            class="rounded-lg px-3 py-3 hover:bg-muted/30"
                        >
                            <div class="mb-1.5 flex items-center justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[10px] font-bold text-primary"
                                    >
                                        {{ i + 1 }}
                                    </span>
                                    <span class="truncate text-sm font-medium text-foreground">
                                        {{ r.nom }}
                                    </span>
                                </div>
                                <span class="shrink-0 text-sm font-semibold tabular-nums text-primary">
                                    {{ r.nb_ventes }}
                                    <span
                                        v-if="partVentes(r.nb_ventes) !== null"
                                        class="ml-1 text-xs font-medium text-muted-foreground"
                                    >
                                        {{ partVentes(r.nb_ventes) }} %
                                    </span>
                                </span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div
                                    class="h-full rounded-full bg-primary/70 transition-all"
                                    :style="{ width: barPct(r.nb_ventes, maxCc) }"
                                />
                            </div>
                        </li>
                    </ul>
                </section>

                <section
                    class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm xl:col-span-6"
                >
                    <div
                        class="flex items-center gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                    >
                        <Users class="size-5 shrink-0 text-primary" />
                        <div>
                            <h2 class="font-semibold text-foreground">Apporteurs d’affaires</h2>
                            <p class="text-xs text-muted-foreground">
                                {{ ventes_par_apporteur.length }} apporteur(s)
                            </p>
                        </div>
                    </div>
                    <div
                        v-if="!ventes_par_apporteur.length"
                        class="flex flex-col items-center justify-center px-6 py-12 text-center"
                    >
                        <Inbox class="mx-auto mb-2 size-7 text-slate-300" />
                        <p class="text-sm text-muted-foreground">
                            Aucune vente associée à un apporteur sur la période.
                        </p>
                    </div>
                    <ul
                        v-else
                        class="max-h-[min(32rem,60vh)] divide-y divide-border overflow-y-auto p-2"
                    >
                        <li
                            v-for="(r, i) in ventes_par_apporteur"
                            :key="i"
                            class="rounded-lg px-3 py-3 hover:bg-muted/30"
                        >
                            <div class="mb-1.5 flex items-center justify-between gap-3">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="flex size-6 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-[10px] font-bold text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300"
                                    >
                                        {{ i + 1 }}
                                    </span>
                                    <span class="truncate text-sm font-medium text-foreground">
                                        {{ r.apporteur }}
                                    </span>
                                </div>
                                <span class="shrink-0 text-sm font-semibold tabular-nums text-emerald-700">
                                    {{ r.nb_ventes }}
                                    <span
                                        v-if="partVentes(r.nb_ventes) !== null"
                                        class="ml-1 text-xs font-medium text-muted-foreground"
                                    >
                                        {{ partVentes(r.nb_ventes) }} %
                                    </span>
                                </span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                                <div
                                    class="h-full rounded-full bg-emerald-500/80 transition-all"
                                    :style="{ width: barPct(r.nb_ventes, maxApporteur) }"
                                />
                            </div>
                        </li>
                    </ul>
                </section>
            </div>

            <!-- ONGLET : Campagnes -->
            <section
                v-if="onglet === 'campagnes'"
                class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm"
            >
                <div
                    class="flex items-center gap-2 border-b border-border/80 bg-gradient-to-r from-primary/5 via-transparent to-transparent px-4 py-3"
                >
                    <Megaphone class="size-5 shrink-0 text-primary" />
                    <div>
                        <h2 class="font-semibold text-foreground">Campagnes actives — avancement</h2>
                        <p class="text-xs text-muted-foreground">Objectifs ventes & recharges</p>
                    </div>
                </div>
                <div
                    v-if="!campagnes.length"
                    class="flex flex-col items-center justify-center px-6 py-12 text-center"
                >
                    <Inbox class="mx-auto mb-2 size-7 text-slate-300" />
                    <p class="text-sm text-muted-foreground">Aucune campagne active à la date du jour.</p>
                </div>
                <div v-else class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div
                        v-for="c in campagnes"
                        :key="c.id"
                        class="space-y-3 rounded-xl border border-slate-200 bg-slate-50/80 p-4 dark:border-border dark:bg-muted/20"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-semibold text-foreground">{{ c.nom }}</p>
                            <span
                                v-if="
                                    pctObjectif(c.ventes_realisees, c.objectif_ventes) !== null &&
                                    (pctObjectif(c.ventes_realisees, c.objectif_ventes) as number) < 50
                                "
                                class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-amber-800 ring-1 ring-amber-200"
                            >
                                À risque
                            </span>
                        </div>
                        <div>
                            <div class="mb-1 flex justify-between text-xs text-muted-foreground">
                                <span>Ventes</span>
                                <span class="font-medium tabular-nums text-foreground">
                                    {{ c.ventes_realisees }} / {{ c.objectif_ventes || '—' }}
                                </span>
                            </div>
                            <div
                                v-if="pctObjectif(c.ventes_realisees, c.objectif_ventes) !== null"
                                class="h-2 overflow-hidden rounded-full bg-white ring-1 ring-slate-200 dark:bg-card"
                            >
                                <div
                                    class="h-full rounded-full bg-primary"
                                    :style="{
                                        width: pctObjectif(c.ventes_realisees, c.objectif_ventes) + '%',
                                    }"
                                />
                            </div>
                            <p v-else class="text-xs text-muted-foreground">Pas d’objectif ventes</p>
                        </div>
                        <div>
                            <div class="mb-1 flex justify-between text-xs text-muted-foreground">
                                <span>Recharges (FCFA)</span>
                                <span class="font-medium tabular-nums text-foreground">
                                    {{ c.montant_recharges.toLocaleString('fr-FR') }} /
                                    {{
                                        c.objectif_montant_recharges > 0
                                            ? c.objectif_montant_recharges.toLocaleString('fr-FR')
                                            : '—'
                                    }}
                                </span>
                            </div>
                            <div
                                v-if="
                                    pctObjectif(c.montant_recharges, c.objectif_montant_recharges) !==
                                    null
                                "
                                class="h-2 overflow-hidden rounded-full bg-white ring-1 ring-slate-200 dark:bg-card"
                            >
                                <div
                                    class="h-full rounded-full bg-emerald-500"
                                    :style="{
                                        width:
                                            pctObjectif(
                                                c.montant_recharges,
                                                c.objectif_montant_recharges,
                                            ) + '%',
                                    }"
                                />
                            </div>
                            <p v-else class="text-xs text-muted-foreground">Pas d’objectif recharges</p>
                        </div>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
