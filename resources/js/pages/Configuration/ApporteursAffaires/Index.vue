<script setup lang="ts">
import { computed, ref } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import OdActionIcon from '@/components/OdActionIcon.vue';
import OdConfirmDialog from '@/components/OdConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import DataTable from '@/components/DataTable.vue';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    BriefcaseBusiness,
    Pencil,
    Plus,
    RefreshCw,
    Search,
    Trash2,
    X,
} from 'lucide-vue-next';

type ApporteurRow = {
    id: number;
    code: string | null;
    nom: string;
    actif: boolean;
};

const props = defineProps<{
    apporteurs: {
        data: ApporteurRow[];
        current_page: number;
        per_page: number;
        total: number;
    };
    filters?: { q?: string; statut?: string };
}>();

const breadcrumbs = [
    { title: 'Administration', href: '#' },
    { title: 'Apporteurs d’affaires', href: '/apporteurs-affaires' },
];

const columns = [
    { key: 'code', title: 'Code', sortable: true },
    { key: 'nom', title: 'Nom', sortable: true },
    { key: 'actif', title: 'Statut' },
    { key: 'actions', title: 'Actions' },
];

const fieldClass =
    'h-10 border-slate-300 bg-white text-slate-900 shadow-sm placeholder:text-slate-400 focus-visible:border-primary focus-visible:ring-primary/30 dark:border-slate-600 dark:bg-card dark:text-foreground';

const page = usePage();
const flash = computed(
    () => page.props.flash as { success?: string; error?: string; warning?: string } | undefined,
);

const searchForm = ref({
    q: props.filters?.q ?? '',
    statut: props.filters?.statut ?? '',
});

const hasActiveFilters = computed(
    () => Boolean(searchForm.value.q.trim() || searchForm.value.statut),
);

function filterParams(extra: Record<string, string | number> = {}) {
    const params: Record<string, string | number> = { ...extra };
    const q = searchForm.value.q.trim();
    if (q) params.q = q;
    if (searchForm.value.statut) params.statut = searchForm.value.statut;
    return params;
}

function applySearch() {
    router.get('/apporteurs-affaires', filterParams({ page: 1 }), {
        preserveScroll: true,
        preserveState: true,
        replace: true,
    });
}

function resetSearch() {
    searchForm.value = { q: '', statut: '' };
    router.get('/apporteurs-affaires', {}, { preserveScroll: true, replace: true });
}

function onPageChange(pageNum: number) {
    router.get('/apporteurs-affaires', filterParams({ page: pageNum }), {
        preserveState: true,
        replace: true,
    });
}

const showModal = ref(false);
const isEditing = ref(false);
const form = ref({
    id: null as number | null,
    code: '',
    nom: '',
    actif: true,
});

function openCreateModal() {
    isEditing.value = false;
    form.value = { id: null, code: '', nom: '', actif: true };
    showModal.value = true;
}

function openEditModal(row: ApporteurRow) {
    isEditing.value = true;
    form.value = {
        id: row.id,
        code: row.code ?? '',
        nom: row.nom,
        actif: row.actif,
    };
    showModal.value = true;
}

function submitForm() {
    const code = form.value.code.trim();
    const nom = form.value.nom.trim();
    if (isEditing.value && form.value.id !== null) {
        router.put(
            `/apporteurs-affaires/${form.value.id}`,
            { code, nom, actif: form.value.actif },
            {
                preserveScroll: true,
                onSuccess: () => {
                    showModal.value = false;
                },
            },
        );
        return;
    }

    router.post(
        '/apporteurs-affaires',
        { code, nom },
        {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false;
            },
        },
    );
}

const syncProcessing = ref(false);

function syncFlexcube() {
    if (syncProcessing.value) return;
    syncProcessing.value = true;
    router.post(
        '/apporteurs-affaires/sync-flexcube',
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                syncProcessing.value = false;
            },
        },
    );
}

const confirmOpen = ref(false);
const confirmTarget = ref<ApporteurRow | null>(null);
const deleteProcessing = ref(false);

function askDelete(row: ApporteurRow) {
    confirmTarget.value = row;
    confirmOpen.value = true;
}

function confirmDelete() {
    const target = confirmTarget.value;
    if (!target || deleteProcessing.value) return;
    deleteProcessing.value = true;
    router.delete(`/apporteurs-affaires/${target.id}`, {
        preserveScroll: true,
        onFinish: () => {
            deleteProcessing.value = false;
            confirmOpen.value = false;
            confirmTarget.value = null;
        },
    });
}
</script>

<template>
    <Head title="Apporteurs d’affaires — Administration" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex flex-col gap-6 p-4 sm:p-6">
            <div
                v-if="flash?.success"
                class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200"
            >
                {{ flash.success }}
            </div>
            <div
                v-if="flash?.warning"
                class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200"
            >
                {{ flash.warning }}
            </div>
            <div
                v-if="flash?.error"
                class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"
            >
                {{ flash.error }}
            </div>

            <section class="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-sm">
                <div
                    class="border-b border-border/80 bg-gradient-to-r from-primary/5 via-card to-transparent px-5 py-5 sm:px-6 dark:from-primary/10"
                >
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div class="flex items-start gap-3">
                            <div
                                class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground shadow-sm"
                            >
                                <BriefcaseBusiness class="size-5" />
                            </div>
                            <div>
                                <h1 class="text-xl font-semibold tracking-tight text-foreground">
                                    Apporteurs d’affaires
                                </h1>
                                <p class="mt-1 text-sm text-muted-foreground">
                                    Référentiel national synchronisé depuis Flexcube.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div
                                class="inline-flex items-center gap-2 rounded-full border border-sky-200 bg-sky-50 px-3 py-1.5 text-sm text-sky-900 dark:border-sky-900 dark:bg-sky-950 dark:text-sky-200"
                            >
                                <span class="font-semibold tabular-nums">{{ apporteurs.total }}</span>
                                <span>enregistrements</span>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                class="h-10 border-slate-300"
                                :disabled="syncProcessing"
                                @click="syncFlexcube"
                            >
                                <RefreshCw
                                    class="mr-2 size-4"
                                    :class="{ 'animate-spin': syncProcessing }"
                                />
                                {{ syncProcessing ? 'Synchronisation…' : 'Synchroniser' }}
                            </Button>
                            <Button
                                type="button"
                                class="h-10 bg-primary text-primary-foreground hover:bg-primary/90"
                                @click="openCreateModal"
                            >
                                <Plus class="mr-2 size-4" />
                                Nouvel apporteur
                            </Button>
                        </div>
                    </div>
                </div>

                <div class="space-y-3 border-b border-border/80 p-5 sm:p-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <div class="relative flex-1">
                            <Search
                                class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400"
                            />
                            <Input
                                v-model="searchForm.q"
                                :class="[fieldClass, 'pl-9']"
                                placeholder="Rechercher un code ou un nom…"
                                @keydown.enter="applySearch"
                            />
                        </div>
                        <select
                            v-model="searchForm.statut"
                            :class="[
                                fieldClass,
                                'w-full rounded-md px-3 text-sm sm:w-40',
                            ]"
                        >
                            <option value="">Tous les statuts</option>
                            <option value="actif">Actifs</option>
                            <option value="inactif">Inactifs</option>
                        </select>
                        <div class="flex shrink-0 gap-2">
                            <Button
                                v-if="hasActiveFilters"
                                type="button"
                                variant="ghost"
                                class="h-10 text-muted-foreground"
                                @click="resetSearch"
                            >
                                <X class="size-4" /> Effacer
                            </Button>
                            <Button
                                type="button"
                                class="h-10 bg-primary text-primary-foreground hover:bg-primary/90"
                                @click="applySearch"
                            >
                                Rechercher
                            </Button>
                        </div>
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <DataTable
                        :headers="columns"
                        :items="apporteurs.data"
                        :current-page="apporteurs.current_page"
                        :items-per-page="apporteurs.per_page"
                        :total-items="apporteurs.total"
                        :show-select="false"
                        :on-page-change="onPageChange"
                    >
                        <template #item.code="{ item }">
                            <span class="font-mono text-sm font-medium text-foreground">
                                {{ item.code ?? '—' }}
                            </span>
                        </template>
                        <template #item.actif="{ item }">
                            <span
                                class="inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide"
                                :class="
                                    item.actif
                                        ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200'
                                        : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'
                                "
                            >
                                {{ item.actif ? 'Actif' : 'Inactif' }}
                            </span>
                        </template>
                        <template #item.actions="{ item }">
                            <div
                                class="inline-flex items-center gap-0.5 rounded-2xl border border-slate-200/90 bg-slate-50/90 p-1 shadow-sm dark:border-slate-700 dark:bg-slate-900/40"
                                role="group"
                                aria-label="Actions"
                            >
                                <OdActionIcon
                                    :icon="Pencil"
                                    label="Modifier"
                                    variant="neutral"
                                    @click="openEditModal(item)"
                                />
                                <OdActionIcon
                                    v-if="item.actif"
                                    :icon="Trash2"
                                    label="Désactiver"
                                    variant="danger"
                                    :disabled="deleteProcessing"
                                    @click="askDelete(item)"
                                />
                            </div>
                        </template>
                    </DataTable>
                </div>
            </section>
        </div>

        <Dialog :open="showModal" @update:open="showModal = $event">
            <DialogContent class="max-w-lg">
                <DialogHeader>
                    <DialogTitle>
                        {{ isEditing ? 'Modifier l’apporteur' : 'Nouvel apporteur d’affaires' }}
                    </DialogTitle>
                </DialogHeader>
                <form class="space-y-4 py-4" @submit.prevent="submitForm">
                    <div class="space-y-2">
                        <Label for="code" class="text-xs font-medium text-muted-foreground">
                            Code
                        </Label>
                        <Input
                            id="code"
                            v-model="form.code"
                            required
                            maxlength="64"
                            :class="[fieldClass, 'uppercase']"
                        />
                    </div>
                    <div class="space-y-2">
                        <Label for="nom" class="text-xs font-medium text-muted-foreground">
                            Nom
                        </Label>
                        <Input
                            id="nom"
                            v-model="form.nom"
                            required
                            maxlength="191"
                            :class="fieldClass"
                        />
                    </div>
                    <div v-if="isEditing" class="flex items-center gap-2">
                        <input
                            id="actif"
                            v-model="form.actif"
                            type="checkbox"
                            class="rounded border-slate-300"
                        />
                        <Label for="actif" class="text-sm font-normal">Actif</Label>
                    </div>
                    <DialogFooter class="gap-2 sm:gap-0">
                        <Button type="button" variant="outline" @click="showModal = false">
                            Annuler
                        </Button>
                        <Button
                            type="submit"
                            class="bg-primary text-primary-foreground hover:bg-primary/90"
                        >
                            Enregistrer
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <OdConfirmDialog
            v-model:open="confirmOpen"
            title="Désactiver l’apporteur"
            :description="
                confirmTarget
                    ? `Voulez-vous vraiment désactiver « ${confirmTarget.nom} » ?`
                    : ''
            "
            confirm-label="Désactiver"
            variant="danger"
            :loading="deleteProcessing"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
