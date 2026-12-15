<script setup>
import { useElapsed } from './useElapsed';
import { progressText } from './status';

const props = defineProps({
    generation: Object,
    // Thumbnails sit inside a button, so they must not hold a link of their own.
    linked: { type: Boolean, default: true },
    compact: { type: Boolean, default: false },
});

const elapsed = useElapsed(() => props.generation);
</script>

<template>
    <div class="flex h-full w-full items-center justify-center bg-gray-100">
        <template v-if="generation.image_url">
            <a
                v-if="linked"
                :href="generation.image_url"
                target="_blank"
                rel="noopener"
                class="flex h-full w-full items-center justify-center"
                title="Open full size in a new tab"
            >
                <img :src="generation.image_url" :alt="generation.prompt" class="max-h-full max-w-full object-contain" />
            </a>
            <img
                v-else
                :src="generation.image_url"
                :alt="generation.prompt"
                class="h-full w-full object-cover"
                loading="lazy"
            />
        </template>

        <p v-else-if="generation.image_expired" class="p-3 text-center text-gray-500" :class="compact ? 'text-xs' : 'text-sm'">
            <template v-if="compact">Link expired</template>
            <template v-else>The image link from Pixelforge has expired. Links last 24 hours.</template>
        </p>

        <p v-else-if="generation.status === 'failed'" class="p-3 text-center text-gray-500" :class="compact ? 'text-xs' : 'text-sm'">
            <template v-if="compact">No image</template>
            <template v-else>No image was made, and you weren't charged.</template>
        </p>

        <div v-else class="flex flex-col items-center gap-2 text-gray-500" :class="compact ? 'text-xs' : 'text-sm'">
            <span
                class="animate-spin rounded-full border-2 border-gray-300 border-t-indigo-600"
                :class="compact ? 'h-5 w-5' : 'h-8 w-8'"
                aria-hidden="true"
            />
            <!-- Only the step is announced; the ticking timer would be read out every second. -->
            <span v-if="!compact" role="status">{{ progressText[generation.status] }}</span>
            <span class="tabular-nums text-gray-400" aria-hidden="true">{{ elapsed }}</span>
        </div>
    </div>
</template>
