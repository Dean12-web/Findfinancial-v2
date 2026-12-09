<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, ChevronRight, Notebook } from 'lucide-vue-next';

defineProps({
    expense: { type: Object, required: true },
    details: { type: Array, default: () => [] },
});

const formatRupiah = (val) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val || 0);
</script>

<template>
    <Head :title="`Detail Pengeluaran - ${expense.order_id}`" />
    <AdminLayout>
        <div class="p-3 sm:p-4 md:p-6 space-y-6 max-w-5xl mx-auto w-full">
            <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400">
                    <Link
                        :href="route('expenses')"
                        class="hover:text-slate-900 dark:hover:text-white transition-colors flex items-center gap-1.5"
                    >
                        <Notebook class="w-3.5 h-3.5" />
                        <span>Biaya Operasional</span>
                    </Link>
                    <ChevronRight class="w-3 h-3 text-slate-400 dark:text-slate-600" />
                    <span class="font-medium text-slate-800 dark:text-slate-200">
                        {{ expense.order_id }}
                    </span>
                </div>

                <Link
                    :href="route('expenses')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs sm:text-sm font-medium bg-white dark:bg-[#161920] border border-slate-300 dark:border-[#2b303c] text-slate-700 dark:text-slate-200 rounded-lg hover:bg-slate-50 dark:hover:bg-[#1e222b] transition-colors"
                >
                    <ArrowLeft class="w-4 h-4" />
                    <span>Riwayat Biaya Operasional</span>
                </Link>
            </div>

            <div class="flex items-center justify-between pb-2 border-b border-slate-200 dark:border-[#232731]">
                <div>
                    <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                        Detail Biaya Operasional
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                        No. Transaksi: <span class="font-mono font-medium text-slate-700 dark:text-slate-300">{{ expense.order_id }}</span>
                    </p>
                </div>
            </div>

            <div class="bg-white dark:bg-[#161920] border border-slate-200 dark:border-[#232731] rounded-xl p-6 space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 dark:border-[#232731] pb-4">
                    <div>
                        <div class="text-xs font-medium text-slate-500 dark:text-slate-400 uppercase">Bayar Dari</div>
                        <div class="text-base font-semibold text-slate-900 dark:text-white mt-1">{{ expense.bank_name || '-' }}</div>
                    </div>
                    <div class="text-left sm:text-right">
                        <div class="text-xs font-medium text-slate-500 dark:text-slate-400 uppercase">Total Pengeluaran</div>
                        <div class="text-2xl font-bold font-mono text-slate-900 dark:text-white mt-1">{{ formatRupiah(expense.total_amount) }}</div>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                    <div>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">Tanggal Transaksi</span>
                        <span class="font-medium font-mono text-slate-900 dark:text-white mt-0.5 block">{{ expense.transaction_date || '-' }}</span>
                    </div>
                    <div>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">No. Transaksi</span>
                        <span class="font-medium font-mono text-slate-900 dark:text-white mt-0.5 block">{{ expense.order_id }}</span>
                    </div>
                    <div>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">Tag</span>
                        <span class="font-medium text-slate-900 dark:text-white mt-0.5 block">{{ expense.tags || '-' }}</span>
                    </div>
                </div>

                <div class="overflow-x-auto border border-slate-200 dark:border-[#232731] rounded-lg">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-[#232731] text-sm">
                        <thead class="bg-slate-50 dark:bg-[#12151b]">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-400">Akun Biaya</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-400">Deskripsi</th>
                                <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-400">Nominal (Rp)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-[#232731]">
                            <tr v-if="!details || details.length === 0">
                                <td colspan="3" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">
                                    Tidak ada rincian akun biaya untuk transaksi ini.
                                </td>
                            </tr>
                            <tr v-for="(item, idx) in details" :key="idx">
                                <td class="px-4 py-3 font-medium text-slate-900 dark:text-white">{{ item.name || '-' }}</td>
                                <td class="px-4 py-3 text-slate-600 dark:text-slate-400">{{ item.description || '-' }}</td>
                                <td class="px-4 py-3 text-right font-mono font-medium text-slate-900 dark:text-white">{{ formatRupiah(item.amount) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm pt-2 border-t border-slate-200 dark:border-[#232731]">
                    <div>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">Penerima</span>
                        <p class="text-slate-900 dark:text-white mt-1">{{ expense.contact_name || '-' }}</p>
                    </div>
                    <div>
                        <span class="block text-xs text-slate-500 dark:text-slate-400">Memo</span>
                        <p class="text-slate-900 dark:text-white mt-1">{{ expense.memo || '-' }}</p>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
