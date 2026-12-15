<script setup>
import { computed } from 'vue';
import { statusLabels, statusStyles } from './status';

const props = defineProps({ generation: Object });
defineEmits(['reuse']);

const createdAt = computed(() => new Date(props.generation.created_at).toLocaleString());
</script>

<template>
    <div class="space-y-3 text-sm">
        <div class="flex items-center justify-between gap-2">
            <span class="rounded-full px-2 py-0.5 text-xs font-medium" :class="statusStyles[generation.status]">
                {{ statusLabels[generation.status] }}
            </span>
            <span class="text-xs text-gray-400">{{ createdAt }}</span>
        </div>

        <p class="whitespace-pre-line break-words text-gray-800">{{ generation.prompt }}</p>

        <p class="text-xs text-gray-500">
            {{ generation.size }} · <span class="capitalize">{{ generation.quality }}</span>
            <span v-if="generation.reference_images.length">
                · {{ generation.reference_images.length }}
                {{ generation.reference_images.length === 1 ? 'reference image' : 'reference images' }}
            </span>
        </p>

        <dl class="grid grid-cols-2 gap-1 rounded-md bg-gray-50 p-3 text-xs tabular-nums">
            <dt class="text-gray-500">Estimated</dt>
            <dd class="text-right" :title="'$' + generation.estimated_price.exact">
                {{ generation.estimated_price.label }}
            </dd>
            <dt class="text-gray-500">Charged</dt>
            <dd class="text-right font-semibold" :title="generation.price ? '$' + generation.price.exact : ''">
                <template v-if="generation.price">{{ generation.price.label }}</template>
                <span v-else-if="generation.status === 'failed'" class="font-normal text-gray-500">Nothing</span>
                <span v-else class="font-normal text-gray-400">Not yet, up to {{ generation.max_price.label }} held</span>
            </dd>
        </dl>

        <p v-if="generation.notice" class="rounded bg-yellow-50 p-2 text-xs text-yellow-800">{{ generation.notice }}</p>
        <p v-if="generation.error" class="rounded bg-red-50 p-2 text-xs text-red-700">{{ generation.error }}</p>

        <div class="flex flex-wrap gap-3 pt-1">
            <button
                type="button"
                class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                @click="$emit('reuse', generation)"
            >
                {{ generation.status === 'failed' ? 'Try again' : 'Reuse these settings' }}
            </button>
            <a
                v-if="generation.image_url"
                :href="generation.image_url"
                target="_blank"
                rel="noopener"
                class="text-sm text-gray-600 hover:text-gray-900"
            >
                Open full size
            </a>
        </div>
    </div>
</template>
