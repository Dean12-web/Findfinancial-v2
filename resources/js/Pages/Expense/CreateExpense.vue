<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import {
    Notebook,
    ChevronRight,
    History,
    Plus,
    Trash2,
    ArrowRight,
    Landmark,
    User,
    Calendar,
    Hash,
    Tag,
    X
} from 'lucide-vue-next';
import Swal, { getSwalTheme, notifyWarning, notifyError } from '@/Utils/sweetalert';

const props = defineProps({
    banks: { type: Array, default: () => [] },
    costAccounts: { type: Array, default: () => [] },
    contacts: { type: Object, default: () => ({}) },
    formatTransactions: { type: Array, default: () => [] },
    tags: { type: Array, default: () => [] },
    defaultDate: { type: String, default: '' },
});

const createEmptyItem = () => ({
    cost_account_id: '',
    description: '',
    amount: '',
});

const form = useForm({
    bank_id: props.banks[0]?.id || '',
    contact_id: '',
    billing_date: props.defaultDate || new Date().toISOString().substring(0, 10),
    format_transaction_id: '',
    tags: '',
    memo: '',
    items: [createEmptyItem()],
});

const tagInput = ref('');
const selectedTags = ref([]);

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
        maximumFractionDigits: 0,
    }).format(val || 0);
};

const parseAmount = (val) => {
    const numeric = String(val ?? '').replace(/[^0-9]/g, '');
    return numeric ? parseInt(numeric, 10) : 0;
};

const selectedBank = computed(() => {
    return props.banks.find((b) => Number(b.id) === Number(form.bank_id)) || null;
});

const totalAmount = computed(() => {
    return form.items.reduce((sum, item) => sum + parseAmount(item.amount), 0);
});

const contactGroups = computed(() => {
    return Object.entries(props.contacts || {}).map(([role, list]) => ({
        role: role || 'Lainnya',
        items: Array.isArray(list) ? list : [],
    }));
});

const formatTrxLabel = (fmt) => {
    const prefix = [fmt.param_1, fmt.param_2].filter(Boolean).join('/');
    return prefix ? `${prefix} (mulai ${fmt.start})` : `Format #${fmt.id}`;
};

const availableCostAccounts = (currentAccountId) => {
    const selectedIds = new Set(
        form.items
            .map((item) => Number(item.cost_account_id))
            .filter((id) => id > 0 && id !== Number(currentAccountId))
    );

    return props.costAccounts.filter((acc) => !selectedIds.has(Number(acc.id)));
};

const addItemRow = () => {
    form.items.push(createEmptyItem());
};

const removeItemRow = (index) => {
    if (form.items.length <= 1) {
        notifyWarning('Minimal harus ada 1 akun biaya.');
        return;
    }
    form.items.splice(index, 1);
};

const syncTags = () => {
    form.tags = selectedTags.value.join(', ');
};

const addTag = (rawTag) => {
    const clean = String(rawTag || '').trim();
    if (!clean) return;
    if (!selectedTags.value.includes(clean)) {
        selectedTags.value.push(clean);
        syncTags();
    }
    tagInput.value = '';
};

const removeTag = (tag) => {
    selectedTags.value = selectedTags.value.filter((t) => t !== tag);
    syncTags();
};

const handleTagKeydown = (e) => {
    if (e.key === 'Enter' || e.key === ',') {
        e.preventDefault();
        addTag(tagInput.value);
    }
};

const submitExpense = async () => {
    if (!form.bank_id) {
        notifyWarning('Silakan pilih sumber dana terlebih dahulu.');
        return;
    }
    if (!form.contact_id) {
        notifyWarning('Silakan pilih penerima terlebih dahulu.');
        return;
    }

    const validItems = form.items.filter((item) => item.cost_account_id && parseAmount(item.amount) > 0);
    if (validItems.length === 0 || validItems.length !== form.items.length) {
        notifyWarning('Pastikan setiap baris memiliki akun biaya dan nominal lebih dari Rp0.');
        return;
    }

    if (selectedBank.value && Number(selectedBank.value.balance) < totalAmount.value) {
        notifyWarning('Saldo sumber dana tidak mencukupi untuk total pengeluaran ini.');
        return;
    }

    const theme = getSwalTheme();
    const result = await Swal.fire({
        title: 'Konfirmasi Pengeluaran',
        html: `
            <div style="text-align: left; font-size: 13px; line-height: 1.6; padding: 4px 8px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                    <span style="opacity: 0.7;">Sumber Dana:</span>
                    <strong>${escapeHtml(selectedBank.value?.name || '-')}</strong>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                    <span style="opacity: 0.7;">Tanggal:</span>
                    <strong>${form.billing_date}</strong>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                    <span style="opacity: 0.7;">Jumlah Item:</span>
                    <strong>${validItems.length} akun biaya</strong>
                </div>
                <div style="display: flex; justify-content: space-between; border-top: 1px solid rgba(148,163,184,0.2); padding-top: 8px; margin-top: 8px;">
                    <span style="opacity: 0.7;">Total Pengeluaran:</span>
                    <strong style="font-size: 15px; color: #ff5500;">${formatRupiah(totalAmount.value)}</strong>
                </div>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Proses Sekarang',
        cancelButtonText: 'Periksa Kembali',
        confirmButtonColor: theme.confirmButtonColor,
        cancelButtonColor: theme.cancelButtonColor,
        background: theme.background,
        color: theme.color,
        reverseButtons: true,
    });

    if (!result.isConfirmed) return;

    if (tagInput.value.trim()) {
        addTag(tagInput.value);
    }

    form.transform((data) => ({
        ...data,
        format_transaction_id: data.format_transaction_id ? Number(data.format_transaction_id) : null,
        items: data.items.map((item) => ({
            cost_account_id: Number(item.cost_account_id),
            amount: parseAmount(item.amount),
            description: item.description || null,
        })),
    })).post(route('expenses.store'), {
        preserveScroll: true,
        onError: () => {
            notifyError('Gagal mencatat pengeluaran. Silakan periksa kembali formulir.');
        },
    });
};
</script>

<template>

    <Head title="Biaya Operasional Baru" />
    <AdminLayout>
        <form @submit.prevent="submitExpense"
            class="p-3 sm:p-4 md:p-6 space-y-4 sm:space-y-6 max-w-[1360px] mx-auto w-full">
            <!-- Breadcrumb & Top Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400">
                    <Link :href="route('expenses')"
                        class="hover:text-slate-900 dark:hover:text-white transition-colors flex items-center gap-1.5">
                        <Notebook class="w-3.5 h-3.5" />
                        <span>Biaya Operasional</span>
                    </Link>
                    <ChevronRight class="w-3 h-3 text-slate-400 dark:text-slate-600" />
                    <span class="font-medium text-slate-800 dark:text-slate-200">
                        Biaya Operasional Baru
                    </span>
                </div>

                <Link :href="route('expenses')"
                    class="inline-flex items-center gap-2 bg-[#ff5500] hover:bg-[#ea4e00] text-white px-4 py-2 rounded-lg text-xs sm:text-sm font-semibold shadow-xs transition-all">
                    <History class="w-4 h-4" />
                    <span>Riwayat Pengeluaran</span>
                </Link>
            </div>

            <!-- Top Total Ribbon -->
            <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 mb-1">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white tracking-tight">
                            Biaya Operasional Baru
                        </h1>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-1">
                        Catat pengeluaran operasional baru dan pilih sumber dana pembayarannya.
                    </p>
                </div>

                <div class="text-left sm:text-right">
                    <span
                        class="text-xs uppercase tracking-wider font-semibold text-slate-400 dark:text-slate-500 block mb-0.5">
                        Total Pengeluaran
                    </span>
                    <div
                        class="text-3xl lg:text-4xl font-extrabold text-slate-900 dark:text-white tracking-tight font-mono">
                        {{ formatRupiah(totalAmount) }}
                    </div>
                </div>
            </div>

            <!-- Ringkasan Error Validasi Server -->
            <div v-if="Object.keys(form.errors).length > 0"
                class="p-4 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900/60 text-xs text-rose-700 dark:text-rose-300">
                <ul class="list-disc list-inside space-y-1">
                    <li v-for="(msg, field) in form.errors" :key="field">{{ msg }}</li>
                </ul>
            </div>

            <!-- Metadata Form Section -->
            <section
                class="bg-white dark:bg-[#16191f] rounded-xl border border-slate-200/80 dark:border-[#232731] shadow-xs p-5 sm:p-6 space-y-6">
                <!-- Row 1: Sumber Dana -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                    <div>
                        <label for="bank-id"
                            class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Sumber Dana <span class="text-[#ff5500]">*</span>
                        </label>
                        <div class="relative">
                            <Landmark
                                class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <select id="bank-id" v-model="form.bank_id"
                                class="w-full pl-9 pr-3 py-2.5 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500] shadow-xs">
                                <option value="" disabled>Pilih Sumber Dana</option>
                                <option v-for="bank in banks" :key="bank.id" :value="bank.id">
                                    {{ bank.name }}
                                </option>
                            </select>
                        </div>
                        <p v-if="selectedBank" class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                            Saldo tersedia:
                            <span class="font-mono font-semibold text-slate-800 dark:text-slate-200">
                                {{ formatRupiah(selectedBank.balance) }}
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Row 2: Penerima, Tgl Transaksi, No Transaksi, Tag -->
                <div
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5 pt-2 border-t border-slate-100 dark:border-[#232731]">
                    <!-- Penerima -->
                    <div>
                        <label for="contact-id"
                            class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Penerima <span class="text-[#ff5500]">*</span>
                        </label>
                        <div class="relative">
                            <User
                                class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <select id="contact-id" v-model="form.contact_id"
                                class="w-full pl-9 pr-3 py-2.5 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500] shadow-xs">
                                <option value="" disabled>Pilih Penerima</option>
                                <optgroup v-for="group in contactGroups" :key="group.role"
                                    :label="group.role.toUpperCase()">
                                    <option v-for="contact in group.items" :key="contact.id" :value="contact.id">
                                        {{ contact.name }}
                                    </option>
                                </optgroup>
                            </select>
                        </div>
                    </div>

                    <!-- Tgl Transaksi -->
                    <div>
                        <label for="billing-date"
                            class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Tgl Transaksi <span class="text-[#ff5500]">*</span>
                        </label>
                        <div class="relative">
                            <Calendar
                                class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input id="billing-date" v-model="form.billing_date" type="date"
                                class="w-full pl-9 pr-3 py-2.5 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm text-slate-800 dark:text-slate-100 font-mono focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500] shadow-xs" />
                        </div>
                    </div>

                    <!-- No Transaksi / Format -->
                    <div>
                        <label for="format-transaction-id"
                            class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Format No. Transaksi
                        </label>
                        <div class="relative">
                            <Hash
                                class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <select id="format-transaction-id" v-model="form.format_transaction_id"
                                class="w-full pl-9 pr-3 py-2.5 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm text-slate-800 dark:text-slate-100 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500] shadow-xs">
                                <option value="">[Auto]</option>
                                <option v-for="fmt in formatTransactions" :key="fmt.id" :value="fmt.id">
                                    {{ formatTrxLabel(fmt) }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- Tag -->
                    <div>
                        <label for="tag-input"
                            class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Tags
                        </label>
                        <div class="relative">
                            <Tag
                                class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                            <input id="tag-input" v-model="tagInput" @keydown="handleTagKeydown"
                                list="expense-tag-suggestions" type="text" placeholder="Ketik tag lalu Enter..."
                                class="w-full pl-9 pr-3 py-2.5 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500] shadow-xs" />
                            <datalist id="expense-tag-suggestions">
                                <option v-for="t in tags" :key="t" :value="t" />
                            </datalist>
                        </div>
                        <div v-if="selectedTags.length > 0" class="flex flex-wrap gap-1.5 mt-2">
                            <span v-for="t in selectedTags" :key="t"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 dark:bg-[#232731] text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-[#2e3340]">
                                {{ t }}
                                <button type="button" @click="removeTag(t)" class="hover:text-rose-500 cursor-pointer"
                                    :aria-label="`Hapus tag ${t}`">
                                    <X class="w-3 h-3" />
                                </button>
                            </span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Line Items Section -->
            <section
                class="bg-white dark:bg-[#16191f] rounded-xl border border-slate-200/80 dark:border-[#232731] shadow-xs overflow-hidden">
                <div
                    class="px-5 py-4 border-b border-slate-200 dark:border-[#232731] flex items-center justify-between">
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                        Rincian Akun Biaya
                    </h2>
                    <button type="button" @click="addItemRow"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 dark:bg-[#1c2027] hover:bg-slate-200 dark:hover:bg-[#232731] text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-[#2e3340] transition-colors cursor-pointer">
                        <Plus class="w-3.5 h-3.5 text-[#ff5500]" />
                        <span>Tambah Baris</span>
                    </button>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr
                                class="bg-slate-50/50 dark:bg-[#1c2027]/40 text-slate-500 dark:text-slate-400 text-[11px] font-bold uppercase tracking-wider border-b border-slate-200 dark:border-[#232731]">
                                <th class="py-3 px-4 w-[30%] min-w-[220px]">Akun Biaya <span
                                        class="text-[#ff5500]">*</span></th>
                                <th class="py-3 px-4 w-[38%] min-w-[240px]">Keterangan</th>
                                <th class="py-3 px-4 w-[24%] min-w-[180px] text-right">Jumlah (Rp) <span
                                        class="text-[#ff5500]">*</span></th>
                                <th class="py-3 px-4 w-[8%] text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-[#232731]">
                            <tr v-for="(item, idx) in form.items" :key="idx"
                                class="hover:bg-slate-50/60 dark:hover:bg-[#1c2027]/40 transition-colors">
                                <td class="py-3 px-4">
                                    <select v-model="item.cost_account_id" :aria-label="`Akun Biaya baris ${idx + 1}`"
                                        class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-xs text-slate-800 dark:text-slate-100 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500]">
                                        <option value="" disabled>Pilih Akun Biaya</option>
                                        <option v-for="acc in availableCostAccounts(item.cost_account_id)" :key="acc.id"
                                            :value="acc.id">
                                            {{ acc.name }}
                                        </option>
                                    </select>
                                </td>
                                <td class="py-3 px-4">
                                    <input v-model="item.description" type="text"
                                        :aria-label="`Keterangan baris ${idx + 1}`"
                                        placeholder="Catatan rincian biaya..."
                                        class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500]" />
                                </td>
                                <td class="py-3 px-4">
                                    <input v-model="item.amount" type="number" min="1" step="1"
                                        :aria-label="`Jumlah baris ${idx + 1}`" placeholder="0"
                                        class="w-full px-3 py-2 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-xs text-right font-mono font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500]" />
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <button type="button" @click="removeItemRow(idx)"
                                        :aria-label="`Hapus baris ${idx + 1}`" title="Hapus baris"
                                        class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border border-rose-200 dark:border-rose-900/60 hover:bg-rose-600 hover:text-white dark:hover:bg-rose-600 dark:hover:text-white transition-colors cursor-pointer">
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Bottom Summary & Memo Section -->
            <section
                class="bg-white dark:bg-[#16191f] rounded-xl border border-slate-200/80 dark:border-[#232731] shadow-xs p-5 sm:p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
                    <div>
                        <label for="memo" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                            Memo
                        </label>
                        <textarea id="memo" v-model="form.memo" rows="4" maxlength="150"
                            placeholder="Catatan tambahan untuk transaksi pengeluaran ini (maks. 150 karakter)..."
                            class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] px-3.5 py-2.5 text-sm text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:border-[#ff5500] focus:ring-1 focus:ring-[#ff5500] resize-none shadow-xs"></textarea>
                    </div>

                    <div class="flex flex-col justify-between h-full space-y-4">
                        <div
                            class="p-4 rounded-xl bg-slate-50 dark:bg-[#1c2027] border border-slate-200 dark:border-[#232731] space-y-2">
                            <div class="flex items-center justify-between text-xs text-slate-500 dark:text-slate-400">
                                <span>Jumlah Akun Biaya</span>
                                <span class="font-mono font-semibold text-slate-800 dark:text-slate-200">
                                    {{ form.items.length }} baris
                                </span>
                            </div>
                            <div
                                class="flex items-center justify-between pt-2 border-t border-slate-200 dark:border-[#2e3340]">
                                <span class="text-sm font-bold text-slate-900 dark:text-white">Total</span>
                                <span class="text-lg font-extrabold font-mono text-[#ff5500]">
                                    {{ formatRupiah(totalAmount) }}
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3">
                            <Link :href="route('expenses')"
                                class="px-4 py-2.5 rounded-lg text-xs font-semibold bg-slate-100 dark:bg-[#1c2027] hover:bg-slate-200 dark:hover:bg-[#232731] text-slate-700 dark:text-slate-300 transition-colors">
                                Batal
                            </Link>
                            <button type="submit" :disabled="form.processing"
                                class="inline-flex items-center gap-2 bg-[#ff5500] hover:bg-[#ea4e00] disabled:opacity-60 text-white text-xs sm:text-sm font-semibold px-5 py-2.5 rounded-lg shadow-xs transition-colors cursor-pointer">
                                <span>{{ form.processing ? 'Memproses...' : 'Proses Pengeluaran' }}</span>
                                <ArrowRight class="w-4 h-4" />
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        </form>
    </AdminLayout>
</template>
