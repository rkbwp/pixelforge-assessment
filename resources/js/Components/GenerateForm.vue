<script setup>
import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import InputError from '@/Components/InputError.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';

const props = defineProps({
    sizes: Array,
    qualities: Array,
});

const form = useForm({
    prompt: '',
    size: '1024x1024',
    quality: 'medium',
    reference_images: [],
});

const quote = ref(null);
const quoteError = ref(null);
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

function submit() {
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
}

defineExpose({ fill, loadQuote });
</script>

<template>
    <form class="space-y-5" @submit.prevent="submit">
        <div>
            <label for="prompt" class="block text-sm font-medium text-gray-700">Prompt</label>
            <textarea
                id="prompt"
                v-model="form.prompt"
                rows="3"
                maxlength="4000"
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                placeholder="A lighthouse on a cliff at dawn, oil painting"
            />
            <div class="mt-1 flex justify-between text-xs text-gray-500">
                <span>Test keywords: [fail], [slow], [duplicate], [overloaded], [blocked]</span>
                <span>{{ form.prompt.length }} / 4000</span>
            </div>
            <InputError :message="form.errors.prompt" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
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
            <div>
                <span class="block text-sm font-medium text-gray-700">Quality</span>
                <div class="mt-2 flex gap-4">
                    <label v-for="quality in props.qualities" :key="quality" class="flex items-center gap-1 text-sm capitalize">
                        <input v-model="form.quality" type="radio" :value="quality" class="text-indigo-600" />
                        {{ quality }}
                    </label>
                </div>
                <InputError :message="form.errors.quality" />
            </div>
        </div>

        <div>
            <span class="block text-sm font-medium text-gray-700">Reference images (optional, up to 4)</span>
            <div v-for="(url, index) in form.reference_images" :key="index" class="mt-2 flex gap-2">
                <input
                    v-model="form.reference_images[index]"
                    type="url"
                    placeholder="https://example.com/style.png"
                    class="block w-full rounded-md border-gray-300 text-sm shadow-sm"
                />
                <button type="button" class="text-sm text-gray-500 hover:text-red-600" @click="removeReference(index)">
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

        <div class="flex flex-wrap items-center justify-between gap-4 rounded-md bg-gray-50 p-4">
            <div class="text-sm">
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
                        Your balance is too low for this image. Buy credits to continue.
                    </p>
                </template>
                <p v-else-if="quoteError" class="text-red-600">{{ quoteError }}</p>
                <p v-else class="text-gray-500">Working out the price…</p>
            </div>
            <PrimaryButton :disabled="form.processing || !form.prompt.trim() || (quote && !quote.affordable)">
                Generate
            </PrimaryButton>
        </div>
        <InputError :message="form.errors.balance" />
    </form>
</template>
