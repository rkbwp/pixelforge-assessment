<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

const props = defineProps({
    sizes: Array,
    qualities: Array,
});

const emit = defineEmits(['buy-credits']);

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [],
});

const promptInput = ref(null);
const quote = ref(null);
const quoteError = ref(null);
const quoteLoading = ref(false);
let quoteTimer = null;
let quoteRequest = 0;

const referenceCount = computed(
    () => form.reference_images.filter((url) => url.trim() !== '').length,
);

function xsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

async function loadQuote() {
    const requestId = ++quoteRequest;
    quoteLoading.value = true;

    try {
        const response = await fetch(route('generations.estimate'), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': xsrfToken(),
            },
            body: JSON.stringify({
                prompt: form.prompt,
                size: form.size,
                quality: form.quality,
                reference_images: referenceCount.value,
            }),
        });
        if (requestId !== quoteRequest) return; // a newer request has been sent
        if (!response.ok) throw new Error((await response.json()).message);
        quote.value = await response.json();
        quoteError.value = null;
    } catch (error) {
        if (requestId !== quoteRequest) return;
        quote.value = null;
        quoteError.value = error.message || 'Prices are unavailable right now.';
    } finally {
        if (requestId === quoteRequest) quoteLoading.value = false;
    }
}

watch(
    () => [form.prompt, form.size, form.quality, referenceCount.value],
    () => {
        clearTimeout(quoteTimer);
        quoteTimer = setTimeout(loadQuote, 250);
    },
    { immediate: true },
);

function addReference() {
    if (form.reference_images.length < 4) form.reference_images.push('');
}

function removeReference(index) {
    form.reference_images.splice(index, 1);
}

const canSubmit = computed(
    () => !form.processing && form.prompt.trim() !== '' && !(quote.value && !quote.value.affordable),
);

function submit() {
    if (!canSubmit.value) return;
    form.post(route('generations.store'), {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('prompt');
            loadQuote(); // affordability depends on the new balance
        },
    });
}

function fill(generation) {
    form.prompt = generation.prompt;
    form.size = generation.size;
    form.quality = generation.quality;
    form.reference_images = [...generation.reference_images];
    window.scrollTo({ top: 0, behavior: 'smooth' });
    promptInput.value?.focus({ preventScroll: true });
}

defineExpose({ fill, loadQuote });
</script>

<template>
    <form class="space-y-5" @submit.prevent="submit">
        <div>
            <label for="prompt" class="block text-sm font-medium text-gray-700">Prompt</label>
            <textarea
                id="prompt"
                ref="promptInput"
                v-model="form.prompt"
                rows="4"
                maxlength="4000"
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                placeholder="A lighthouse on a cliff at dawn, oil painting"
                aria-describedby="prompt-help"
                @keydown.meta.enter.prevent="submit"
                @keydown.ctrl.enter.prevent="submit"
            />
            <div id="prompt-help" class="mt-1 flex justify-between gap-2 text-xs text-gray-500">
                <span>Ctrl/⌘ + Enter to generate</span>
                <span class="tabular-nums">{{ form.prompt.length }} / 4000</span>
            </div>
            <p class="mt-1 text-xs text-gray-400">
                Test keywords: [fail], [slow], [duplicate], [overloaded], [blocked]
            </p>
            <InputError :message="form.errors.prompt" />
        </div>

        <div class="space-y-4">
            <div>
                <label for="size" class="block text-sm font-medium text-gray-700">Size</label>
                <select
                    id="size"
                    v-model="form.size"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
                >
                    <option v-for="size in props.sizes" :key="size" :value="size">{{ size }}</option>
                </select>
                <InputError :message="form.errors.size" />
            </div>
            <fieldset>
                <legend class="block text-sm font-medium text-gray-700">Quality</legend>
                <div class="mt-1 grid grid-flow-col auto-cols-fr overflow-hidden rounded-md border border-gray-300">
                    <label
                        v-for="quality in props.qualities"
                        :key="quality"
                        class="cursor-pointer border-l border-gray-300 px-2 py-2 text-center text-sm capitalize first:border-l-0 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-inset has-[:focus-visible]:ring-indigo-500"
                        :class="form.quality === quality ? 'bg-indigo-600 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'"
                    >
                        <input v-model="form.quality" type="radio" name="quality" :value="quality" class="sr-only" />
                        {{ quality }}
                    </label>
                </div>
                <InputError :message="form.errors.quality" />
            </fieldset>
        </div>

        <div>
            <span class="block text-sm font-medium text-gray-700">
                Reference images <span class="font-normal text-gray-400">(optional, up to 4)</span>
            </span>
            <div v-for="(url, index) in form.reference_images" :key="index" class="mt-2 flex gap-2">
                <input
                    v-model="form.reference_images[index]"
                    type="url"
                    placeholder="https://example.com/style.png"
                    :aria-label="`Reference image ${index + 1} URL`"
                    class="block w-full rounded-md border-gray-300 text-sm shadow-sm"
                />
                <button
                    type="button"
                    class="text-sm text-gray-500 hover:text-red-600"
                    :aria-label="`Remove reference image ${index + 1}`"
                    @click="removeReference(index)"
                >
                    Remove
                </button>
            </div>
            <button
                v-if="form.reference_images.length < 4"
                type="button"
                class="mt-2 text-sm text-indigo-600 hover:text-indigo-800"
                @click="addReference"
            >
                + Add a reference image URL
            </button>
            <InputError :message="form.errors.reference_images" />
            <InputError
                v-for="(url, index) in form.reference_images"
                :key="'err' + index"
                :message="form.errors[`reference_images.${index}`]"
            />
        </div>

        <div class="space-y-3 rounded-md bg-gray-50 p-4">
            <div class="text-sm transition-opacity" :class="{ 'opacity-60': quoteLoading && quote }" aria-live="polite">
                <template v-if="quote">
                    <p>
                        Estimated cost:
                        <span class="font-semibold" :title="'$' + quote.estimate.exact">{{ quote.estimate.label }}</span>
                    </p>
                    <p class="text-gray-500">
                        Never more than <span :title="'$' + quote.max.exact">{{ quote.max.label }}</span>.
                        We hold that much until the image is done, then charge the real cost.
                        Failed images are free.
                    </p>
                    <p v-if="!quote.affordable" class="mt-1 font-medium text-red-600">
                        Your balance is too low for this image.
                        <button type="button" class="underline hover:text-red-800" @click="emit('buy-credits')">
                            Buy $5 of credits
                        </button>
                    </p>
                </template>
                <p v-else-if="quoteError" class="text-red-600">{{ quoteError }}</p>
                <p v-else class="text-gray-500">Working out the price…</p>
            </div>
            <PrimaryButton
                :disabled="!canSubmit"
                class="w-full justify-center py-3 disabled:cursor-not-allowed disabled:opacity-50"
            >
                {{ form.processing ? 'Sending…' : 'Generate' }}
            </PrimaryButton>
        </div>
        <InputError :message="form.errors.balance" />
    </form>
</template>
