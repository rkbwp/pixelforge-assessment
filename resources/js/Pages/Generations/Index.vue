<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, usePage, usePoll } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import GenerateForm from '@/Components/GenerateForm.vue';
import Modal from '@/Components/Modal.vue';
import GenerationDetails from '@/Components/Generations/GenerationDetails.vue';
import GenerationImage from '@/Components/Generations/GenerationImage.vue';
import GenerationThumb from '@/Components/Generations/GenerationThumb.vue';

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
const latest = computed(() => generations.value[0] ?? null);
const earlier = computed(() => generations.value.slice(1));

// Poll only while something is still running.
const hasUnfinished = computed(() => generations.value.some((g) => !g.is_final));
const { start, stop } = usePoll(3000, { only: ['generations', 'balance'] }, { autoStart: false });
watch(hasUnfinished, (unfinished) => (unfinished ? start() : stop()), { immediate: true });

function buyCredits(dollars) {
    router.post(route('credits.store'), { dollars }, {
        preserveScroll: true,
        onSuccess: () => formRef.value?.loadQuote(),
    });
}

// Detail view. Keep the opened generation by id so polling keeps it current,
// and keep the last copy so the closing animation still has something to show.
const detailOpen = ref(false);
const detailId = ref(null);
const detailCopy = ref(null);
const detail = computed(() => generations.value.find((g) => g.id === detailId.value) ?? detailCopy.value);

function openDetail(generation) {
    detailId.value = generation.id;
    detailCopy.value = generation;
    detailOpen.value = true;
}

function reuse(generation) {
    detailOpen.value = false;
    formRef.value?.fill(generation);
}
</script>

<template>
    <Head title="Generate" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Generate images</h2>
        </template>

        <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
            <div class="lg:grid lg:grid-cols-[22rem_minmax(0,1fr)] lg:items-start lg:gap-8">
                <aside
                    class="space-y-4 lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto lg:p-1"
                    aria-label="Image settings"
                >
                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <div class="flex items-baseline justify-between">
                            <span class="text-sm text-gray-500">Balance</span>
                            <strong class="text-lg tabular-nums" :title="'$' + balance.exact">{{ balance.label }}</strong>
                        </div>
                        <div class="mt-3 flex items-center gap-2 text-sm">
                            <span class="text-gray-400">Add</span>
                            <button
                                v-for="dollars in creditPacks"
                                :key="dollars"
                                type="button"
                                class="flex-1 rounded-md border border-indigo-200 py-1 text-indigo-700 hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                @click="buyCredits(dollars)"
                            >
                                ${{ dollars }}
                            </button>
                        </div>
                    </div>

                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <GenerateForm
                            ref="formRef"
                            :sizes="sizes"
                            :qualities="qualities"
                            @buy-credits="buyCredits(creditPacks[0])"
                        />
                    </div>

                    <p class="px-1 text-xs text-gray-500">
                        Prices are Pixelforge's token cost plus 25%. Credits are US dollars. Prices often fall below a
                        cent, so we show four decimals; hover a price to see it exactly.
                    </p>
                </aside>

                <section class="mt-8 space-y-8 lg:mt-0" aria-label="Your images">
                    <div v-if="page.props.flash.status" class="rounded-md bg-green-50 p-3 text-sm text-green-800" role="status">
                        {{ page.props.flash.status }}
                    </div>

                    <div>
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Latest</h3>

                        <div
                            v-if="!latest"
                            class="flex h-72 items-center justify-center rounded-lg border-2 border-dashed border-gray-300 p-8 text-center text-sm text-gray-500 lg:h-[28rem]"
                        >
                            <p>
                                No images yet.<br />
                                Write a prompt and press Generate. Your image shows here while it's being made.
                            </p>
                        </div>

                        <article
                            v-else
                            class="overflow-hidden rounded-lg bg-white shadow-sm xl:grid xl:grid-cols-[minmax(0,1fr)_18rem]"
                        >
                            <div class="h-80 sm:h-[28rem] lg:h-[min(70vh,36rem)]">
                                <GenerationImage :generation="latest" />
                            </div>
                            <div class="border-t p-4 xl:border-l xl:border-t-0">
                                <GenerationDetails :generation="latest" @reuse="reuse" />
                            </div>
                        </article>
                    </div>

                    <div v-if="earlier.length">
                        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Earlier</h3>
                        <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 xl:grid-cols-4">
                            <GenerationThumb
                                v-for="generation in earlier"
                                :key="generation.id"
                                :generation="generation"
                                :active="detailOpen && detailId === generation.id"
                                @open="openDetail"
                            />
                        </div>
                    </div>
                </section>
            </div>
        </div>

        <Modal :show="detailOpen" max-width="4xl" @close="detailOpen = false">
            <div v-if="detail" class="md:grid md:grid-cols-[minmax(0,1fr)_18rem]">
                <div class="h-72 sm:h-[28rem] md:h-[32rem]">
                    <GenerationImage :generation="detail" />
                </div>
                <div class="relative border-t p-4 pt-10 md:border-l md:border-t-0">
                    <button
                        type="button"
                        class="absolute right-3 top-3 rounded p-1 text-gray-400 hover:text-gray-700 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                        aria-label="Close"
                        @click="detailOpen = false"
                    >
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                            <path
                                d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"
                            />
                        </svg>
                    </button>
                    <GenerationDetails :generation="detail" @reuse="reuse" />
                </div>
            </div>
        </Modal>
    </AuthenticatedLayout>
</template>
