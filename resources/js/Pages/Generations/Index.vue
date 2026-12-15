<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import GenerateForm from '@/Components/GenerateForm.vue';
import GenerationCard from '@/Components/GenerationCard.vue';

const props = defineProps({
    generations: Object,
    balance: Object,
    sizes: Array,
    qualities: Array,
    creditPacks: Array,
});

const page = usePage();
const formRef = ref(null);
const generations = computed(() => props.generations.data);

// Live status: while anything is unfinished, reload just the list and the balance every 3 seconds.
const hasUnfinished = computed(() => generations.value.some((g) => !g.is_final));
const { start, stop } = usePoll(3000, { only: ['generations', 'balance'] }, { autoStart: false });
watch(hasUnfinished, (unfinished) => (unfinished ? start() : stop()), { immediate: true });

function buyCredits(dollars) {
    router.post(route('credits.store'), { dollars }, {
        preserveScroll: true,
        onSuccess: () => formRef.value?.loadQuote(),
    });
}
</script>

<template>
    <Head title="Generate" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-wrap items-center justify-between gap-4">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Generate images</h2>
                <div class="flex items-center gap-3 text-sm">
                    <span>
                        Balance:
                        <strong :title="'$' + balance.exact">{{ balance.label }}</strong>
                    </span>
                    <span class="text-gray-400">Buy credits:</span>
                    <button
                        v-for="dollars in creditPacks"
                        :key="dollars"
                        type="button"
                        class="rounded-md border border-indigo-200 px-2 py-1 text-indigo-700 hover:bg-indigo-50"
                        @click="buyCredits(dollars)"
                    >
                        +${{ dollars }}
                    </button>
                </div>
            </div>
        </template>

        <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
            <div v-if="page.props.flash.status" class="rounded-md bg-green-50 p-3 text-sm text-green-800">
                {{ page.props.flash.status }}
            </div>

            <section class="rounded-lg bg-white p-6 shadow-sm">
                <GenerateForm ref="formRef" :sizes="sizes" :qualities="qualities" />
                <p class="mt-4 text-xs text-gray-500">
                    Prices are Pixelforge's token cost plus 25%. Credits are US dollars. Prices often fall below a cent,
                    so we show four decimals; hover a price to see it exactly.
                </p>
            </section>

            <section>
                <h3 class="mb-4 text-lg font-semibold text-gray-800">Your generations</h3>
                <p v-if="!generations.length" class="text-sm text-gray-500">Nothing yet. Your images will appear here.</p>
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    <GenerationCard
                        v-for="generation in generations"
                        :key="generation.id"
                        :generation="generation"
                        @retry="formRef.fill($event)"
                    />
                </div>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
