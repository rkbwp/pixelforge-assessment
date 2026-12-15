<script setup>
import GenerationImage from './GenerationImage.vue';
import { statusLabels, statusStyles } from './status';

defineProps({ generation: Object, active: Boolean });
defineEmits(['open']);
</script>

<template>
    <button
        type="button"
        class="group block w-full overflow-hidden rounded-lg border bg-white text-left shadow-sm transition hover:shadow-md focus:outline-none focus:ring-2 focus:ring-indigo-500"
        :class="{ 'ring-2 ring-indigo-500': active }"
        :aria-label="`Open details: ${generation.prompt}`"
        @click="$emit('open', generation)"
    >
        <div class="aspect-square">
            <GenerationImage :generation="generation" :linked="false" compact />
        </div>
        <div class="flex items-center gap-2 p-2">
            <span class="shrink-0 rounded-full px-1.5 py-0.5 text-[10px] font-medium" :class="statusStyles[generation.status]">
                {{ statusLabels[generation.status] }}
            </span>
            <span class="truncate text-xs text-gray-600">{{ generation.prompt }}</span>
        </div>
    </button>
</template>
