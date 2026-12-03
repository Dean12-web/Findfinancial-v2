<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed, toRef, watch } from 'vue';
import axios from 'axios';
import {
    CircleDollarSign,
    ChevronRight,
    ChevronDown,
    History,
    Building2,
    Trash2,
    Search,
    ArrowRight,
    X
} from 'lucide-vue-next';
import { useInvoiceCalculator } from '@/Composables/useInvoiceCalculator';
import { useDebounceFn } from '@vueuse/core';
import {
    confirmTransaction,
    notifyWarning,
    notifyInfo,
    notifyError
} from '@/Utils/sweetalert';

const props = defineProps({
    purchase: { type: Object, default: null },
    warehouses: { type: Array, default: () => [] },
    banks: { type: Array, default: () => [] },
    formatTransactions: { type: Array, default: () => [] },
    tags: { type: Array, default: () => [] },
    defaultDates: { type: Object, default: () => ({}) },
});

const isEditMode = computed(() => Boolean(props.purchase?.order_id));

const selectedSupplier = ref(props.purchase?.supplier || null);
const showShipping = ref(Boolean(props.purchase?.shipping_address || props.purchase?.shipping_option || props.purchase?.shipping_cost));
const showFormatModal = ref(false);

const supplierKeyword = ref(props.purchase?.supplier?.name || '');
const supplierResults = ref([]);
const skipSupplierWatch = ref(false);
const productKeyword = ref('');
const productResults = ref([]);

const tagInput = ref('');
const selectedTags = ref(
    props.purchase?.tags
        ? String(props.purchase.tags).split(',').map((t) => t.trim()).filter(Boolean)
        : []
);

const form = useForm({
    supplier_id: props.purchase?.supplier_id || 0,
    warehouse_id: props.purchase?.warehouse_id || props.warehouses[0]?.id || 0,
    format_trx_id: 0,
    billing_date: props.purchase?.transaction_date
        ? String(props.purchase.transaction_date).substring(0, 10)
        : (props.defaultDates?.billing_date || ''),
    billing_due_date: props.purchase?.billing_due_date
        ? String(props.purchase.billing_due_date).substring(0, 10)
        : (props.defaultDates?.billing_due_date || ''),
    billing_address: props.purchase?.billing_address || '',
    shipping_address: props.purchase?.shipping_address || '',
    shipping_date: props.purchase?.shipping_date
        ? String(props.purchase.shipping_date).substring(0, 10)
        : '',
    shipping_option: props.purchase?.shipping_option || '',
    shipping_cost: props.purchase?.shipping_cost || 0,
    tags: props.purchase?.tags || '',
    notes: props.purchase?.notes || '',
    memo: props.purchase?.memo || '',
    discount_type: 'percentage',
    discount_input: 0,
    paid: props.purchase?.paid || 0,
    bank_id: props.banks[0]?.id || '',
    items: (props.purchase?.details || []).map((d) => ({
        product_id: d.product_id,
        name: d.product?.name || `Produk #${d.product_id}`,
        unit: d.product?.unit || 'Pcs',
        stock: null,
        quantity: d.quantity,
        price: d.price,
        discount_type: String(d.discount || 0).length > 2 ? 'nominal' : 'percentage',
        discount: d.discount || 0,
    })),
});

const formatForm = useForm({
    param_1: 'PO',
    param_2: '',
    start: 1001,
});

const emptyPointRules = computed(() => ({
    points_unit: 0,
    used_points_unit: 0,
}));

const {
    grossSubtotal,
    lineDiscountTotal,
    masterDiscountAmount,
    grandTotal,
    remainingBalance,
    changeAmount,
    formatRupiah,
} = useInvoiceCalculator({
    items: toRef(form, 'items'),
    masterDiscountType: toRef(form, 'discount_type'),
    masterDiscountInput: toRef(form, 'discount_input'),
    shippingCost: toRef(form, 'shipping_cost'),
    paidAmount: toRef(form, 'paid'),
    customer: ref(null),
    pointRules: emptyPointRules,
});

const searchSuppliers = useDebounceFn(async (kw) => {
    const { data } = await axios.get(route('purchase.lookup.suppliers', {
        keyword: kw || ''
    }));
    supplierResults.value = data;
}, 250);

watch(supplierKeyword, (val) => {
    if (skipSupplierWatch.value) {
        skipSupplierWatch.value = false;
        return;
    }

    form.supplier_id = 0;
    selectedSupplier.value = null;
    searchSuppliers(val);
});

function chooseSupplier(supplier) {
    skipSupplierWatch.value = true;
    form.supplier_id = supplier.id;
    selectedSupplier.value = supplier;
    supplierKeyword.value = supplier.title || supplier.name;
    supplierResults.value = [];

    if (!form.billing_address && supplier.address) {
        form.billing_address = supplier.address;
    }
}

watch(() => form.warehouse_id, () => {
    productResults.value = [];
    form.items.forEach((item) => {
        item.stock = null;
    });
});

const searchProducts = useDebounceFn(async (kw) => {
    if (!kw || kw.length < 2) {
        productResults.value = [];
        return;
    }
    const { data } = await axios.get(route('purchase.lookup.products', {
        keyword: kw,
        warehouse_id: form.warehouse_id,
    }));
    productResults.value = data;
}, 250);

watch(productKeyword, (val) => searchProducts(val));

function addProductRow(product) {
    const existing = form.items.find((item) => item.product_id === product.id);
    if (existing) {
        existing.quantity += 1;
    } else {
        form.items.push({
            product_id: product.id,
            name: product.name,
            unit: product.unit || 'Pcs',
            stock: product.stock,
            quantity: 1,
            price: product.price_buy ?? product.price_sell ?? 0,
            discount_type: 'percentage',
            discount: 0,
        });
    }
    productKeyword.value = '';
    productResults.value = [];
}

function removeProductRow(idx) {
    const removed = form.items[idx];
    form.items.splice(idx, 1);
    if (removed) {
        notifyInfo(`${removed.name} dihapus`);
    }
}

function handleDiscountTypeChange(item) {
    if (item.discount_type === 'percentage') {
        if (Number(item.discount) > 100) {
            item.discount = 0;
        }
    } else if (item.discount_type === 'nominal') {
        const maxPrice = Number(item.price) || 0;
        if (Number(item.discount) > maxPrice) {
            item.discount = maxPrice;
        }
    }
}

function sanitizeDiscount(item) {
    if (item.discount < 0) {
        item.discount = 0;
    }
    if (item.discount_type === 'percentage') {
        if (Number(item.discount) > 100) {
            item.discount = 100;
        }
    }
}

function rowDiscountCut(item) {
    const gross = (Number(item.price) || 0) * (Number(item.quantity) || 0);
    const disc = Math.max(0, Number(item.discount) || 0);
    if (disc <= 0) return 0;
    const cut = item.discount_type === 'percentage'
        ? (gross * Math.min(100, disc)) / 100
        : Math.min(gross, disc * (Number(item.quantity) || 0));
    return Math.min(cut, gross);
}

function rowNetTotal(item) {
    const gross = (Number(item.price) || 0) * (Number(item.quantity) || 0);
    const cut = rowDiscountCut(item);
    return Math.max(0, gross - cut);
}

function handleMasterDiscountTypeChange() {
    if (form.discount_type === 'percentage' && Number(form.discount_input) > 100) {
        form.discount_input = 100;
    }
}

function handleMasterDiscountInput() {
    if (Number(form.discount_input) < 0) {
        form.discount_input = 0;
    }
    if (form.discount_type === 'percentage' && Number(form.discount_input) > 100) {
        form.discount_input = 100;
    }
}

function saveNewFormat() {
    formatForm.post(route('format-transactions.store'), {
        preserveScroll: true,
        onSuccess: () => {
            formatForm.reset('param_2');
            showFormatModal.value = false;
        },
    });
}

function deleteSelectedFormat() {
    if (!form.format_trx_id || form.format_trx_id <= 0) return;
    router.delete(route('format-transactions.destroy', form.format_trx_id), {
        preserveScroll: true,
        onSuccess: () => {
            form.format_trx_id = 0;
        },
    });
}

watch(selectedTags, (tagsArr) => {
    form.tags = tagsArr.length > 0 ? tagsArr.join(', ') : '';
}, { deep: true, immediate: true });

watch(showShipping, (isActive) => {
    if (!isActive) {
        form.shipping_cost = 0;
    }
});

function addTag(raw) {
    if (!raw) return;
    const parts = String(raw).split(',').map((t) => t.trim()).filter(Boolean);
    parts.forEach((p) => {
        if (!selectedTags.value.includes(p)) {
            selectedTags.value.push(p);
        }
    });
    tagInput.value = '';
}

function removeTag(index) {
    selectedTags.value.splice(index, 1);
}

function handleTagBackspace() {
    if (tagInput.value === '' && selectedTags.value.length > 0) {
        selectedTags.value.pop();
    }
}

async function submitPurchase() {
    if (form.items.length === 0) {
        notifyWarning('Keranjang produk masih kosong! Tambahkan minimal 1 produk.');
        return;
    }

    if (!form.supplier_id || form.supplier_id <= 0) {
        notifyWarning('Silakan pilih supplier terlebih dahulu.');
        return;
    }

    const supplierDisplayName = selectedSupplier.value?.name || supplierKeyword.value || 'Supplier';

    const result = await confirmTransaction({
        buyerType: 'supplier',
        buyerName: supplierDisplayName,
        itemCount: form.items.length,
        grandTotalFormatted: formatRupiah(grandTotal.value),
        paidFormatted: formatRupiah(form.paid),
        remainingFormatted: remainingBalance.value === 0 ? 'LUNAS' : formatRupiah(remainingBalance.value),
        pointsUsedText: null,
        pointsEarnedText: null,
    });

    if (!result.isConfirmed) return;

    const payloadTransform = (data) => ({
        ...data,
        format_transaction_id: data.format_trx_id > 0 ? data.format_trx_id : null,
        discount_value: Number(data.discount_input) || 0,
        items: data.items.map((item) => ({
            product_id: item.product_id,
            quantity: Number(item.quantity) || 0,
            price_buy: Number(item.price) || 0,
            discount_type: item.discount_type,
            discount: Number(item.discount) || 0,
        })),
    });

    const options = {
        preserveScroll: true,
        onError: () => {
            notifyError('Gagal memproses transaksi pembelian. Silakan periksa kembali formulir.');
        },
    };

    if (isEditMode.value) {
        form.transform(payloadTransform).put(route('purchase.update', props.purchase.order_id), options);
    } else {
        form.transform(payloadTransform).post(route('purchase.store'), options);
    }
}
</script>

<template>

    <Head :title="isEditMode ? 'Edit Pembelian' : 'Pembelian Baru'" />

    <AdminLayout>
        <form @submit.prevent="submitPurchase"
            class="p-3 sm:p-4 md:p-6 space-y-4 sm:space-y-6 max-w-[1360px] mx-auto w-full">
            <!-- Breadcrumb & Top Bar -->
            <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
                <div class="flex items-center gap-1.5 text-slate-500 dark:text-slate-400">
                    <Link :href="route('purchase')"
                        class="hover:text-slate-900 dark:hover:text-white transition-colors flex items-center gap-1.5">
                        <CircleDollarSign class="w-3.5 h-3.5" />
                        <span>Pembelian</span>
                    </Link>
                    <ChevronRight class="w-3 h-3 text-slate-400 dark:text-slate-600" />
                    <span class="font-medium text-slate-800 dark:text-slate-200">
                        {{ isEditMode ? 'Edit Pembelian' : 'Pembelian Baru' }}
                    </span>
                </div>

                <Link :href="route('purchase')"
                    class="inline-flex items-center gap-2 bg-[#ff5500] hover:bg-[#ea4e00] text-white px-4 py-2 rounded-lg text-sm font-semibold shadow-xs transition-all">
                    <History class="w-4 h-4" />
                    <span>Riwayat Pembelian</span>
                </Link>
            </div>

            <!-- Top Total Ribbon -->
            <div class="flex justify-end items-center mb-1">
                <div class="text-right">
                    <span
                        class="text-xs uppercase tracking-wider font-semibold text-slate-400 dark:text-slate-500 block mb-0.5">
                        Total Saat Ini
                    </span>
                    <div
                        class="text-3xl lg:text-4xl font-extrabold text-slate-900 dark:text-white tracking-tight font-mono">
                        {{ formatRupiah(grandTotal) }}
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
                class="bg-white dark:bg-[#16191f] rounded-xl border border-slate-200/80 dark:border-[#232731] shadow-xs p-5 sm:p-6 transition-colors">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                    <!-- Kolom 1: Supplier & Alamat -->
                    <div class="space-y-4">
                        <div class="relative">
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Supplier <span class="text-[#ff5500]">*</span>
                            </label>
                            <div
                                class="flex rounded-lg border border-slate-300 dark:border-[#2e3340] focus-within:border-[#ff5500] focus-within:ring-1 focus-within:ring-[#ff5500] overflow-hidden bg-white dark:bg-[#1c2027] shadow-xs">
                                <span
                                    class="inline-flex items-center px-3.5 bg-white dark:bg-[#1c2027] text-slate-400 border-r border-slate-200 dark:border-[#2e3340]">
                                    <Building2 class="w-4 h-4" />
                                </span>
                                <input v-model="supplierKeyword"
                                    @focus="searchSuppliers(supplierKeyword)" type="text"
                                    placeholder="Cari nama atau no. telepon supplier..."
                                    class="flex-1 border-0 py-2.5 px-3 text-sm focus:ring-0 text-slate-800 dark:text-slate-100 placeholder-slate-400 bg-transparent" />
                            </div>
                            <div v-if="supplierResults.length > 0"
                                class="absolute z-20 mt-1 w-full bg-white dark:bg-[#1c2027] border border-slate-200 dark:border-[#2e3340] rounded-lg shadow-lg max-h-48 overflow-y-auto">
                                <button v-for="s in supplierResults" :key="s.id" type="button"
                                    @click="chooseSupplier(s)"
                                    class="w-full text-left px-3 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-[#232731] border-b border-slate-100 dark:border-[#232731] last:border-b-0 flex items-center justify-between">
                                    <span class="font-medium">{{ s.title }}</span>
                                    <span
                                        class="text-[10px] uppercase tracking-wider px-1.5 py-0.5 rounded bg-slate-100 dark:bg-[#232731] text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-[#2e3340]">Supplier</span>
                                </button>
                            </div>
                            <div v-if="selectedSupplier"
                                class="mt-2 text-xs text-slate-600 dark:text-slate-300 flex justify-between bg-slate-50 dark:bg-[#1c2027] px-3.5 py-2 rounded-lg border border-slate-200 dark:border-[#2e3340]">
                                <span>Supplier: <strong>{{ selectedSupplier.name }}</strong></span>
                                <span v-if="selectedSupplier.phone" class="font-mono text-slate-500">{{ selectedSupplier.phone }}</span>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Alamat
                                Penagihan</label>
                            <textarea v-model="form.billing_address" rows="3" placeholder="Alamat lengkap penagihan..."
                                class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] px-3.5 py-2.5 text-sm text-slate-800 dark:text-slate-100 resize-none shadow-xs"></textarea>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Alamat
                                Pengiriman</label>
                            <textarea v-model="form.shipping_address" rows="3" :readonly="!showShipping"
                                :placeholder="!showShipping ? 'Aktifkan Info Pengiriman untuk mengisi alamat...' : 'Alamat lengkap pengiriman...'"
                                :class="[
                                    'w-full rounded-lg border border-slate-300 dark:border-[#2e3340] px-3.5 py-2.5 text-sm resize-none shadow-xs transition-colors',
                                    !showShipping
                                        ? 'bg-slate-100 dark:bg-[#1c2027]/50 text-slate-400 dark:text-slate-500 cursor-not-allowed'
                                        : 'bg-white dark:bg-[#1c2027] text-slate-800 dark:text-slate-100'
                                ]"></textarea>
                        </div>
                    </div>

                    <!-- Kolom 2: Gudang & Tanggal -->
                    <div class="space-y-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                                Gudang Barang Masuk <span class="text-[#ff5500]">*</span>
                            </label>
                            <div class="relative">
                                <select v-model="form.warehouse_id"
                                    class="w-full appearance-none rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-2.5 px-3.5 pr-10 text-sm text-slate-800 dark:text-slate-100 cursor-pointer">
                                    <option v-for="wh in warehouses" :key="wh.id" :value="wh.id">{{ wh.name }}</option>
                                </select>
                                <ChevronDown
                                    class="w-4 h-4 text-slate-400 pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2" />
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Tgl
                                Transaksi</label>
                            <input v-model="form.billing_date" type="date"
                                class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-2 px-3.5 text-sm text-slate-800 dark:text-slate-100 font-mono" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Tgl
                                Jatuh Tempo</label>
                            <input v-model="form.billing_due_date" type="date"
                                class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-2 px-3.5 text-sm text-slate-800 dark:text-slate-100 font-mono" />
                        </div>
                    </div>

                    <!-- Kolom 3: Format Nomor, Logistik & Tag -->
                    <div class="space-y-4">
                        <div class="flex items-center justify-between pt-1">
                            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                <input v-model="showShipping" type="checkbox"
                                    class="h-4 w-4 rounded border-slate-300 dark:border-[#2e3340] text-primary-500 focus:ring-primary-500" />
                                <span class="text-xs font-semibold text-slate-700 dark:text-slate-300">Info
                                    Pengiriman</span>
                            </label>
                            <button type="button" @click="showFormatModal = true"
                                class="text-xs font-semibold text-[#ff5500] hover:underline">+ Kelola Format</button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div v-if="showShipping">
                                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Tgl
                                    Pengiriman</label>
                                <input v-model="form.shipping_date" type="date"
                                    class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-2 px-3 text-sm text-slate-800 dark:text-slate-100 font-mono" />
                            </div>
                            <div :class="showShipping ? '' : 'sm:col-span-2'">
                                <label
                                    class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Format
                                    No.
                                    Transaksi</label>
                                <div class="flex gap-1.5">
                                    <select v-model="form.format_trx_id"
                                        class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-slate-50 dark:bg-[#232731] py-2 px-3 text-sm text-slate-700 dark:text-slate-200 font-mono">
                                        <option :value="0">[Auto]</option>
                                        <option v-for="fmt in formatTransactions" :key="fmt.id" :value="fmt.id">{{ fmt.param_1
                                        }}/[Auto]/{{ fmt.param_2
                                            }}</option>
                                    </select>
                                    <button v-if="form.format_trx_id > 0" type="button" @click="deleteSelectedFormat"
                                        class="px-2.5 rounded-lg border border-rose-300 dark:border-rose-800 text-rose-600 dark:text-rose-400 text-xs"
                                        title="Hapus Format">
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div v-if="showShipping">
                                <label
                                    class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Kirim
                                    Melalui</label>
                                <input v-model="form.shipping_option" type="text" placeholder="JNE, SiCepat, dll"
                                    class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-2.5 px-3.5 text-sm text-slate-800 dark:text-slate-100" />
                            </div>
                            <div :class="showShipping ? '' : 'sm:col-span-2'">
                                <label
                                    class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Tag</label>
                                <div
                                    class="flex flex-wrap items-center gap-1.5 p-1.5 min-h-[42px] rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] focus-within:border-[#ff5500] focus-within:ring-1 focus-within:ring-[#ff5500] shadow-xs">
                                    <span v-for="(t, idx) in selectedTags" :key="idx"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md text-xs font-medium bg-[#ff5500]/10 text-[#ff5500] dark:bg-[#ff5500]/20 dark:text-[#ff7733] border border-[#ff5500]/20 font-mono">
                                        <span>{{ t }}</span>
                                        <button type="button" @click="removeTag(idx)"
                                            class="hover:text-rose-600 focus:outline-none cursor-pointer">
                                            <X class="w-3 h-3" />
                                        </button>
                                    </span>
                                    <input v-model="tagInput" @keydown.enter.prevent="addTag(tagInput)"
                                        @keydown.comma.prevent="addTag(tagInput)"
                                        @keydown.backspace="handleTagBackspace" @change="addTag(tagInput)"
                                        list="list-purchase-tags" type="text"
                                        :placeholder="selectedTags.length === 0 ? 'Ketik tag lalu tekan Enter...' : 'Tambah tag...'"
                                        class="flex-1 min-w-[120px] border-0 py-1 px-2 text-sm bg-transparent focus:ring-0 text-slate-800 dark:text-slate-100 placeholder-slate-400" />
                                </div>
                                <datalist id="list-purchase-tags">
                                    <option v-for="t in tags.filter(x => !selectedTags.includes(x))" :key="t"
                                        :value="t" />
                                </datalist>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Line Items Section -->
            <section
                class="bg-white dark:bg-[#16191f] rounded-xl border border-slate-200/80 dark:border-[#232731] shadow-xs overflow-visible transition-colors">
                <div
                    class="p-4 border-b border-slate-200/80 dark:border-[#232731] bg-slate-50/40 dark:bg-[#1c2027]/40 relative">
                    <div class="relative w-full sm:w-96">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3.5 text-slate-400">
                            <Search class="w-4 h-4" />
                        </span>
                        <input v-model="productKeyword" type="text"
                            placeholder="Cari kode atau nama produk (min. 2 huruf)..."
                            class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] pl-10 pr-4 py-2 text-sm text-slate-800 dark:text-slate-100 bg-white dark:bg-[#1c2027]" />
                    </div>
                    <div v-if="productResults.length > 0"
                        class="absolute z-20 left-4 mt-1 w-full sm:w-96 bg-white dark:bg-[#1c2027] border border-slate-200 dark:border-[#2e3340] rounded-lg shadow-lg max-h-60 overflow-y-auto">
                        <button v-for="p in productResults" :key="p.id" type="button" @click="addProductRow(p)"
                            class="w-full text-left px-3 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-[#232731] border-b border-slate-100 dark:border-[#232731] last:border-b-0 flex justify-between">
                            <span><strong>{{ p.code }}</strong> - {{ p.name }}</span>
                            <span class="font-mono text-slate-500">Stok: {{ p.stock }} {{ p.unit }}</span>
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse min-w-[900px]">
                        <thead>
                            <tr
                                class="border-b border-slate-200 dark:border-[#232731] bg-slate-50/70 dark:bg-[#1c2027]/70 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400">
                                <th class="py-3 px-4 w-[28%]">Produk</th>
                                <th class="py-3 px-4 w-[12%]">Kuantitas</th>
                                <th class="py-3 px-4 w-[8%]">Satuan</th>
                                <th class="py-3 px-4 w-[16%]">Harga Beli</th>
                                <th class="py-3 px-4 w-[12%]">Tipe Diskon</th>
                                <th class="py-3 px-4 w-[10%]">Diskon</th>
                                <th class="py-3 px-4 w-[10%] text-right">Jumlah</th>
                                <th class="py-3 px-4 w-[4%] text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-[#232731] text-sm">
                            <tr v-for="(item, idx) in form.items" :key="idx"
                                class="hover:bg-slate-50/50 dark:hover:bg-[#1c2027]/40 transition-colors">
                                <td class="py-3.5 px-4">
                                    <div class="font-medium text-slate-900 dark:text-slate-100">{{ item.name }}</div>
                                    <div v-if="item.stock !== null"
                                        class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 font-mono">
                                        Stok Gudang: {{ item.stock }} {{ item.unit }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <input v-model.number="item.quantity" type="number" min="1"
                                        class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-1.5 px-3 text-sm font-mono text-slate-800 dark:text-slate-100" />
                                </td>
                                <td class="py-3.5 px-4 text-center text-slate-600 dark:text-slate-300 font-medium">
                                    {{ item.unit }}
                                </td>
                                <td class="py-3.5 px-4">
                                    <input v-model.number="item.price" type="number" min="0"
                                        class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-1.5 px-3 text-sm font-mono text-slate-800 dark:text-slate-100" />
                                </td>
                                <td class="py-3.5 px-4">
                                    <select v-model="item.discount_type"
                                        @change="handleDiscountTypeChange(item)"
                                        class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-1.5 px-2.5 text-xs text-slate-800 dark:text-slate-100 cursor-pointer">
                                        <option value="percentage">% (Persen)</option>
                                        <option value="nominal">Rp (Nominal)</option>
                                    </select>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="space-y-1">
                                        <input v-model.number="item.discount"
                                            @input="sanitizeDiscount(item)"
                                            type="number"
                                            min="0"
                                            :max="item.discount_type === 'percentage' ? 100 : item.price"
                                            :placeholder="item.discount_type === 'percentage' ? '0 - 100' : 'Rp/pcs'"
                                            class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-1.5 px-3 text-sm font-mono text-slate-800 dark:text-slate-100" />
                                        <div v-if="rowDiscountCut(item) > 0" class="text-[10px] text-rose-600 dark:text-rose-400 font-mono">
                                            -{{ formatRupiah(rowDiscountCut(item)) }}
                                        </div>
                                    </div>
                                </td>
                                <td
                                    class="py-3.5 px-4 text-right font-semibold font-mono text-slate-900 dark:text-slate-100">
                                    {{ formatRupiah(rowNetTotal(item)) }}
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    <button type="button" @click="removeProductRow(idx)"
                                        class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30">
                                        <Trash2 class="w-4 h-4" />
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="form.items.length === 0">
                                <td colspan="8" class="py-10 text-center text-slate-400 text-xs">
                                    Belum ada produk ditambahkan. Gunakan kolom pencarian di atas.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Settlement & Notes Section -->
            <section class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div
                    class="lg:col-span-6 bg-white dark:bg-[#16191f] rounded-xl border border-slate-200/80 dark:border-[#232731] shadow-xs p-6 space-y-5">
                    <div>
                        <label
                            class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Pesan</label>
                        <textarea v-model="form.notes" rows="4" placeholder="Tulis pesan untuk dicantumkan di faktur pembelian..."
                            class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] px-3.5 py-2.5 text-sm text-slate-800 dark:text-slate-100 resize-none"></textarea>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1.5">Memo
                            Internal</label>
                        <textarea v-model="form.memo" rows="4"
                            placeholder="Catatan internal yang tidak terlihat oleh supplier..."
                            class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] px-3.5 py-2.5 text-sm text-slate-800 dark:text-slate-100 resize-none"></textarea>
                    </div>
                </div>

                <div
                    class="lg:col-span-6 bg-white dark:bg-[#16191f] rounded-xl border border-slate-200/80 dark:border-[#232731] shadow-xs p-6 space-y-4">
                    <div
                        class="flex items-center justify-between text-sm border-b border-slate-100 dark:border-[#232731] pb-2">
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Sub Total</span>
                        <span class="font-bold text-slate-900 dark:text-white font-mono">{{ formatRupiah(grossSubtotal)
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between text-sm border-b border-slate-100 dark:border-[#232731] pb-2">
                        <span class="text-slate-600 dark:text-slate-400 font-medium">Diskon Perbaris</span>
                        <span class="font-bold text-rose-600 dark:text-rose-400 font-mono">- {{
                            formatRupiah(lineDiscountTotal)
                        }}</span>
                    </div>
                    <div class="flex flex-col gap-1 border-b border-slate-100 dark:border-[#232731] pb-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <select v-model="form.discount_type"
                                    @change="handleMasterDiscountTypeChange"
                                    class="rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-1.5 px-2.5 text-xs text-slate-800 dark:text-slate-100">
                                    <option value="percentage">Diskon (%)</option>
                                    <option value="amount">Diskon (Rp)</option>
                                </select>
                                <input v-model.number="form.discount_input"
                                    @input="handleMasterDiscountInput"
                                    type="number"
                                    min="0"
                                    :max="form.discount_type === 'percentage' ? 100 : undefined"
                                    placeholder="0"
                                    class="w-24 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-1.5 px-2.5 text-xs font-mono text-right text-slate-800 dark:text-slate-100" />
                            </div>
                            <span class="font-bold font-mono text-sm text-rose-600 dark:text-rose-400">- {{
                                formatRupiah(masterDiscountAmount) }}</span>
                        </div>
                    </div>
                    <div
                        class="flex items-center justify-between gap-4 text-sm border-b border-slate-100 dark:border-[#232731] pb-2">
                        <label class="text-slate-600 dark:text-slate-400 font-medium">Ongkir</label>
                        <input v-model.number="form.shipping_cost" :readonly="!showShipping" type="number" min="0"
                            placeholder="0"
                            :class="[
                                'w-56 rounded-lg border border-slate-300 dark:border-[#2e3340] py-1.5 px-3 text-right text-sm font-mono transition-colors shadow-xs',
                                !showShipping
                                    ? 'bg-slate-100 dark:bg-[#1c2027]/50 text-slate-400 dark:text-slate-500 cursor-not-allowed'
                                    : 'bg-white dark:bg-[#1c2027] text-slate-800 dark:text-slate-100'
                            ]" />
                    </div>
                    <div
                        class="flex items-center justify-between py-2 text-sm font-bold border-b border-slate-200 dark:border-[#2e3340]">
                        <span class="text-slate-900 dark:text-white font-semibold">Total Akhir</span>
                        <span class="text-lg text-[#ff5500] font-mono font-extrabold">{{ formatRupiah(grandTotal)
                        }}</span>
                    </div>
                    <div
                        class="flex items-center justify-between gap-4 text-sm border-b border-slate-100 dark:border-[#232731] pb-2">
                        <label class="text-slate-600 dark:text-slate-400 font-medium">Dibayar</label>
                        <input v-model.number="form.paid" type="number" min="0"
                            class="w-56 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-1.5 px-3 text-right text-sm font-mono text-slate-800 dark:text-slate-100" />
                    </div>
                    <div
                        class="flex items-center justify-between text-sm border-b border-slate-100 dark:border-[#232731] pb-2">
                        <span class="text-slate-900 dark:text-white font-semibold">Sisa Tagihan</span>
                        <span class="font-bold text-slate-900 dark:text-white font-mono text-base">{{
                            formatRupiah(remainingBalance)
                        }}</span>
                    </div>
                    <div v-if="changeAmount > 0"
                        class="flex items-center justify-between text-sm text-rose-600 dark:text-rose-400">
                        <span>Kembalian</span>
                        <span class="font-bold font-mono">{{ formatRupiah(changeAmount) }}</span>
                    </div>
                    <div class="flex items-center justify-between gap-4 pt-1">
                        <label class="text-slate-700 dark:text-slate-300 font-medium text-sm">Bayar Dari-</label>
                        <select v-model="form.bank_id"
                            class="w-56 rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] py-2 px-3 text-sm text-slate-800 dark:text-slate-100">
                            <option value="">-- Pilih Rekening --</option>
                            <option v-for="bank in banks" :key="bank.id" :value="bank.id">{{ bank.name }}</option>
                        </select>
                    </div>
                    <div class="pt-4 flex justify-end gap-2">
                        <Link :href="route('purchase')"
                            class="px-4 py-2.5 rounded-lg border border-slate-300 dark:border-[#2e3340] text-sm font-medium text-slate-600 dark:text-slate-300">
                            Batal</Link>
                        <button type="submit" :disabled="form.processing || form.items.length === 0"
                            class="inline-flex items-center justify-center gap-2.5 bg-[#ff5500] hover:bg-[#ea4e00] disabled:opacity-50 text-white px-8 py-2.5 rounded-lg text-sm font-semibold shadow-md transition-all cursor-pointer">
                            <span>{{ form.processing ? 'Memproses...' : 'Proses Transaksi' }}</span>
                            <ArrowRight class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </section>
        </form>

        <!-- Modal Tambah Format Nomor Transaksi -->
        <div v-if="showFormatModal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
            <div
                class="bg-white dark:bg-[#16191f] border border-slate-200 dark:border-[#232731] rounded-xl p-5 w-full max-w-md space-y-4">
                <div class="flex items-center justify-between">
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Format Nomor Transaksi</h3>
                    <button type="button" @click="showFormatModal = false" class="text-slate-400 hover:text-slate-600">
                        <X class="w-4 h-4" />
                    </button>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <input v-model="formatForm.param_1" type="text" placeholder="PO"
                        class="rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm text-slate-800 dark:text-slate-100" />
                    <input type="text" disabled value="[Nomor]"
                        class="rounded-lg border border-slate-200 dark:border-[#2e3340] bg-slate-100 dark:bg-[#232731] text-sm text-center text-slate-500" />
                    <input v-model="formatForm.param_2" type="text" placeholder="PO"
                        class="rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm text-slate-800 dark:text-slate-100" />
                </div>
                <div>
                    <label class="block text-xs text-slate-600 dark:text-slate-400 mb-1">Mulai Dari Nomor</label>
                    <input v-model.number="formatForm.start" type="number" min="0"
                        class="w-full rounded-lg border border-slate-300 dark:border-[#2e3340] bg-white dark:bg-[#1c2027] text-sm font-mono text-slate-800 dark:text-slate-100" />
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showFormatModal = false"
                        class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-[#2e3340] text-xs font-medium text-slate-600 dark:text-slate-300">Tutup</button>
                    <button type="button" @click="saveNewFormat" :disabled="formatForm.processing"
                        class="px-4 py-1.5 rounded-lg bg-[#ff5500] hover:bg-[#ea4e00] text-white text-xs font-semibold">Simpan
                        Format</button>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
