<script setup>
import { Head } from '@inertiajs/vue3';
import { computed, onMounted } from 'vue';
import { Printer, X } from 'lucide-vue-next';

const props = defineProps({
    purchase: {
        type: Object,
        required: true,
    },
});

const logo = '/logo.png';

const formatDate = (val) => {
    if (!val) return '-';
    const dateStr = String(val).substring(0, 10);
    const parts = dateStr.split('-');
    return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : dateStr;
};

const supplierDisplayName = computed(() => {
    return props.purchase.supplier?.name || props.purchase.store?.store_name || 'Supplier Umum';
});

const shippingAddress = computed(() => {
    return props.purchase.shipping_address || props.purchase.billing_address || props.purchase.supplier?.address || props.purchase.store?.address || '-';
});

const warehouseName = computed(() => props.purchase.warehouse?.name || 'Gudang Pusat');

const totalQuantity = computed(() => {
    if (!props.purchase.details || !Array.isArray(props.purchase.details)) return 0;
    return props.purchase.details.reduce((sum, item) => sum + (Number(item.quantity) || 0), 0);
});

const printDocument = () => window.print();
const closeTab = () => window.close();

onMounted(() => {
    setTimeout(() => window.print(), 600);
});
</script>

<template>
    <Head :title="`Surat Jalan Pembelian #${purchase.order_id}`" />

    <!-- Screen Toolbar -->
    <div class="no-print bg-slate-800 text-white px-4 py-3 sticky top-0 z-50 shadow-md flex items-center justify-between">
        <div class="flex items-center gap-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-slate-300">Pratinjau Surat Jalan:</span>
            <span class="font-mono text-sm font-bold text-amber-400">#{{ purchase.order_id }}</span>
            <span class="text-xs text-slate-400 hidden sm:inline">&bull; Dokumen Penerimaan Barang (A4)</span>
        </div>
        <div class="flex items-center gap-2">
            <button @click="printDocument" type="button"
                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold bg-[#ff5500] hover:bg-[#ea4e00] rounded-md transition-colors cursor-pointer shadow-xs">
                <Printer class="w-3.5 h-3.5" />
                <span>Cetak Surat Jalan</span>
            </button>
            <button @click="closeTab" type="button"
                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-slate-700 hover:bg-slate-600 text-slate-200 rounded-md transition-colors cursor-pointer">
                <X class="w-3.5 h-3.5" />
                <span class="hidden sm:inline">Tutup</span>
            </button>
        </div>
    </div>

    <!-- Paper Container -->
    <div class="print-page-wrapper bg-slate-100 min-h-screen py-4 sm:py-8">
        <div class="print-page bg-white mx-auto shadow-lg sm:rounded-sm">
            <div>
                <header class="delivery-header">
                    <table class="w-full">
                        <tr>
                            <td style="width: 52%; vertical-align: top;">
                                <img :src="logo" alt="Florean Parfum" class="company-logo" />
                                <p class="company-info">
                                    Jalan Halat No. 133, Medan<br>
                                    Sumatera Utara, Indonesia<br>
                                    Telp/WA: 0812-6000-0133 &bull; www.floreanparfum.com
                                </p>
                            </td>
                            <td style="width: 48%; vertical-align: top;" class="text-right">
                                <div class="doc-title">SURAT JALAN PEMBELIAN</div>
                                <div class="doc-subtitle">PURCHASE DELIVERY NOTE</div>
                                <div class="order-number">NO: #{{ purchase.order_id }}</div>
                            </td>
                        </tr>
                    </table>

                    <table class="meta-table w-full">
                        <thead>
                            <tr>
                                <th class="text-left" style="width: 50%;">Supplier / Pengirim</th>
                                <th class="text-center" style="width: 25%;">Tanggal Pengiriman</th>
                                <th class="text-center" style="width: 25%;">Gudang Tujuan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="text-left">
                                    <strong class="text-slate-900 text-xs">{{ supplierDisplayName }}</strong><br>
                                    <span class="whitespace-pre-line text-slate-600">{{ shippingAddress }}</span>
                                    <div v-if="purchase.supplier?.phone || purchase.store?.phone" class="text-[10px] text-slate-500 mt-1">
                                        Telp: {{ purchase.supplier?.phone || purchase.store?.phone }}
                                    </div>
                                </td>
                                <td class="text-center highlight-cell font-bold">
                                    {{ formatDate(purchase.shipping_date || purchase.transaction_date) }}
                                </td>
                                <td class="text-center highlight-cell">
                                    <span class="font-bold text-slate-800">{{ warehouseName }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </header>

                <main class="delivery-main">
                    <table class="items-table w-full">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 6%;">No</th>
                                <th class="text-left" style="width: 20%;">Kode Produk</th>
                                <th class="text-left" style="width: 50%;">Keterangan / Nama Produk</th>
                                <th class="text-center" style="width: 14%;">Kuantitas</th>
                                <th class="text-center" style="width: 10%;">Cek Fisik</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(item, idx) in purchase.details" :key="item.id">
                                <td class="text-center font-mono text-slate-500">{{ idx + 1 }}</td>
                                <td class="font-mono font-bold text-slate-900">{{ item.product?.code || '-' }}</td>
                                <td>{{ item.product?.name || '-' }}</td>
                                <td class="text-center font-mono font-bold">{{ item.quantity }}</td>
                                <td class="text-center">&#9744;</td>
                            </tr>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" class="text-right font-bold">Total Kuantitas</td>
                                <td class="text-center font-mono font-bold">{{ totalQuantity }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </main>
            </div>

            <footer class="delivery-footer">
                <table class="w-full text-center">
                    <tr>
                        <td style="width: 33%;">Diserahkan Oleh,<br><br><br>( __________________ )</td>
                        <td style="width: 33%;">Dikirim Oleh,<br><br><br>( __________________ )</td>
                        <td style="width: 34%;">Diterima Gudang,<br><br><br>( __________________ )</td>
                    </tr>
                </table>
            </footer>
        </div>
    </div>
</template>

<style scoped>
.print-page { width: 210mm; min-height: 297mm; padding: 14mm 14mm 16mm 14mm; box-sizing: border-box; font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #1e293b; font-size: 11px; line-height: 1.4; display: flex; flex-direction: column; justify-content: space-between; }
table { border-collapse: collapse; }
.text-left { text-align: left; } .text-center { text-align: center; } .text-right { text-align: right; }
.font-bold { font-weight: bold; } .font-mono { font-family: monospace; }
.company-info { font-size: 10px; color: #64748b; margin: 4px 0 0 0; line-height: 1.4; }
.doc-title { font-size: 17px; font-weight: 800; color: #0f172a; letter-spacing: 0.5px; }
.doc-subtitle { font-size: 9.5px; font-weight: 700; color: #64748b; letter-spacing: 1px; }
.order-number { font-size: 12px; font-weight: 700; color: #ff5500; font-family: monospace; margin-top: 2px; }
.meta-table { margin-top: 12px; border: 1px solid #cbd5e1; }
.meta-table th { background-color: #f8fafc; color: #475569; font-size: 9.5px; font-weight: 700; text-transform: uppercase; padding: 6px 10px; border-bottom: 1px solid #cbd5e1; }
.meta-table td { padding: 7px 10px; font-size: 10.5px; border-right: 1px solid #e2e8f0; vertical-align: top; }
.meta-table td:last-child { border-right: none; }
.highlight-cell { background-color: #f8fafc; }
.items-table { margin-top: 14px; border: 1px solid #cbd5e1; }
.items-table th { background-color: #f1f5f9; color: #334155; font-size: 9.5px; font-weight: 700; text-transform: uppercase; padding: 8px 10px; border-bottom: 1px solid #cbd5e1; }
.items-table td { padding: 8px 10px; font-size: 10.5px; border-bottom: 1px solid #f1f5f9; }
.items-table tfoot td { background-color: #f8fafc; border-top: 1px solid #cbd5e1; }
.delivery-footer { margin-top: 28px; font-size: 10.5px; color: #334155; }
@media print {
    .no-print { display: none !important; }
    .print-page-wrapper { background-color: transparent !important; padding: 0 !important; min-height: auto !important; }
    .print-page { width: 100% !important; min-height: auto !important; margin: 0 !important; padding: 0 !important; box-shadow: none !important; border-radius: 0 !important; }
    @page { size: A4 portrait; margin: 12mm 10mm 12mm 10mm; }
}
</style>
