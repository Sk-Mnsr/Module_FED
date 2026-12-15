<script setup lang="ts">
import { computed, ref } from 'vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

export type ChampDef = {
    code: string;
    libelle: string;
    type: 'texte' | 'liste' | 'numerique' | 'date' | 'table' | string;
    obligatoire?: boolean;
    visible?: boolean;
    gris?: boolean;
    valeur_defaut?: string | null;
    ecran_code?: string | null;
    options?: {
        max_length?: number | null;
        recherche?: string | null;
        min?: number | string | null;
        max?: number | string | null;
        decimales?: number | null;
        /** Regroupement visuel (Client, Prêt, Couverture…). */
        section?: string | null;
        /** Lecture seule : valeur mise en avant (vert). */
        mise_en_avant?: boolean;
        /** Lecture seule : valeur en alerte (rouge) si elle figure dans la liste, ou si « >0 » et positive. */
        alerte_si?: string[] | '>0';
        valeurs?: Array<{
            code: string;
            libelle: string;
            actif?: boolean;
            ordre?: number;
        }>;
        table_code?: string;
        colonne_valeur?: string;
        colonne_libelle?: string;
        colonnes_desactivees?: string[];
    };
    valeurs?: Array<{ code: string; libelle: string }>;
    pieces_existantes?: string[];
};

const props = withDefaults(
    defineProps<{
        champ: ChampDef;
        modelValue: string | number | null;
        inputClass?: string;
        error?: string | null;
    }>(),
    {
        inputClass: 'h-10 w-full rounded-md border border-input bg-background px-3 text-sm',
        error: null,
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string | number | null];
    files: [files: File[]];
}>();

const fichiersChoisis = ref<string[]>([]);

const onFiles = (e: Event) => {
    const files = Array.from((e.target as HTMLInputElement).files ?? []);
    fichiersChoisis.value = files.map((f) => f.name);
    emit('files', files);
};

const isSelect = computed(() => props.champ.type === 'liste' || props.champ.type === 'table');

const listeOptions = computed(() => {
    if (props.champ.valeurs?.length) return props.champ.valeurs;
    return (props.champ.options?.valeurs ?? []).filter((v) => v.actif !== false);
});

const step = computed(() => {
    const d = props.champ.options?.decimales;
    if (d === null || d === undefined) return '0.01';
    if (d === 0) return '1';
    return `0.${'0'.repeat(Math.max(0, d - 1))}1`;
});

const onInput = (e: Event) => {
    const target = e.target as HTMLInputElement | HTMLSelectElement;
    emit('update:modelValue', target.value === '' ? null : target.value);
};
</script>

<template>
    <div v-if="champ.visible !== false" class="space-y-1.5">
        <Label>
            {{ champ.libelle }}
            <span v-if="champ.obligatoire" class="text-destructive">*</span>
            <span
                v-if="champ.type === 'table' && champ.options?.table_code"
                class="ml-1 font-mono text-[10px] text-muted-foreground"
            >
                ← {{ champ.options.table_code }}
            </span>
        </Label>

        <select
            v-if="isSelect"
            :value="modelValue ?? ''"
            :disabled="champ.gris"
            :class="inputClass"
            :required="champ.obligatoire"
            @change="onInput"
        >
            <option value="">— Sélectionner —</option>
            <option v-for="v in listeOptions" :key="v.code" :value="v.code">
                {{ v.libelle }}
            </option>
        </select>

        <Input
            v-else-if="champ.type === 'numerique'"
            :model-value="modelValue ?? ''"
            type="number"
            :step="step"
            :min="champ.options?.min ?? undefined"
            :max="champ.options?.max ?? undefined"
            :disabled="champ.gris"
            :required="champ.obligatoire"
            :class="inputClass"
            @update:model-value="(v) => emit('update:modelValue', v === '' ? null : v)"
        />

        <div v-else-if="champ.type === 'fichier'" class="space-y-1">
            <input
                type="file"
                multiple
                accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx,.csv,.txt"
                :disabled="champ.gris"
                class="block w-full rounded-md border border-dashed border-slate-300 bg-white px-3 py-2 text-sm text-slate-600 file:mr-3 file:rounded file:border-0 file:bg-slate-100 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-slate-700"
                @change="onFiles"
            />
            <p v-if="champ.pieces_existantes?.length" class="text-xs text-emerald-700">
                Déjà joint : {{ champ.pieces_existantes.join(', ') }}
            </p>
            <p v-if="fichiersChoisis.length" class="text-xs text-slate-500">{{ fichiersChoisis.join(', ') }}</p>
            <p v-else class="text-xs text-slate-400">PDF, image, Word ou Excel, 10 Mo maximum par fichier.</p>
        </div>

        <Input
            v-else-if="champ.type === 'date'"
            :model-value="modelValue ?? ''"
            type="date"
            :disabled="champ.gris"
            :required="champ.obligatoire"
            :class="inputClass"
            @update:model-value="(v) => emit('update:modelValue', v === '' ? null : v)"
        />

        <Input
            v-else
            :model-value="modelValue ?? ''"
            type="text"
            :maxlength="champ.options?.max_length ?? undefined"
            :disabled="champ.gris"
            :required="champ.obligatoire"
            :class="inputClass"
            @update:model-value="(v) => emit('update:modelValue', v === '' ? null : v)"
        />

        <p v-if="error" class="text-xs text-destructive">{{ error }}</p>
        <p
            v-else-if="champ.type === 'table' && !listeOptions.length"
            class="text-xs text-muted-foreground"
        >
            Aucune valeur — vérifiez la table source et les colonnes.
        </p>
    </div>
</template>
