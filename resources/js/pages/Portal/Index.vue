<script setup lang="ts">
import PortalLayout from '@/layouts/PortalLayout.vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import {
    ArrowRight,
    BookMarked,
    Building2,
    Calculator,
    CreditCard,
    FileSpreadsheet,
    FileText,
    FolderTree,
    GitCompare,
    LayoutGrid,
    MapPin,
    Package,
    Settings,
    Shield,
    Table2,
    Users,
    UserPlus,
    Wrench,
} from 'lucide-vue-next';
import type { Component } from 'vue';

type PortalModule = {
    key: string;
    label: string;
    description: string;
    accent: string;
    icon: string;
    entry_url: string;
};

type AdminLink = {
    label: string;
    href: string;
};

const props = defineProps<{
    modules: PortalModule[];
    adminLinks?: AdminLink[];
}>();

const page = usePage();
const authUser = computed(
    () =>
        (page.props.auth as { user?: { name?: string; fonction?: string | null } })?.user ?? null,
);
const userName = computed(() => authUser.value?.name ?? '');
const userFonction = computed(() => authUser.value?.fonction?.trim() ?? '');
const userInitials = computed(() =>
    userName.value
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((p) => p[0]?.toUpperCase() ?? '')
        .join(''),
);

const iconMap: Record<string, Component> = {
    'layout-grid': LayoutGrid,
    'file-text': FileText,
    calculator: Calculator,
    'table-2': Table2,
    layers: LayoutGrid,
    'credit-card': CreditCard,
    'file-spreadsheet': FileSpreadsheet,
    'git-compare': GitCompare,
    settings: Settings,
    'book-marked': BookMarked,
    package: Package,
};

/** Accents métier — on évite le violet, on reste dans la famille Cofina. */
const accentStyles: Record<string, { bar: string; icon: string; soft: string }> = {
    rose: {
        bar: 'bg-rose-600',
        icon: 'bg-rose-600 text-white',
        soft: 'group-hover:bg-rose-50/70 dark:group-hover:bg-rose-950/30',
    },
    emerald: {
        bar: 'bg-emerald-600',
        icon: 'bg-emerald-600 text-white',
        soft: 'group-hover:bg-emerald-50/70 dark:group-hover:bg-emerald-950/30',
    },
    amber: {
        bar: 'bg-amber-500',
        icon: 'bg-amber-500 text-white',
        soft: 'group-hover:bg-amber-50/70 dark:group-hover:bg-amber-950/30',
    },
    blue: {
        bar: 'bg-sky-600',
        icon: 'bg-sky-600 text-white',
        soft: 'group-hover:bg-sky-50/70 dark:group-hover:bg-sky-950/30',
    },
    // violet / indigo (historique) → rouge Cofina / ardoise
    violet: {
        bar: 'bg-primary',
        icon: 'bg-primary text-primary-foreground',
        soft: 'group-hover:bg-primary/[0.06]',
    },
    indigo: {
        bar: 'bg-slate-700',
        icon: 'bg-slate-700 text-white',
        soft: 'group-hover:bg-slate-50 dark:group-hover:bg-slate-900/40',
    },
    orange: {
        bar: 'bg-orange-500',
        icon: 'bg-orange-500 text-white',
        soft: 'group-hover:bg-orange-50/70 dark:group-hover:bg-orange-950/30',
    },
    cyan: {
        bar: 'bg-cyan-600',
        icon: 'bg-cyan-600 text-white',
        soft: 'group-hover:bg-cyan-50/70 dark:group-hover:bg-cyan-950/30',
    },
    teal: {
        bar: 'bg-teal-600',
        icon: 'bg-teal-600 text-white',
        soft: 'group-hover:bg-teal-50/70 dark:group-hover:bg-teal-950/30',
    },
    slate: {
        bar: 'bg-slate-500',
        icon: 'bg-slate-600 text-white',
        soft: 'group-hover:bg-slate-50 dark:group-hover:bg-slate-900/40',
    },
};

function styleFor(accent: string) {
    return accentStyles[accent] ?? accentStyles.slate;
}

function resolveIcon(name: string) {
    return iconMap[name] ?? LayoutGrid;
}

function adminIcon(label: string) {
    if (label.includes('Utilisateur')) return Users;
    if (label.includes('Rôle')) return Shield;
    if (label.includes('Département')) return Building2;
    if (label.includes('Agence')) return MapPin;
    if (label.includes('Article')) return Package;
    if (label.includes('Famille')) return FolderTree;
    if (label.includes('Apporteur')) return UserPlus;
    return Wrench;
}

const greeting = computed(() => {
    const h = new Date().getHours();
    if (h < 12) return 'Bonjour';
    if (h < 18) return 'Bon après-midi';
    return 'Bonsoir';
});
</script>

<template>
    <Head title="Espace de travail — COFI COMPTA" />

    <PortalLayout>
        <div class="relative flex min-h-full flex-col overflow-hidden">
            <!-- Atmosphère : dégradé Cofina + trame discrète -->
            <div
                class="pointer-events-none absolute inset-0 bg-gradient-to-b from-slate-50 via-slate-100/80 to-slate-50 dark:from-slate-950 dark:via-slate-900 dark:to-slate-950"
                aria-hidden="true"
            />
            <div
                class="pointer-events-none absolute -left-24 -top-24 size-[28rem] rounded-full bg-primary/15 blur-3xl dark:bg-primary/20"
                aria-hidden="true"
            />
            <div
                class="pointer-events-none absolute -right-16 top-10 size-[22rem] rounded-full bg-rose-400/10 blur-3xl dark:bg-rose-500/10"
                aria-hidden="true"
            />
            <div
                class="pointer-events-none absolute inset-0 opacity-[0.4] dark:opacity-[0.22]"
                style="
                    background-image: linear-gradient(
                            to right,
                            rgb(15 23 42 / 0.04) 1px,
                            transparent 1px
                        ),
                        linear-gradient(to bottom, rgb(15 23 42 / 0.04) 1px, transparent 1px);
                    background-size: 48px 48px;
                    mask-image: linear-gradient(180deg, black 0%, transparent 70%);
                "
                aria-hidden="true"
            />

            <div
                class="relative z-[1] mx-auto flex w-full max-w-[90rem] flex-1 flex-col gap-10 px-4 py-6 sm:px-6 sm:py-8 lg:gap-12 lg:px-10"
            >
                <!-- Hero : une composition, brand d’abord -->
                <header class="portal-hero flex flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
                    <div class="min-w-0 max-w-2xl space-y-3">
                        <p
                            class="text-[11px] font-semibold uppercase tracking-[0.28em] text-primary"
                        >
                            Cofina · Espace de travail
                        </p>
                        <h1
                            class="text-4xl font-bold tracking-tight text-foreground sm:text-5xl lg:text-[3.25rem] lg:leading-[1.05]"
                        >
                            COFI COMPTA
                        </h1>
                        <p class="max-w-xl text-base text-muted-foreground sm:text-lg">
                            Vos modules métier, au même endroit.
                        </p>
                    </div>

                    <div
                        v-if="userName"
                        class="portal-user flex shrink-0 items-center gap-3 self-start sm:self-end"
                    >
                        <span
                            class="flex size-11 items-center justify-center rounded-xl bg-primary text-sm font-bold text-primary-foreground"
                        >
                            {{ userInitials }}
                        </span>
                        <div class="min-w-0">
                            <p class="text-sm text-muted-foreground">
                                {{ greeting }}
                            </p>
                            <p class="truncate text-base font-semibold text-foreground">
                                {{ userName }}
                            </p>
                            <p
                                v-if="userFonction"
                                class="truncate text-xs text-muted-foreground"
                            >
                                {{ userFonction }}
                            </p>
                        </div>
                    </div>
                </header>

                <!-- Modules : une section, un rôle -->
                <section v-if="modules.length" class="flex flex-col gap-4">
                    <div class="flex flex-wrap items-end justify-between gap-2">
                        <h2 class="text-sm font-semibold tracking-wide text-foreground">
                            Modules
                            <span class="ml-1.5 font-normal text-muted-foreground">
                                ({{ modules.length }})
                            </span>
                        </h2>
                    </div>

                    <div
                        class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3"
                    >
                        <Link
                            v-for="(module, index) in modules"
                            :key="module.key"
                            :href="module.entry_url"
                            class="portal-module group relative flex min-h-[8.5rem] overflow-hidden rounded-2xl border border-slate-200/90 bg-white/90 transition duration-200 hover:-translate-y-0.5 hover:border-slate-300 hover:shadow-[0_12px_32px_-16px_rgb(15_23_42/0.28)] dark:border-slate-700 dark:bg-card/90 dark:hover:border-slate-600"
                            :class="styleFor(module.accent).soft"
                            :style="{ animationDelay: `${index * 45}ms` }"
                        >
                            <span
                                class="absolute inset-y-0 left-0 w-1 transition-all duration-200 group-hover:w-1.5"
                                :class="styleFor(module.accent).bar"
                                aria-hidden="true"
                            />
                            <div class="flex flex-1 items-start gap-4 p-5 pl-6">
                                <div
                                    class="flex size-11 shrink-0 items-center justify-center rounded-xl transition duration-200 group-hover:scale-105"
                                    :class="styleFor(module.accent).icon"
                                >
                                    <component
                                        :is="resolveIcon(module.icon)"
                                        class="size-5"
                                        stroke-width="2"
                                    />
                                </div>
                                <div class="min-w-0 flex-1 space-y-1.5">
                                    <div class="flex items-start justify-between gap-3">
                                        <h3
                                            class="text-base font-semibold leading-snug text-foreground"
                                        >
                                            {{ module.label }}
                                        </h3>
                                        <ArrowRight
                                            class="mt-0.5 size-4 shrink-0 text-slate-400 transition duration-200 group-hover:translate-x-1 group-hover:text-primary"
                                        />
                                    </div>
                                    <p class="text-sm leading-relaxed text-muted-foreground">
                                        {{ module.description }}
                                    </p>
                                </div>
                            </div>
                        </Link>
                    </div>
                </section>

                <section
                    v-else
                    class="flex flex-1 flex-col items-center justify-center rounded-2xl border border-dashed border-slate-300 bg-white/50 px-6 py-20 text-center dark:border-slate-600 dark:bg-card/40"
                >
                    <LayoutGrid class="mb-3 size-10 text-slate-300" />
                    <p class="font-medium text-foreground">Aucun module disponible</p>
                    <p class="mt-1 max-w-sm text-sm text-muted-foreground">
                        Votre profil ne donne accès à aucun module. Contactez l’administrateur.
                    </p>
                </section>

                <!-- Admin : secondaire, discret -->
                <section
                    v-if="adminLinks?.length"
                    class="mt-auto border-t border-slate-200/80 pt-8 dark:border-slate-700"
                >
                    <p class="mb-3 text-xs font-semibold uppercase tracking-[0.2em] text-muted-foreground">
                        Administration
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Link
                            v-for="link in adminLinks"
                            :key="link.href"
                            :href="link.href"
                            class="inline-flex items-center gap-2 rounded-xl border border-slate-200/90 bg-white/70 px-3.5 py-2 text-sm font-medium text-slate-700 transition hover:border-primary/35 hover:text-primary dark:border-slate-700 dark:bg-card/70 dark:text-slate-200"
                        >
                            <component
                                :is="adminIcon(link.label)"
                                class="size-3.5 shrink-0 text-primary"
                            />
                            {{ link.label }}
                        </Link>
                    </div>
                </section>
            </div>
        </div>
    </PortalLayout>
</template>

<style scoped>
.portal-hero {
    animation: portal-rise 0.55s ease-out both;
}

.portal-user {
    animation: portal-rise 0.55s ease-out 0.08s both;
}

.portal-module {
    animation: portal-rise 0.45s ease-out both;
}

@keyframes portal-rise {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .portal-hero,
    .portal-user,
    .portal-module {
        animation: none;
    }
}
</style>
