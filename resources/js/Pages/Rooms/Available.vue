<script setup>
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PublicLayout from '@/Layouts/PublicLayout.vue';

defineOptions({
    layout: PublicLayout,
});

const props = defineProps({
    data: {
        type: Array,
        default: () => [],
    },
    cluster: {
        type: Array,
        default: () => [],
    },
    filters: {
        type: Object,
        default: () => ({}),
    }
});

const searchQuery = ref(props.filters?.search || '');
const selectedCluster = ref(props.filters?.cluster_id || '');
const selectedGender = ref(props.filters?.gender || '');
const loading = ref(false);

const applyFilters = () => {
    const params = {
        search: searchQuery.value,
        cluster_id: selectedCluster.value,
        gender: selectedGender.value,
    };

    router.get(route('rooms.public.available'), params, {
        preserveState: true,
        preserveScroll: true,
        only: ['data'],
        onStart: () => loading.value = true,
        onFinish: () => loading.value = false,
    });
};

let searchTimeout = null;
const onSearchInput = () => {
    if (searchTimeout) clearTimeout(searchTimeout);
    searchTimeout = setTimeout(applyFilters, 500);
};
</script>

<template>

    <Head title="Kamar Kosong - KosMates" />

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-12">
        <!-- Page Header -->
        <div class="mb-8">
            <h1 class="text-3xl md:text-4xl font-bold text-gray-900 dark:text-white mb-2 tracking-tight">Kamar Kosong
            </h1>
            <p class="text-gray-600 dark:text-gray-400">Daftar kamar yang tersedia untuk disewa saat ini,
                dikelompokkan per kos</p>
        </div>

        <!-- Search and Filters -->
        <div class="flex flex-col md:flex-row gap-4 mb-10">
            <input v-model="searchQuery" @input="onSearchInput" type="text"
                placeholder="Cari nama atau alamat kos..."
                class="flex-1 px-4 py-2.5 border border-gray-200 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-900 text-gray-900 dark:text-white placeholder-gray-500 dark:placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 text-sm" />

            <select v-model="selectedCluster" @change="applyFilters"
                class="px-4 py-2.5 border border-gray-200 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 text-sm">
                <option value="">Semua Cluster</option>
                <option v-for="c in cluster" :key="c.id" :value="c.id">{{ c.name }}</option>
            </select>

            <select v-model="selectedGender" @change="applyFilters"
                class="px-4 py-2.5 border border-gray-200 dark:border-gray-700 rounded-xl bg-white dark:bg-gray-900 text-gray-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-primary-500/20 focus:border-primary-500 text-sm">
                <option value="">Semua Gender</option>
                <option value="L">Putra</option>
                <option value="P">Putri</option>
                <option value="C">Campur</option>
            </select>
        </div>

        <!-- Grouped List -->
        <div v-if="data.length > 0" class="space-y-8">
            <div v-for="kos in data" :key="kos.id" class="border-b border-gray-200 dark:border-gray-700 pb-6">
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">
                    {{ kos.name }}
                    <span v-if="kos.cluster" class="text-sm font-normal text-gray-500">· {{ kos.cluster }}</span>
                </h2>
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-3">{{ kos.address }}</p>

                <ul class="flex flex-wrap gap-x-6 gap-y-1.5 text-sm text-gray-700 dark:text-gray-300">
                    <li v-for="room in kos.rooms" :key="room.id">
                        {{ room.name }}<span v-if="room.number"> (No. {{ room.number }})</span>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Empty State -->
        <div v-else class="text-center py-20 text-gray-500 dark:text-gray-400">
            Tidak ada kamar kosong ditemukan.
        </div>
    </div>
</template>
