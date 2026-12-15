<script setup>
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
    days: Number,
    perDay: Array,
    perUser: Array,
    perDayAndUser: Array,
    total: Object,
    pixelforgeTotal: Object,
    usageError: String,
});

function changeRange(event) {
    router.get(route('admin.report'), { days: event.target.value }, { preserveScroll: true });
}
</script>

<template>
    <Head title="Admin report" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Admin report</h2>
                <select :value="days" class="rounded-md border-gray-300 text-sm" @change="changeRange">
                    <option :value="7">Last 7 days</option>
                    <option :value="30">Last 30 days</option>
                    <option :value="92">Last 92 days</option>
                </select>
            </div>
        </template>

        <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
            <p class="text-sm text-gray-600">
                Days are UTC and follow when a generation finished, the same way Pixelforge's usage report counts them.
                Hover any amount to see it exactly.
            </p>
            <p v-if="usageError" class="rounded-md bg-yellow-50 p-3 text-sm text-yellow-800">{{ usageError }}</p>

            <div class="grid gap-4 sm:grid-cols-4">
                <div class="rounded-lg bg-white p-4 shadow-sm">
                    <p class="text-xs text-gray-500">Charged to users</p>
                    <p class="text-xl font-semibold" :title="'$' + total.charged.exact">{{ total.charged.label }}</p>
                </div>
                <div class="rounded-lg bg-white p-4 shadow-sm">
                    <p class="text-xs text-gray-500">Pixelforge cost (our records)</p>
                    <p class="text-xl font-semibold" :title="'$' + total.cost.exact">{{ total.cost.label }}</p>
                </div>
                <div class="rounded-lg bg-white p-4 shadow-sm">
                    <p class="text-xs text-gray-500">Pixelforge cost (their usage report)</p>
                    <p class="text-xl font-semibold" :title="pixelforgeTotal ? '$' + pixelforgeTotal.exact : ''">
                        {{ pixelforgeTotal ? pixelforgeTotal.label : 'n/a' }}
                    </p>
                </div>
                <div class="rounded-lg bg-white p-4 shadow-sm">
                    <p class="text-xs text-gray-500">Profit</p>
                    <p class="text-xl font-semibold" :title="'$' + total.profit.exact">{{ total.profit.label }}</p>
                </div>
            </div>

            <section class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <h3 class="p-4 font-semibold">By day</h3>
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-2">Date</th>
                            <th class="px-4 py-2 text-right">Images</th>
                            <th class="px-4 py-2 text-right">Charged</th>
                            <th class="px-4 py-2 text-right">Provider cost</th>
                            <th class="px-4 py-2 text-right">Pixelforge says</th>
                            <th class="px-4 py-2 text-right">Profit</th>
                            <th class="px-4 py-2">Matches Pixelforge</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in perDay" :key="row.date" class="border-t">
                            <td class="px-4 py-2">{{ row.date }}</td>
                            <td class="px-4 py-2 text-right">{{ row.generations }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.charged.exact">{{ row.charged.label }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.cost.exact">{{ row.cost.label }}</td>
                            <td class="px-4 py-2 text-right" :title="row.pixelforge_cost ? '$' + row.pixelforge_cost.exact : ''">
                                {{ row.pixelforge_cost ? row.pixelforge_cost.label : 'n/a' }}
                            </td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.profit.exact">{{ row.profit.label }}</td>
                            <td class="px-4 py-2">
                                <span v-if="row.matches === true" class="text-green-700">Yes, exactly</span>
                                <span v-else-if="row.matches === false" class="font-medium text-red-700">No</span>
                                <span v-else class="text-gray-400">n/a</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <h3 class="p-4 font-semibold">By user</h3>
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-2">User</th>
                            <th class="px-4 py-2 text-right">Images</th>
                            <th class="px-4 py-2 text-right">Charged</th>
                            <th class="px-4 py-2 text-right">Provider cost</th>
                            <th class="px-4 py-2 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in perUser" :key="row.user.email" class="border-t">
                            <td class="px-4 py-2">{{ row.user.name }} <span class="text-gray-400">{{ row.user.email }}</span></td>
                            <td class="px-4 py-2 text-right">{{ row.generations }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.charged.exact">{{ row.charged.label }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.cost.exact">{{ row.cost.label }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.profit.exact">{{ row.profit.label }}</td>
                        </tr>
                        <tr v-if="!perUser.length"><td colspan="5" class="px-4 py-4 text-gray-500">No finished images in this range.</td></tr>
                    </tbody>
                </table>
            </section>

            <section class="overflow-x-auto rounded-lg bg-white shadow-sm">
                <h3 class="p-4 font-semibold">By day and user</h3>
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-4 py-2">Date</th>
                            <th class="px-4 py-2">User</th>
                            <th class="px-4 py-2 text-right">Images</th>
                            <th class="px-4 py-2 text-right">Charged</th>
                            <th class="px-4 py-2 text-right">Provider cost</th>
                            <th class="px-4 py-2 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in perDayAndUser" :key="row.date + row.user.email" class="border-t">
                            <td class="px-4 py-2">{{ row.date }}</td>
                            <td class="px-4 py-2">{{ row.user.email }}</td>
                            <td class="px-4 py-2 text-right">{{ row.generations }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.charged.exact">{{ row.charged.label }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.cost.exact">{{ row.cost.label }}</td>
                            <td class="px-4 py-2 text-right" :title="'$' + row.profit.exact">{{ row.profit.label }}</td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
    </AuthenticatedLayout>
</template>
