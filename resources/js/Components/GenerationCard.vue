<script setup>
import { computed } from 'vue';

const props = defineProps({ generation: Object });
defineEmits(['retry']);

const statusStyles = {
    pending: 'bg-gray-100 text-gray-700',
    queued: 'bg-yellow-100 text-yellow-800',
    processing: 'bg-blue-100 text-blue-800',
    succeeded: 'bg-green-100 text-green-800',
    failed: 'bg-red-100 text-red-800',
};

const statusLabel = computed(() =>
    props.generation.status === 'pending' ? 'sending' : props.generation.status,
);

const createdAt = computed(() => new Date(props.generation.created_at).toLocaleString());
</script>

<template>
    <div class="overflow-hidden rounded-lg border bg-white shadow-sm">
        <div class="flex aspect-square items-center justify-center bg-gray-50">
            <img
                v-if="generation.image_url"
                :src="generation.image_url"
                :alt="generation.prompt"
                class="h-full w-full object-contain"
                loading="lazy"
            />
            <p v-else-if="generation.image_expired" class="p-4 text-center text-sm text-gray-500">
                The image link from Pixelforge has expired (links last 24 hours).
            </p>
            <p v-else-if="generation.status === 'failed'" class="p-4 text-center text-sm text-red-600">
                No image
            </p>
            <div v-else class="flex flex-col items-center gap-2 text-sm text-gray-500">
                <span class="h-6 w-6 animate-spin rounded-full border-2 border-gray-300 border-t-indigo-600" />
                <span>{{ generation.status === 'processing' ? 'Drawing…' : 'Waiting in line…' }}</span>
            </div>
        </div>

        <div class="space-y-2 p-4 text-sm">
            <div class="flex items-center justify-between">
                <span class="rounded-full px-2 py-0.5 text-xs font-medium capitalize" :class="statusStyles[generation.status]">
                    {{ statusLabel }}
                </span>
                <span class="text-xs text-gray-400">{{ createdAt }}</span>
            </div>

            <p class="line-clamp-3 text-gray-800" :title="generation.prompt">{{ generation.prompt }}</p>
            <p class="text-xs text-gray-500">
                {{ generation.size }} · {{ generation.quality }}
                <span v-if="generation.reference_images.length">
                    · {{ generation.reference_images.length }} reference image(s)
                </span>
            </p>

            <dl class="grid grid-cols-2 gap-1 text-xs">
                <dt class="text-gray-500">Estimated</dt>
                <dd class="text-right" :title="'$' + generation.estimated_price.exact">
                    {{ generation.estimated_price.label }}
                </dd>
                <dt class="text-gray-500">Charged</dt>
                <dd class="text-right font-semibold" :title="generation.price ? '$' + generation.price.exact : ''">
                    <template v-if="generation.price">{{ generation.price.label }}</template>
                    <span v-else class="font-normal text-gray-400">not yet (up to {{ generation.max_price.label }} held)</span>
                </dd>
            </dl>

            <p v-if="generation.notice" class="rounded bg-yellow-50 p-2 text-xs text-yellow-800">{{ generation.notice }}</p>
            <div v-if="generation.error" class="rounded bg-red-50 p-2 text-xs text-red-700">
                {{ generation.error }}
                <button type="button" class="ml-1 font-medium underline" @click="$emit('retry', generation)">Try again</button>
            </div>
        </div>
    </div>
</template>
