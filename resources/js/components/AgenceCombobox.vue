<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import { ChevronDown, X } from 'lucide-vue-next';

type AgenceOption = { id: number; code: string; nom: string };

const props = withDefaults(
    defineProps<{
        options: AgenceOption[];
        modelValue: string;
        id?: string;
        placeholder?: string;
        maxResults?: number;
        inputClass?: string;
    }>(),
    {
        id: 'agence',
        placeholder: 'Code ou nom…',
        maxResults: 80,
        inputClass: '',
    },
);

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const query = ref('');
const isOpen = ref(false);
const highlighted = ref(0);
const rootEl = ref<HTMLElement | null>(null);
const panelStyle = ref<Record<string, string>>({});

const normaliser = (s: string) =>
    s
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .trim();

const libelle = (a: AgenceOption) => `${a.code} — ${a.nom}`;

const selected = computed(
    () => props.options.find((a) => a.code === props.modelValue) ?? null,
);

const resultatsComplets = computed(() => {
    const q = normaliser(query.value);
    if (q === '') {
        return props.options;
    }

    return props.options.filter((a) => {
        const code = normaliser(a.code);
        const nom = normaliser(a.nom);
        // Le code peut être préfixe (« 52 » → 520, 521…) ou contenu du nom.
        return code.startsWith(q) || code.includes(q) || nom.includes(q);
    });
});

const resultats = computed(() => resultatsComplets.value.slice(0, props.maxResults));

const tronque = computed(() => resultatsComplets.value.length > props.maxResults);

const valeurAffichee = computed(() => {
    if (isOpen.value) {
        return query.value;
    }

    return selected.value ? libelle(selected.value) : props.modelValue;
});

function updatePanelPosition() {
    const el =
        rootEl.value?.querySelector<HTMLElement>('input') ?? rootEl.value;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    const width = Math.max(rect.width, 220);
    const spaceBelow = window.innerHeight - rect.bottom;
    const openUp = spaceBelow < 220 && rect.top > spaceBelow;

    panelStyle.value = openUp
        ? {
              position: 'fixed',
              left: `${rect.left}px`,
              width: `${width}px`,
              bottom: `${window.innerHeight - rect.top + 4}px`,
              top: 'auto',
              zIndex: '80',
          }
        : {
              position: 'fixed',
              left: `${rect.left}px`,
              width: `${width}px`,
              top: `${rect.bottom + 4}px`,
              bottom: 'auto',
              zIndex: '80',
          };
}

watch(query, () => {
    highlighted.value = 0;
});

watch(highlighted, async (index) => {
    await nextTick();
    document.getElementById(`${props.id}-option-${index}`)?.scrollIntoView({ block: 'nearest' });
});

watch(isOpen, (open) => {
    if (open) {
        nextTick(() => updatePanelPosition());
    }
});

function onScrollOrResize() {
    if (isOpen.value) {
        updatePanelPosition();
    }
}

onMounted(() => {
    window.addEventListener('resize', onScrollOrResize);
    window.addEventListener('scroll', onScrollOrResize, true);
});

onBeforeUnmount(() => {
    window.removeEventListener('resize', onScrollOrResize);
    window.removeEventListener('scroll', onScrollOrResize, true);
});

function ouvrir() {
    isOpen.value = true;
    // Champ vide à l’ouverture : on voit toute la liste, puis on tape le code.
    query.value = '';
    highlighted.value = 0;
    nextTick(() => updatePanelPosition());
}

function fermer() {
    const saisie = query.value.trim();
    if (saisie !== '') {
        const exact = props.options.find(
            (a) => normaliser(a.code) === normaliser(saisie),
        );
        if (exact) {
            emit('update:modelValue', exact.code);
        } else {
            // Préfixe unique (ex. « 518 » si une seule agence commence ainsi).
            const matches = resultatsComplets.value;
            if (matches.length === 1) {
                emit('update:modelValue', matches[0].code);
            }
        }
    }
    isOpen.value = false;
    query.value = '';
}

function choisir(a: AgenceOption) {
    emit('update:modelValue', a.code);
    isOpen.value = false;
    query.value = '';
}

function effacer() {
    emit('update:modelValue', '');
    query.value = '';
    isOpen.value = false;
}

function onInput(event: Event) {
    isOpen.value = true;
    query.value = (event.target as HTMLInputElement).value;
    nextTick(() => updatePanelPosition());
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        isOpen.value = true;
        highlighted.value = Math.min(
            highlighted.value + 1,
            Math.max(resultats.value.length - 1, 0),
        );
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        highlighted.value = Math.max(highlighted.value - 1, 0);
    } else if (event.key === 'Enter' && isOpen.value) {
        event.preventDefault();
        const choix = resultats.value[highlighted.value];
        if (choix) {
            choisir(choix);
            return;
        }
        const saisie = query.value.trim();
        const exact = props.options.find(
            (a) => normaliser(a.code) === normaliser(saisie),
        );
        if (exact) {
            choisir(exact);
        }
    } else if (event.key === 'Escape') {
        isOpen.value = false;
        query.value = '';
    }
}
</script>

<template>
    <div ref="rootEl" class="relative">
        <Input
            :id="id"
            role="combobox"
            autocomplete="off"
            aria-autocomplete="list"
            :aria-expanded="isOpen"
            :aria-controls="`${id}-listbox`"
            :value="valeurAffichee"
            :placeholder="placeholder"
            :class="['pr-14 text-sm', inputClass]"
            @focus="ouvrir"
            @blur="fermer"
            @input="onInput"
            @keydown="onKeydown"
        />

        <div class="absolute right-1.5 top-1/2 flex -translate-y-1/2 items-center gap-0.5">
            <button
                v-if="modelValue && !isOpen"
                type="button"
                class="rounded-full p-0.5 text-gray-400 hover:text-gray-600"
                title="Effacer l’agence"
                @mousedown.prevent
                @click="effacer"
            >
                <X class="size-3.5" />
            </button>
            <ChevronDown class="pointer-events-none size-3.5 text-gray-400" />
        </div>

        <Teleport to="body">
            <ul
                v-if="isOpen"
                :id="`${id}-listbox`"
                role="listbox"
                class="max-h-56 overflow-auto rounded-md border border-slate-200 bg-white py-1 text-sm shadow-lg dark:border-slate-700 dark:bg-card"
                :style="panelStyle"
            >
                <li v-if="resultats.length === 0" class="px-3 py-2 text-muted-foreground">
                    Aucune agence trouvée
                </li>
                <li
                    v-for="(a, i) in resultats"
                    :id="`${id}-option-${i}`"
                    :key="a.id"
                    role="option"
                    :aria-selected="i === highlighted"
                    class="cursor-pointer px-3 py-1.5"
                    :class="[
                        i === highlighted
                            ? 'bg-primary/10 text-primary'
                            : 'text-foreground hover:bg-muted/60',
                        a.code === modelValue ? 'font-medium' : '',
                    ]"
                    @mousedown.prevent
                    @mouseenter="highlighted = i"
                    @click="choisir(a)"
                >
                    <span class="font-mono text-xs">{{ a.code }}</span>
                    <span class="text-muted-foreground"> — {{ a.nom }}</span>
                </li>
                <li
                    v-if="tronque"
                    class="border-t border-border/80 px-3 py-1.5 text-xs text-muted-foreground"
                >
                    {{ resultatsComplets.length }} résultats — affinez la saisie.
                </li>
            </ul>
        </Teleport>
    </div>
</template>
