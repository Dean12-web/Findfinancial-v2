<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import {
    Plus,
    Search,
    RotateCw,
    ArrowUpDown,
    ArrowUp,
    ArrowDown,
    Trash2,
    Calendar,
    ReceiptText
} from 'lucide-vue-next';
import { useDebounceFn } from '@vueuse/core';
import Swal, { getSwalTheme, notifySuccess, notifyError } from '@/Utils/sweetalert';

const props = defineProps({
    expenses: {
        type: Object,
        default: () => ({ data: [], links: [] })
    },
    filters: {
        type: Object,
        default: () => ({
            keyword: '',
            start_date: '',
            end_date: '',
            sort_column: 'created_date',
            sort_direction: 'desc',
            per_page: 15
        })
    }
});

const page = usePage();

const search = ref(props.filters.keyword || '');
const startDate = ref(props.filters.start_date || '');
const endDate = ref(props.filters.end_date || '');
const perPage = ref(Number(props.filters.per_page || 15));
const sortColumn = ref(props.filters.sort_column || 'created_date');
const sortDirection = ref(props.filters.sort_direction || 'desc');

const hasActiveFilters = computed(() => {
    return Boolean(search.value || startDate.value || endDate.value);
});

const escapeHtml = (str) => String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');

const formatRupiah = (val) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0
    }).format(val || 0);
};

const formatDate = (val) => {
    if (!val) return '-';
    return String(val).substring(0, 10);
};

const parseTags = (tags) => {
    if (!tags) return [];
    return String(tags)
        .split(',')
        .map((tag) => tag.trim())
        .filter(Boolean);
};

const fetchExpenses = () => {
    router.get(route('expenses'), {
        keyword: search.value || undefined,
        start_date: startDate.value || undefined,
        end_date: endDate.value || undefined,
        sort_column: sortColumn.value,
        sort_direction: sortDirection.value,
        per_page: perPage.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const applyFilter = useDebounceFn(fetchExpenses, 350);

const toggleSort = (column) => {
    if (sortColumn.value === column) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc';
    } else {
        sortColumn.value = column;
        sortDirection.value = 'desc';
    }
    fetchExpenses();
};

const resetFilters = () => {
    search.value = '';
    startDate.value = '';
    endDate.value = '';
    perPage.value = 15;
    sortColumn.value = 'created_date';
    sortDirection.value = 'desc';
    fetchExpenses();
};

const confirmDelete = async (item) => {
    const theme = getSwalTheme();
    const result = await Swal.fire({
        title: 'Hapus Biaya Operasional?',
        html: `Transaksi <strong style="color: #ff5500;">${escapeHtml(item.order_id)}</strong> sebesar <strong>${formatRupiah(item.total_amount)}</strong> akan dihapus dan saldo sumber dana akan disinkronkan ulang.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#e11d48',
        cancelButtonColor: theme.cancelButtonColor,
        background: theme.background,
        color: theme.color,
        reverseButtons: true,
    });

    if (!result.isConfirmed) return;

    router.delete(route('expenses.destroy', item.order_id), {
        preserveScroll: true,
        onError: () => {
            notifyError('Gagal menghapus data pengeluaran.');
        }
    });
};

watch(search, () => applyFilter());
watch([startDate, endDate, perPage], () => fetchExpenses());

watch(
    () => page.props.flash?.success,
    (msg) => {
        if (msg) notifySuccess(msg);
    },
    { immediate: true }
);
</script>

<template>

    <Head title="Biaya Operasional" />
    <AdminLayout>
        <div class="p-3 sm:p-4 md:p-6 space-y-4 sm:space-y-6 max-w-[1720px] mx-auto w-full">
            <!-- Header Halaman Biaya Operasional -->
            <div
                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-2 border-b border-slate-200 dark:border-[#232731]">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                            Biaya Operasional
                        </h1>

                    </div>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                        Catat dan pantau seluruh transaksi pengeluaran operasional beserta sumber dana pembayarannya.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <Link :href="route('expenses.new')"
                        class="h-9 px-3.5 bg-[#ff5500] hover:bg-[#ea4e00] text-white rounded-lg flex items-center gap-2 text-xs font-semibold shadow-xs transition-colors cursor-pointer">
                        <Plus class="w-4 h-4" />
                        <span>Biaya Pengeluaran</span>
                    </Link>
                </div>
            </div>

            <!-- Search Bar & Filters Section -->
            <section
                class="p-3 sm:p-4 rounded-xl bg-white dark:bg-[#16191f] border border-slate-200 dark:border-[#232731] shadow-xs flex flex-col xl:flex-row items-stretch xl:items-center justify-between gap-3">
                <div class="relative flex-1 min-w-[240px]">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input v-model="search" type="text" aria-label="Cari pengeluaran"
                        placeholder="Cari No. Transaksi, Penerima, Nama Bank, Tags..."
                        class="w-full bg-slate-50 dark:bg-[#1c2027] border border-slate-200 dark:border-[#232731] text-slate-900 dark:text-white pl-9 pr-4 py-2 rounded-lg text-xs placeholder:text-slate-400 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500] transition-all" />
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <!-- Filter Tanggal -->
                    <div
                        class="w-full sm:w-auto min-h-9 flex flex-wrap items-center gap-2 bg-slate-50 dark:bg-[#1c2027] border border-slate-200 dark:border-[#232731] rounded-lg px-3 py-1.5 focus-within:border-[#ff5500] focus-within:ring-1 focus-within:ring-[#ff5500] transition-all">
                        <Calendar class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                        <input v-model="startDate" type="date" aria-label="Tanggal mulai"
                            class="bg-transparent border-0 p-0 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-0 dark:[color-scheme:dark]" />
                        <span class="text-slate-400 text-xs select-none">s/d</span>
                        <input v-model="endDate" type="date" aria-label="Tanggal akhir"
                            class="bg-transparent border-0 p-0 text-xs text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-0 dark:[color-scheme:dark]" />
                    </div>

                    <!-- Per Page -->
                    <select v-model.number="perPage" aria-label="Jumlah baris per halaman"
                        class="h-9 px-2.5 bg-slate-50 dark:bg-[#1c2027] border border-slate-200 dark:border-[#232731] text-slate-700 dark:text-slate-200 rounded-lg text-xs focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500]">
                        <option :value="10">10 baris</option>
                        <option :value="15">15 baris</option>
                        <option :value="25">25 baris</option>
                        <option :value="50">50 baris</option>
                    </select>

                    <button v-if="hasActiveFilters" @click="resetFilters" type="button"
                        class="h-9 px-3 bg-slate-100 dark:bg-[#1c2027] hover:bg-slate-200 dark:hover:bg-[#232731] text-slate-700 dark:text-slate-300 rounded-lg text-xs font-medium transition-colors cursor-pointer">
                        Reset Filter
                    </button>

                    <button @click="fetchExpenses" type="button" title="Segarkan Data" aria-label="Segarkan data"
                        class="w-9 h-9 flex items-center justify-center rounded-lg bg-slate-50 dark:bg-[#1c2027] hover:bg-slate-100 dark:hover:bg-[#232731] border border-slate-200 dark:border-[#232731] text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white transition-colors shadow-xs cursor-pointer">
                        <RotateCw class="w-4 h-4" />
                    </button>
                </div>
            </section>

            <!-- Table Biaya Operasional -->
            <section
                class="rounded-xl bg-white dark:bg-[#16191f] border border-slate-200 dark:border-[#232731] shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr
                                class="bg-slate-50/50 dark:bg-[#1c2027]/40 text-slate-500 dark:text-slate-400 text-[11px] font-bold uppercase tracking-wider border-b border-slate-200 dark:border-[#232731] select-none">
                                <th @click="toggleSort('transaction_date')"
                                    class="py-3 px-4 cursor-pointer hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span>Tanggal Transaksi</span>
                                        <ArrowUp v-if="sortColumn === 'transaction_date' && sortDirection === 'asc'"
                                            class="w-3.5 h-3.5 text-[#ff5500]" />
                                        <ArrowDown
                                            v-else-if="sortColumn === 'transaction_date' && sortDirection === 'desc'"
                                            class="w-3.5 h-3.5 text-[#ff5500]" />
                                        <ArrowUpDown v-else class="w-3.5 h-3.5 opacity-40" />
                                    </div>
                                </th>
                                <th @click="toggleSort('order_id')"
                                    class="py-3 px-4 cursor-pointer hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
                                    <div class="inline-flex items-center gap-1.5">
                                        <span>No. Transaksi</span>
                                        <ArrowUp v-if="sortColumn === 'order_id' && sortDirection === 'asc'"
                                            class="w-3.5 h-3.5 text-[#ff5500]" />
                                        <ArrowDown v-else-if="sortColumn === 'order_id' && sortDirection === 'desc'"
                                            class="w-3.5 h-3.5 text-[#ff5500]" />
                                        <ArrowUpDown v-else class="w-3.5 h-3.5 opacity-40" />
                                    </div>
                                </th>
                                <th class="py-3 px-4">Penerima</th>
                                <th class="py-3 px-4">Nama Bank</th>
                                <th @click="toggleSort('total_amount')"
                                    class="py-3 px-4 text-right cursor-pointer hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <span>Nominal</span>
                                        <ArrowUp v-if="sortColumn === 'total_amount' && sortDirection === 'asc'"
                                            class="w-3.5 h-3.5 text-[#ff5500]" />
                                        <ArrowDown v-else-if="sortColumn === 'total_amount' && sortDirection === 'desc'"
                                            class="w-3.5 h-3.5 text-[#ff5500]" />
                                        <ArrowUpDown v-else class="w-3.5 h-3.5 opacity-40" />
                                    </div>
                                </th>
                                <th class="py-3 px-4">Tags</th>
                                <th class="py-3 px-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-[#232731] text-xs">
                            <tr v-for="item in expenses.data" :key="item.order_id"
                                class="hover:bg-slate-50/80 dark:hover:bg-[#1c2027]/60 transition-colors">
                                <!-- 1. Tanggal Transaksi -->
                                <td class="py-3.5 px-4 font-mono text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                    {{ formatDate(item.transaction_date) }}
                                </td>
                                <!-- 2. No. Transaksi -->
                                <td class="py-3.5 px-4 font-mono font-semibold whitespace-nowrap">
                                    <Link :href="route('expenses.show', item.order_id)"
                                        class="text-[#ff5500] hover:underline">
                                        {{ item.order_id }}
                                    </Link>
                                </td>
                                <!-- 3. Penerima -->
                                <td class="py-3.5 px-4 font-medium text-slate-900 dark:text-white">
                                    {{ item.contact_name || '-' }}
                                </td>
                                <!-- 4. Nama Bank -->
                                <td class="py-3.5 px-4 text-slate-700 dark:text-slate-300 whitespace-nowrap">
                                    {{ item.bank_name || '-' }}
                                </td>
                                <!-- 5. Nominal -->
                                <td
                                    class="py-3.5 px-4 text-right font-mono font-bold text-slate-900 dark:text-white whitespace-nowrap">
                                    {{ formatRupiah(item.total_amount) }}
                                </td>
                                <!-- 6. Tags -->
                                <td class="py-3.5 px-4">
                                    <div v-if="parseTags(item.tags).length" class="flex flex-wrap gap-1">
                                        <span v-for="tag in parseTags(item.tags)" :key="tag"
                                            class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 dark:bg-[#232731] text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-[#2e3340]">
                                            {{ tag }}
                                        </span>
                                    </div>
                                    <span v-else class="text-slate-300 dark:text-slate-600">-</span>
                                </td>
                                <!-- 7. Aksi -->
                                <td class="py-3.5 px-4 text-center whitespace-nowrap">
                                    <button @click="confirmDelete(item)" type="button"
                                        :aria-label="`Hapus ${item.order_id}`" title="Hapus pengeluaran"
                                        class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-900/60 hover:bg-rose-600 hover:text-white dark:hover:bg-rose-600 dark:hover:text-white transition-colors cursor-pointer">
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!expenses.data || expenses.data.length === 0">
                                <td colspan="7" class="py-12 px-4 text-center">
                                    <div
                                        class="flex flex-col items-center justify-center gap-2 text-slate-400 dark:text-slate-500">
                                        <ReceiptText class="w-8 h-8 opacity-50" />
                                        <p class="text-sm font-medium text-slate-600 dark:text-slate-300">
                                            {{ hasActiveFilters ? 'Tidak ada pengeluaran yang sesuai dengan filter.' :
                                                'Belum ada transaksi biaya operasional.' }}
                                        </p>
                                        <p class="text-xs">
                                            <span v-if="hasActiveFilters">
                                                Ubah kata kunci atau rentang tanggal, lalu coba lagi.
                                            </span>
                                            <span v-else>
                                                Klik tombol "Biaya Pengeluaran" untuk mencatat pengeluaran baru.
                                            </span>
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div
                    class="px-4 py-3 bg-slate-50/75 dark:bg-[#1c2027]/70 border-t border-slate-200 dark:border-[#232731] flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-slate-500 dark:text-slate-400">
                    <div>
                        Menampilkan <span class="font-mono text-slate-800 dark:text-slate-200 font-semibold">{{
                            expenses.from || 0 }} - {{ expenses.to || 0 }}</span> dari <span
                            class="font-mono text-slate-800 dark:text-slate-200 font-semibold">{{ expenses.total || 0
                            }}</span> pengeluaran
                    </div>

                    <div v-if="expenses.links && expenses.links.length > 3" class="flex items-center gap-1 flex-wrap">
                        <Link v-for="(link, i) in expenses.links" :key="i" :href="link.url || '#'" :class="[
                            'px-2.5 py-1 rounded-lg text-xs font-medium transition-colors',
                            link.active ? 'bg-[#ff5500] text-white font-semibold' :
                                !link.url ? 'text-slate-300 dark:text-slate-600 cursor-not-allowed' : 'bg-slate-100 dark:bg-[#232731] hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300'
                        ]" v-html="link.label" />
                    </div>
                </div>
            </section>
        </div>
    </AdminLayout>
</template>
