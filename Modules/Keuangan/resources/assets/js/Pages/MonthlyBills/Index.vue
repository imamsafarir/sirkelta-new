<script setup>
import { ref, computed } from 'vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import {
    CalendarCheck,
    Plus,
    CheckCircle2,
    Circle,
    Wallet,
    Pencil,
    Trash2,
    X,
    Sparkles,
    Calendar,
    ArrowUpRight,
    Check,
    LoaderCircle
} from 'lucide-vue-next';

const props = defineProps({
    bills: {
        type: Array,
        default: () => [],
    },
    wallets: {
        type: Array,
        default: () => [],
    },
    summary: {
        type: Object,
        required: true,
    },
    currentMonth: {
        type: String,
        required: true,
    },
    currentMonthLabel: {
        type: String,
        required: true,
    },
    presets: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const user = computed(() => page.props.auth.user);

const formatIDR = (val) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(Number(val) || 0);
};

const selectedMonth = ref(props.currentMonth);
const onMonthChange = () => {
    router.get(
        route('keuangan.monthly-bills.index'),
        { month: selectedMonth.value },
        { preserveState: true, preserveScroll: true }
    );
};

// Sort: active unpaid first, then active paid, then inactive
const sortedBills = computed(() => {
    return [...props.bills].sort((a, b) => {
        if (a.is_active !== b.is_active) return a.is_active ? -1 : 1;
        if (a.is_paid !== b.is_paid) return a.is_paid ? 1 : -1;
        const dayA = a.due_day ?? 99;
        const dayB = b.due_day ?? 99;
        if (dayA !== dayB) return dayA - dayB;
        return a.name.localeCompare(b.name);
    });
});

// Add / Edit Bill Modal
const isBillModalOpen = ref(false);
const editingBill = ref(null);

const billForm = useForm({
    name: '',
    category: 'Tagihan & Utilitas',
    amount: '',
    due_day: '',
    wallet_id: '',
    notes: '',
    is_active: true,
});

const openCreateModal = (preset = null) => {
    editingBill.value = null;
    billForm.clearErrors();
    billForm.reset();
    billForm.category = preset?.category || 'Tagihan & Utilitas';
    billForm.name = preset?.name || '';
    billForm.amount = preset?.amount ?? '';
    billForm.due_day = preset?.due_day ?? '';
    billForm.wallet_id = props.wallets[0]?.id ?? '';
    billForm.is_active = true;
    isBillModalOpen.value = true;
};

const openEditModal = (bill) => {
    editingBill.value = bill;
    billForm.clearErrors();
    billForm.name = bill.name;
    billForm.category = bill.category || 'Tagihan & Utilitas';
    billForm.amount = bill.amount;
    billForm.due_day = bill.due_day ?? '';
    billForm.wallet_id = bill.wallet_id ?? '';
    billForm.notes = bill.notes || '';
    billForm.is_active = !!bill.is_active;
    isBillModalOpen.value = true;
};

const closeBillModal = () => {
    isBillModalOpen.value = false;
    editingBill.value = null;
};

const applyPreset = (preset) => {
    billForm.name = preset.name;
    billForm.category = preset.category;
    billForm.amount = preset.amount;
    billForm.due_day = preset.due_day;
};

const submitBillForm = () => {
    const payload = {
        ...billForm.data(),
        due_day: billForm.due_day === '' ? null : Number(billForm.due_day),
        wallet_id: billForm.wallet_id === '' ? null : Number(billForm.wallet_id),
    };

    if (editingBill.value) {
        billForm.transform(() => payload).put(
            route('keuangan.monthly-bills.update', editingBill.value.id),
            {
                preserveScroll: true,
                onSuccess: () => closeBillModal(),
            }
        );
    } else {
        billForm.transform(() => payload).post(
            route('keuangan.monthly-bills.store'),
            {
                preserveScroll: true,
                onSuccess: () => closeBillModal(),
            }
        );
    }
};

const deleteBill = (bill) => {
    if (!confirm(`Hapus biaya bulanan "${bill.name}" dari daftar rutin? Riwayat transaksi sebelumnya tetap aman.`)) {
        return;
    }
    router.delete(route('keuangan.monthly-bills.destroy', bill.id), {
        preserveScroll: true,
    });
};

// 1-Click Pay Modal
const isPayModalOpen = ref(false);
const payingBill = ref(null);

const defaultDateForSelectedMonth = () => {
    const now = new Date();
    const nowYM = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`;
    if (selectedMonth.value === nowYM) {
        return `${nowYM}-${String(now.getDate()).padStart(2, '0')}`;
    }
    return `${selectedMonth.value}-01`;
};

const payForm = useForm({
    wallet_id: '',
    amount: '',
    transaction_date: defaultDateForSelectedMonth(),
    notes: '',
});

const openPayModal = (bill) => {
    payingBill.value = bill;
    payForm.clearErrors();
    payForm.wallet_id = bill.wallet_id || props.wallets[0]?.id || '';
    payForm.amount = bill.amount > 0 ? bill.amount : '';
    payForm.transaction_date = defaultDateForSelectedMonth();
    payForm.notes = '';
    isPayModalOpen.value = true;
};

const closePayModal = () => {
    isPayModalOpen.value = false;
    payingBill.value = null;
};

const submitPayForm = () => {
    if (!payingBill.value) return;
    payForm.post(route('keuangan.monthly-bills.pay', payingBill.value.id), {
        preserveScroll: true,
        onSuccess: () => closePayModal(),
    });
};
</script>

<template>
    <Head title="Biaya Bulanan - Sirkelta Keuangan" />

    <DashboardLayout title="Biaya Bulanan" active-module="keuangan" :user="user">
        <div class="space-y-6">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-1.5 text-xs font-bold text-primary mb-1">
                        <CalendarCheck class="w-4 h-4" />
                        <span>Checklist Tagihan Rutin</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">
                        Biaya Bulanan
                    </h1>
                    <p class="text-xs sm:text-sm text-muted-foreground mt-1">
                        Kelola token listrik, WiFi, air, kos, dll. Otomatis terceklis saat pengeluaran bulan ini dicatat.
                    </p>
                </div>

                <div class="flex items-center gap-2.5 flex-wrap">
                    <div class="relative flex items-center">
                        <Calendar class="w-4 h-4 text-muted-foreground absolute left-3 pointer-events-none" />
                        <input
                            v-model="selectedMonth"
                            type="month"
                            @change="onMonthChange"
                            class="h-9 pl-9 pr-3 rounded-xl border border-input bg-card text-xs font-bold shadow-2xs focus:outline-none focus:ring-2 focus:ring-primary/30"
                        />
                    </div>
                    <Button @click="openCreateModal()" class="rounded-xl gap-1.5 font-bold text-xs h-9 cursor-pointer">
                        <Plus class="w-4 h-4" />
                        <span>Tambah Biaya</span>
                    </Button>
                </div>
            </div>

            <!-- Summary Cards & Progress -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="rounded-2xl border bg-card p-5 shadow-2xs">
                    <p class="text-xs font-semibold text-muted-foreground">Total Tagihan ({{ currentMonthLabel }})</p>
                    <p class="text-2xl font-extrabold mt-1">{{ formatIDR(summary.total_estimated) }}</p>
                    <p class="text-[11px] text-muted-foreground mt-1">
                        {{ summary.total_active }} tagihan aktif bulan ini
                    </p>
                </div>

                <div class="rounded-2xl border border-emerald-500/20 bg-emerald-500/5 p-5 shadow-2xs">
                    <p class="text-xs font-semibold text-emerald-700 dark:text-emerald-400">Sudah Dibayar</p>
                    <p class="text-2xl font-extrabold text-emerald-700 dark:text-emerald-300 mt-1">
                        {{ formatIDR(summary.total_paid) }}
                    </p>
                    <p class="text-[11px] text-emerald-700/80 dark:text-emerald-400/80 mt-1">
                        {{ summary.paid_count }} dari {{ summary.total_active }} lunas
                    </p>
                </div>

                <div class="rounded-2xl border border-amber-500/20 bg-amber-500/5 p-5 shadow-2xs">
                    <p class="text-xs font-semibold text-amber-700 dark:text-amber-400">Belum Dibayar</p>
                    <p class="text-2xl font-extrabold text-amber-700 dark:text-amber-300 mt-1">
                        {{ formatIDR(summary.total_remaining) }}
                    </p>
                    <p class="text-[11px] text-amber-700/80 dark:text-amber-400/80 mt-1">
                        {{ summary.unpaid_count }} tagihan tersisa
                    </p>
                </div>
            </div>

            <!-- Progress Bar -->
            <div v-if="summary.total_active > 0" class="rounded-2xl border bg-card p-4 shadow-2xs space-y-2">
                <div class="flex items-center justify-between text-xs font-bold">
                    <span>Progres Pembayaran {{ currentMonthLabel }}</span>
                    <span class="text-primary">{{ summary.paid_count }}/{{ summary.total_active }} lunas ({{ summary.progress_percent }}%)</span>
                </div>
                <div class="w-full h-2.5 rounded-full bg-muted overflow-hidden">
                    <div
                        class="h-full rounded-full transition-all duration-500"
                        :class="summary.progress_percent === 100 ? 'bg-emerald-500' : 'bg-primary'"
                        :style="{ width: `${summary.progress_percent}%` }"
                    ></div>
                </div>
            </div>

            <!-- Empty State with Quick Presets -->
            <div v-if="sortedBills.length === 0" class="rounded-2xl border border-dashed bg-card/60 p-8 text-center space-y-4">
                <div class="mx-auto w-14 h-14 rounded-2xl bg-primary/10 text-primary flex items-center justify-center">
                    <CalendarCheck class="w-7 h-7" />
                </div>
                <div class="max-w-md mx-auto space-y-1">
                    <h2 class="text-base font-extrabold">Belum Ada Daftar Biaya Bulanan</h2>
                    <p class="text-xs text-muted-foreground">
                        Tambahkan tagihan rutin Anda agar tidak lupa bayar dan otomatis terceklis saat mencatat pengeluaran.
                    </p>
                </div>
                <div class="flex flex-wrap items-center justify-center gap-2 pt-2">
                    <button
                        v-for="preset in presets"
                        :key="preset.name"
                        type="button"
                        @click="openCreateModal(preset)"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border bg-background hover:border-primary hover:text-primary text-xs font-semibold transition-all cursor-pointer"
                    >
                        <Plus class="w-3.5 h-3.5" />
                        <span>{{ preset.name }}</span>
                    </button>
                </div>
            </div>

            <!-- Bills Checklist -->
            <div v-else class="space-y-3">
                <div
                    v-for="bill in sortedBills"
                    :key="bill.id"
                    class="rounded-2xl border p-4 sm:p-5 transition-all flex flex-col sm:flex-row sm:items-center justify-between gap-4"
                    :class="[
                        !bill.is_active ? 'bg-muted/30 opacity-70' :
                        bill.is_paid ? 'bg-emerald-500/5 border-emerald-500/25' : 'bg-card hover:border-primary/40 shadow-2xs'
                    ]"
                >
                    <div class="flex items-start gap-3.5 min-w-0">
                        <div class="mt-0.5 shrink-0">
                            <CheckCircle2 v-if="bill.is_paid" class="w-6 h-6 text-emerald-500" />
                            <Circle v-else class="w-6 h-6 text-muted-foreground/50" />
                        </div>

                        <div class="min-w-0 space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3
                                    class="font-extrabold text-sm sm:text-base leading-tight"
                                    :class="bill.is_paid ? 'line-through text-muted-foreground' : 'text-foreground'"
                                >
                                    {{ bill.name }}
                                </h3>
                                <Badge
                                    v-if="bill.is_paid"
                                    class="bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30 text-[10px] font-extrabold"
                                >
                                    ✓ Lunas
                                </Badge>
                                <Badge
                                    v-else-if="!bill.is_active"
                                    variant="secondary"
                                    class="text-[10px] font-bold"
                                >
                                    Nonaktif
                                </Badge>
                                <Badge
                                    v-else-if="bill.due_day"
                                    variant="outline"
                                    class="text-[10px] font-bold text-amber-700 dark:text-amber-300 border-amber-500/30 bg-amber-500/10"
                                >
                                    Jatuh Tempo Tgl {{ bill.due_day }}
                                </Badge>
                                <Badge variant="secondary" class="text-[10px] font-semibold">
                                    {{ bill.category }}
                                </Badge>
                            </div>

                            <div class="flex items-center gap-3 flex-wrap text-xs text-muted-foreground">
                                <span v-if="bill.is_paid && bill.paid_transaction" class="text-emerald-700 dark:text-emerald-400 font-semibold">
                                    Dibayar {{ formatIDR(bill.paid_transaction.amount) }} via {{ bill.paid_transaction.wallet_name }} ({{ bill.paid_transaction.transaction_date }})
                                </span>
                                <template v-else>
                                    <span class="font-bold text-foreground">{{ formatIDR(bill.amount) }}</span>
                                    <span v-if="bill.wallet_name" class="inline-flex items-center gap-1">
                                        <Wallet class="w-3.5 h-3.5" />
                                        {{ bill.wallet_name }}
                                    </span>
                                </template>
                            </div>

                            <p v-if="bill.notes" class="text-[11px] text-muted-foreground">
                                {{ bill.notes }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 self-end sm:self-center">
                        <Button
                            v-if="bill.is_active && !bill.is_paid"
                            size="sm"
                            @click="openPayModal(bill)"
                            class="rounded-xl gap-1.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer"
                        >
                            <Check class="w-3.5 h-3.5 stroke-[3]" />
                            <span>Catat Bayar</span>
                        </Button>

                        <Button
                            variant="ghost"
                            size="icon"
                            class="h-8 w-8 rounded-lg text-muted-foreground hover:text-foreground cursor-pointer"
                            title="Edit biaya bulanan"
                            @click="openEditModal(bill)"
                        >
                            <Pencil class="w-4 h-4" />
                        </Button>

                        <Button
                            variant="ghost"
                            size="icon"
                            class="h-8 w-8 rounded-lg text-muted-foreground hover:text-destructive cursor-pointer"
                            title="Hapus biaya bulanan"
                            @click="deleteBill(bill)"
                        >
                            <Trash2 class="w-4 h-4" />
                        </Button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal: Tambah / Edit Biaya Bulanan -->
        <div
            v-if="isBillModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-background/80 backdrop-blur-xs"
            @click.self="closeBillModal"
        >
            <div class="w-full max-w-md bg-card text-card-foreground rounded-2xl border shadow-xl max-h-[92vh] flex flex-col">
                <div class="flex items-center justify-between p-4 sm:p-5 border-b">
                    <h3 class="font-extrabold text-base">
                        {{ editingBill ? 'Edit Biaya Bulanan' : 'Tambah Biaya Bulanan' }}
                    </h3>
                    <Button variant="ghost" size="icon" class="h-8 w-8 rounded-lg" @click="closeBillModal">
                        <X class="w-4 h-4" />
                    </Button>
                </div>

                <form @submit.prevent="submitBillForm" class="p-4 sm:p-5 space-y-4 overflow-y-auto">
                    <!-- Quick Presets (Create only) -->
                    <div v-if="!editingBill && presets.length > 0" class="space-y-1.5">
                        <Label class="text-[11px] font-bold text-muted-foreground flex items-center gap-1">
                            <Sparkles class="w-3 h-3 text-amber-500" />
                            <span>Pilih Cepat Template:</span>
                        </Label>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="preset in presets"
                                :key="preset.name"
                                type="button"
                                @click="applyPreset(preset)"
                                class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold bg-muted/40 hover:bg-primary/10 hover:border-primary/40 transition-all cursor-pointer"
                            >
                                {{ preset.name }}
                            </button>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold">Nama Tagihan / Biaya</Label>
                        <Input
                            v-model="billForm.name"
                            type="text"
                            placeholder="Contoh: Token Listrik, WiFi, Air PDAM"
                            required
                        />
                        <p v-if="billForm.errors.name" class="text-[11px] text-destructive">{{ billForm.errors.name }}</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold">Estimasi Nominal (Rp)</Label>
                            <Input
                                v-model="billForm.amount"
                                type="number"
                                min="0"
                                step="any"
                                placeholder="200000"
                                required
                            />
                            <p v-if="billForm.errors.amount" class="text-[11px] text-destructive">{{ billForm.errors.amount }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold">Tgl Jatuh Tempo (Opsional)</Label>
                            <Input
                                v-model="billForm.due_day"
                                type="number"
                                min="1"
                                max="31"
                                placeholder="1 - 31"
                            />
                            <p v-if="billForm.errors.due_day" class="text-[11px] text-destructive">{{ billForm.errors.due_day }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold">Kategori</Label>
                            <Input
                                v-model="billForm.category"
                                type="text"
                                placeholder="Tagihan & Utilitas"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold">Dompet Default</Label>
                            <select
                                v-model="billForm.wallet_id"
                                class="w-full h-9 rounded-md border border-input bg-transparent px-3 py-1 text-xs shadow-2xs"
                            >
                                <option value="">Pilih nanti...</option>
                                <option v-for="w in wallets" :key="w.id" :value="w.id">
                                    {{ w.name }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold">Catatan (Opsional)</Label>
                        <Input
                            v-model="billForm.notes"
                            type="text"
                            placeholder="No. meteran, ID pelanggan, dll"
                        />
                    </div>

                    <label v-if="editingBill" class="flex items-center gap-2 text-xs font-semibold cursor-pointer">
                        <input v-model="billForm.is_active" type="checkbox" class="rounded border-input" />
                        <span>Aktifkan tagihan ini di checklist bulanan</span>
                    </label>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <Button type="button" variant="outline" @click="closeBillModal">Batal</Button>
                        <Button type="submit" :disabled="billForm.processing" class="gap-1.5 font-bold">
                            <LoaderCircle v-if="billForm.processing" class="w-4 h-4 animate-spin" />
                            <span>{{ editingBill ? 'Simpan Perubahan' : 'Simpan Tagihan' }}</span>
                        </Button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal: 1-Click Catat Bayar -->
        <div
            v-if="isPayModalOpen && payingBill"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-background/80 backdrop-blur-xs"
            @click.self="closePayModal"
        >
            <div class="w-full max-w-md bg-card text-card-foreground rounded-2xl border shadow-xl">
                <div class="flex items-center justify-between p-4 sm:p-5 border-b">
                    <div>
                        <h3 class="font-extrabold text-base">Catat Pembayaran</h3>
                        <p class="text-xs text-muted-foreground mt-0.5">{{ payingBill.name }}</p>
                    </div>
                    <Button variant="ghost" size="icon" class="h-8 w-8 rounded-lg" @click="closePayModal">
                        <X class="w-4 h-4" />
                    </Button>
                </div>

                <form @submit.prevent="submitPayForm" class="p-4 sm:p-5 space-y-4">
                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold">Bayar dari Dompet</Label>
                        <select
                            v-model="payForm.wallet_id"
                            class="w-full h-9 rounded-md border border-input bg-transparent px-3 py-1 text-xs shadow-2xs"
                            required
                        >
                            <option value="" disabled>Pilih Dompet...</option>
                            <option v-for="w in wallets" :key="w.id" :value="w.id">
                                {{ w.name }} (Rp {{ Number(w.current_balance).toLocaleString('id-ID') }})
                            </option>
                        </select>
                        <p v-if="payForm.errors.wallet_id" class="text-[11px] text-destructive">{{ payForm.errors.wallet_id }}</p>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold">Nominal Dibayar (Rp)</Label>
                            <Input
                                v-model="payForm.amount"
                                type="number"
                                min="1"
                                step="any"
                                required
                            />
                            <p v-if="payForm.errors.amount" class="text-[11px] text-destructive">{{ payForm.errors.amount }}</p>
                        </div>

                        <div class="space-y-1.5">
                            <Label class="text-xs font-semibold">Tanggal Bayar</Label>
                            <Input
                                v-model="payForm.transaction_date"
                                type="date"
                                required
                            />
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label class="text-xs font-semibold">Catatan Tambahan (Opsional)</Label>
                        <Input
                            v-model="payForm.notes"
                            type="text"
                            placeholder="Contoh: Via m-banking / admin 2.500"
                        />
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <Button type="button" variant="outline" @click="closePayModal">Batal</Button>
                        <Button
                            type="submit"
                            :disabled="payForm.processing"
                            class="gap-1.5 font-bold bg-emerald-600 hover:bg-emerald-700 text-white"
                        >
                            <LoaderCircle v-if="payForm.processing" class="w-4 h-4 animate-spin" />
                            <Check v-else class="w-4 h-4 stroke-[3]" />
                            <span>Catat & Tandai Lunas</span>
                        </Button>
                    </div>
                </form>
            </div>
        </div>
    </DashboardLayout>
</template>
