<script setup>
import { ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import {
    ClipboardList,
    Settings,
    Layers,
    MessageCircle,
    ChevronRight,
    Clock,
    CreditCard,
    CheckCircle2,
    Wrench,
    BellRing,
    Check,
    XCircle,
    Search,
    X,
    ArrowUpDown,
} from 'lucide-vue-next';

const props = defineProps({
    orders: { type: Object, required: true },
    stats: { type: Object, required: true },
    serviceOptions: { type: Array, default: () => [] },
    currentFilter: { type: String, default: 'all' },
    currentSearch: { type: String, default: '' },
    currentSort: { type: String, default: 'priority' },
    currentServiceId: { type: String, default: '' },
    currentMode: { type: String, default: 'all' },
    isSuperadmin: { type: Boolean, default: false },
});

const page = usePage();
const searchQuery = ref(props.currentSearch || '');
const selectedSort = ref(props.currentSort || 'priority');
const selectedServiceId = ref(props.currentServiceId || '');
const selectedMode = ref(props.currentMode || 'all');
let searchTimer = null;

const modeOptions = [
    { key: 'all', label: 'Semua Tipe Layanan' },
    { key: 'workshop', label: 'Fisik / Workshop (Servis & Cuci)' },
    { key: 'onsite', label: 'Panggilan ke Lokasi (Home Service)' },
    { key: 'point_to_point', label: 'Kurir / Pengiriman' },
    { key: 'creative', label: 'Karya & Desain Digital' },
    { key: 'digital_instant', label: 'Produk Digital Instan' },
];

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const filters = [
    { key: 'all', label: 'Semua' },
    { key: 'unread_chat', label: 'Chat Baru' },
    { key: 'chatting', label: 'Diskusi' },
    { key: 'pending_review', label: 'Perlu ACC' },
    { key: 'pending_payment_verification', label: 'Cek Bayar' },
    { key: 'in_progress', label: 'Dikerjakan' },
    { key: 'completed', label: 'Selesai' },
];

const sortOptions = [
    { key: 'priority', label: 'Prioritas (Chat Baru di Atas)' },
    { key: 'latest_activity', label: 'Terakhir Membalas / Dibalas' },
    { key: 'waiting_admin', label: 'Menunggu Balasan Admin' },
    { key: 'oldest', label: 'Antrean Terawal (Order Terlama)' },
    { key: 'newest', label: 'Order Terbaru' },
];

const navigateWithParams = (overrides = {}) => {
    const params = {
        status: overrides.status ?? props.currentFilter,
        q: overrides.q !== undefined ? overrides.q : searchQuery.value.trim(),
        sort: overrides.sort ?? selectedSort.value,
        service_id: overrides.service_id !== undefined ? overrides.service_id : selectedServiceId.value,
        mode: overrides.mode !== undefined ? overrides.mode : selectedMode.value,
    };

    if (!params.q) delete params.q;
    if (params.status === 'all') delete params.status;
    if (params.sort === 'priority') delete params.sort;
    if (!params.service_id) delete params.service_id;
    if (params.mode === 'all') delete params.mode;

    router.get(route('solution.admin.orders.index'), params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const applyFilter = (key) => navigateWithParams({ status: key });
const applySort = () => navigateWithParams({ sort: selectedSort.value });
const applySpecificFilters = () =>
    navigateWithParams({ service_id: selectedServiceId.value, mode: selectedMode.value });

const resetAllFilters = () => {
    searchQuery.value = '';
    selectedSort.value = 'priority';
    selectedServiceId.value = '';
    selectedMode.value = 'all';
    navigateWithParams({ status: 'all', q: '', sort: 'priority', service_id: '', mode: 'all' });
};

watch(searchQuery, (val) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        navigateWithParams({ q: val.trim() });
    }, 350);
});

const clearSearch = () => {
    searchQuery.value = '';
    navigateWithParams({ q: '' });
};

const getInitials = (name) => {
    return (
        String(name || 'P')
            .split(' ')
            .map((n) => n[0])
            .join('')
            .substring(0, 2)
            .toUpperCase() || 'P'
    );
};

const fallbackSteps = ['Diskusi', 'ACC & Bayar', 'Dikerjakan', 'Selesai'];

const getOrderSteps = (item) => {
    return Array.isArray(item.workflow_steps) && item.workflow_steps.length > 0
        ? item.workflow_steps
        : fallbackSteps;
};

const getStepState = (item, idx) => {
    const steps = getOrderSteps(item);
    const current = item.status === 'completed' ? steps.length : Number(item.current_step_index || 0);
    if (idx < current) return 'done';
    if (idx === current) return 'current';
    return 'upcoming';
};

const getProgressPercent = (item) => {
    const steps = getOrderSteps(item);
    if (item.status === 'completed') return 100;
    const current = Number(item.current_step_index || 0);
    return Math.min(100, Math.round((current / Math.max(1, steps.length)) * 100));
};

const paymentBadge = (p) => {
    if (p === 'paid') return { label: 'Lunas', class: 'bg-emerald-600 text-white' };
    if (p === 'pending_verification') return { label: 'Cek Bukti Bayar', class: 'bg-sky-600 text-white' };
    if (p === 'cod_pending') {
        return { label: 'COD', class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30' };
    }
    return null;
};
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        title="Admin Sirkelta Solution"
    >
        <div class="max-w-5xl mx-auto space-y-5">
            <!-- Header & Admin Shortcuts -->
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-4 border-b">
                <div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-foreground">
                        Pesanan Masuk
                    </h1>
                    <p class="text-xs sm:text-sm text-muted-foreground mt-0.5">
                        Cari pesanan, urutkan antrean, pantau progres tahapan, dan balas chat pelanggan.
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <Link :href="route('solution.admin.services.index')">
                        <Button variant="outline" size="sm" class="text-xs font-bold gap-1.5 rounded-xl cursor-pointer">
                            <Layers class="w-3.5 h-3.5 text-primary" />
                            <span>Katalog & Form</span>
                        </Button>
                    </Link>

                    <Link v-if="isSuperadmin" :href="route('solution.admin.settings')">
                        <Button size="sm" class="text-xs font-bold gap-1.5 rounded-xl cursor-pointer">
                            <Settings class="w-3.5 h-3.5" />
                            <span>Pengaturan</span>
                        </Button>
                    </Link>
                </div>
            </div>

            <!-- Unread Chat Alert Banner -->
            <div
                v-if="(stats.unread_chats || 0) > 0"
                class="p-3.5 rounded-2xl border-2 border-rose-500/45 bg-rose-500/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-3"
            >
                <div class="flex items-center gap-3">
                    <div class="relative h-9 w-9 rounded-xl bg-rose-500 text-white flex items-center justify-center shrink-0">
                        <BellRing class="w-4 h-4" />
                        <span class="absolute -top-1 -right-1 flex h-2.5 w-2.5">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-rose-600 border-2 border-background"></span>
                        </span>
                    </div>
                    <div>
                        <p class="text-xs sm:text-sm font-extrabold text-foreground">
                            {{ stats.unread_chats }} pesanan punya chat baru yang belum dibalas
                        </p>
                        <p class="text-[11px] text-muted-foreground">
                            Otomatis diprioritaskan paling atas agar cepat ditanggapi.
                        </p>
                    </div>
                </div>

                <Button
                    v-if="currentFilter !== 'unread_chat'"
                    type="button"
                    size="sm"
                    class="bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold rounded-xl gap-1.5 cursor-pointer shrink-0 h-8"
                    @click="applyFilter('unread_chat')"
                >
                    <MessageCircle class="w-3.5 h-3.5" />
                    <span>Lihat Chat Baru</span>
                </Button>
            </div>

            <!-- Compact Stat Summary (Clickable Quick-Filters) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <button
                    type="button"
                    class="text-left cursor-pointer group"
                    @click="applyFilter(currentFilter === 'pending_review' ? 'all' : 'pending_review')"
                >
                    <Card
                        class="rounded-2xl shadow-2xs transition-all group-hover:border-amber-500/50"
                        :class="currentFilter === 'pending_review' ? 'border-amber-500 ring-1 ring-amber-500/30 bg-amber-500/[0.04]' : ''"
                    >
                        <CardContent class="p-3.5 flex items-center gap-3">
                            <div class="h-9 w-9 rounded-xl bg-amber-500/15 text-amber-600 flex items-center justify-center shrink-0">
                                <Clock class="w-4 h-4" />
                            </div>
                            <div>
                                <span class="text-[11px] text-muted-foreground font-semibold">Perlu ACC</span>
                                <div class="text-lg font-black text-foreground leading-tight tabular-nums">{{ stats.pending_review }}</div>
                            </div>
                        </CardContent>
                    </Card>
                </button>

                <button
                    type="button"
                    class="text-left cursor-pointer group"
                    @click="applyFilter(currentFilter === 'pending_payment_verification' ? 'all' : 'pending_payment_verification')"
                >
                    <Card
                        class="rounded-2xl shadow-2xs transition-all group-hover:border-sky-500/50"
                        :class="currentFilter === 'pending_payment_verification' ? 'border-sky-500 ring-1 ring-sky-500/30 bg-sky-500/[0.04]' : ''"
                    >
                        <CardContent class="p-3.5 flex items-center gap-3">
                            <div class="h-9 w-9 rounded-xl bg-sky-500/15 text-sky-600 flex items-center justify-center shrink-0">
                                <CreditCard class="w-4 h-4" />
                            </div>
                            <div>
                                <span class="text-[11px] text-muted-foreground font-semibold">Cek Bayar</span>
                                <div class="text-lg font-black text-foreground leading-tight tabular-nums">{{ stats.pending_verification }}</div>
                            </div>
                        </CardContent>
                    </Card>
                </button>

                <button
                    type="button"
                    class="text-left cursor-pointer group"
                    @click="applyFilter(currentFilter === 'in_progress' ? 'all' : 'in_progress')"
                >
                    <Card
                        class="rounded-2xl shadow-2xs transition-all group-hover:border-primary/50"
                        :class="currentFilter === 'in_progress' ? 'border-primary ring-1 ring-primary/30 bg-primary/[0.04]' : ''"
                    >
                        <CardContent class="p-3.5 flex items-center gap-3">
                            <div class="h-9 w-9 rounded-xl bg-primary/15 text-primary flex items-center justify-center shrink-0">
                                <Wrench class="w-4 h-4" />
                            </div>
                            <div>
                                <span class="text-[11px] text-muted-foreground font-semibold">Berjalan</span>
                                <div class="text-lg font-black text-foreground leading-tight tabular-nums">{{ stats.in_progress }}</div>
                            </div>
                        </CardContent>
                    </Card>
                </button>

                <button
                    type="button"
                    class="text-left cursor-pointer group"
                    @click="applyFilter(currentFilter === 'completed' ? 'all' : 'completed')"
                >
                    <Card
                        class="rounded-2xl shadow-2xs transition-all group-hover:border-emerald-500/50"
                        :class="currentFilter === 'completed' ? 'border-emerald-500 ring-1 ring-emerald-500/30 bg-emerald-500/[0.04]' : ''"
                    >
                        <CardContent class="p-3.5 flex items-center gap-3">
                            <div class="h-9 w-9 rounded-xl bg-emerald-500/15 text-emerald-600 flex items-center justify-center shrink-0">
                                <CheckCircle2 class="w-4 h-4" />
                            </div>
                            <div>
                                <span class="text-[11px] text-muted-foreground font-semibold">Selesai</span>
                                <div class="text-lg font-black text-foreground leading-tight tabular-nums">{{ stats.completed }}</div>
                            </div>
                        </CardContent>
                    </Card>
                </button>
            </div>

            <!-- Smart Search + Specific Type/Service Filters + Sort Bar (Unified Panel) -->
            <div class="rounded-2xl border bg-card/80 p-3.5 shadow-2xs space-y-2.5">
                <div class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-center">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-muted-foreground absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <Input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nomor order (SOL-...), nama customer, WA, atau jenis layanan..."
                            class="pl-10 pr-9 h-10 rounded-xl bg-card text-xs sm:text-sm"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                            @click="clearSearch"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="relative sm:w-60 shrink-0">
                        <ArrowUpDown class="w-3.5 h-3.5 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <select
                            v-model="selectedSort"
                            class="w-full h-10 pl-9 pr-3 rounded-xl border border-input bg-card text-xs font-bold text-foreground focus:outline-none focus:ring-2 focus:ring-primary/30 cursor-pointer"
                            @change="applySort"
                        >
                            <option v-for="opt in sortOptions" :key="opt.key" :value="opt.key">
                                {{ opt.label }}
                            </option>
                        </select>
                    </div>
                </div>

                <!-- Specific Service & Type Filters -->
                <div class="flex flex-col sm:flex-row gap-2 items-stretch sm:items-center">
                    <select
                        v-model="selectedMode"
                        class="h-9 px-3 rounded-xl border border-input bg-card text-xs font-semibold text-foreground focus:outline-none focus:ring-2 focus:ring-primary/30 cursor-pointer sm:w-56"
                        @change="applySpecificFilters"
                    >
                        <option v-for="m in modeOptions" :key="m.key" :value="m.key">
                            {{ m.label }}
                        </option>
                    </select>

                    <select
                        v-model="selectedServiceId"
                        class="h-9 px-3 rounded-xl border border-input bg-card text-xs font-semibold text-foreground focus:outline-none focus:ring-2 focus:ring-primary/30 cursor-pointer flex-1 sm:max-w-xs"
                        @change="applySpecificFilters"
                    >
                        <option value="">Semua Nama Layanan / Produk</option>
                        <option v-for="srv in serviceOptions" :key="srv.id" :value="String(srv.id)">
                            {{ srv.name }} ({{ srv.category }})
                        </option>
                    </select>

                    <Button
                        v-if="selectedMode !== 'all' || selectedServiceId || searchQuery || currentFilter !== 'all'"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-9 px-3 text-xs font-bold text-muted-foreground hover:text-foreground cursor-pointer shrink-0"
                        @click="resetAllFilters"
                    >
                        Reset Filter
                    </Button>
                </div>

                <!-- Filter Pills -->
                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 pt-0.5">
                    <button
                        v-for="f in filters"
                        :key="f.key"
                        type="button"
                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold whitespace-nowrap border cursor-pointer transition-all"
                        :class="
                            currentFilter === f.key
                                ? 'bg-foreground text-background border-foreground'
                                : f.key === 'unread_chat' && (stats.unread_chats || 0) > 0
                                  ? 'bg-rose-500/10 text-rose-700 dark:text-rose-300 border-rose-500/40 hover:bg-rose-500/20'
                                  : 'bg-card text-muted-foreground border-border hover:text-foreground'
                        "
                        @click="applyFilter(f.key)"
                    >
                        <span>{{ f.label }}</span>
                        <span
                            v-if="f.key === 'unread_chat' && (stats.unread_chats || 0) > 0"
                            class="px-1.5 rounded-full text-[10px] font-extrabold bg-rose-600 text-white"
                        >
                            {{ stats.unread_chats }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- Actionable & Clean Orders List -->
            <div v-if="(orders.data || []).length > 0" class="space-y-3">
                <Link
                    v-for="item in orders.data"
                    :key="item.id"
                    :href="route('solution.admin.orders.show', item.id)"
                    class="block group"
                >
                    <Card
                        class="rounded-2xl transition-all duration-200 hover:-translate-y-0.5"
                        :class="
                            item.unread_customer_messages > 0
                                ? 'border-2 border-emerald-500/70 bg-emerald-500/[0.04] shadow-md shadow-emerald-500/10 hover:border-emerald-500'
                                : 'border border-border/80 hover:border-primary/50 hover:shadow-sm shadow-2xs'
                        "
                    >
                        <CardContent class="p-4 sm:p-5 space-y-3.5">
                            <!-- Row 1: Who ordered + What service + Small Order Number + Status Pills -->
                            <div class="flex items-start justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div
                                        class="h-10 w-10 rounded-full flex items-center justify-center text-xs font-extrabold shrink-0 shadow-2xs"
                                        :class="
                                            item.unread_customer_messages > 0
                                                ? 'bg-emerald-600 text-white'
                                                : 'bg-primary/10 text-primary'
                                        "
                                    >
                                        {{ getInitials(item.customer_name) }}
                                    </div>

                                    <div class="min-w-0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-sm font-extrabold text-foreground truncate">
                                                {{ item.customer_name }}
                                            </span>
                                            <span class="text-xs text-muted-foreground">pesan</span>
                                            <span class="text-sm font-extrabold text-primary group-hover:underline truncate">
                                                {{ item.service_name }}
                                            </span>
                                        </div>
                                        <p class="text-[10px] text-muted-foreground font-mono mt-0.5">
                                            {{ item.order_number }} • {{ item.last_message_at || item.created_at }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-1.5 shrink-0 flex-wrap justify-end">
                                    <span
                                        v-if="item.unread_customer_messages > 0"
                                        class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-600 text-white shadow-xs"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                                        {{ item.unread_customer_messages }} Chat Baru
                                    </span>

                                    <Badge
                                        v-if="paymentBadge(item.payment_status)"
                                        :class="paymentBadge(item.payment_status).class"
                                        class="text-[10px] font-bold"
                                    >
                                        {{ paymentBadge(item.payment_status).label }}
                                    </Badge>
                                </div>
                            </div>

                            <!-- Row 2: Visual Progress Bubbles + Sleek Progress Meter -->
                            <div
                                v-if="item.status === 'cancelled'"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-destructive px-2.5 py-1 rounded-lg bg-destructive/10"
                            >
                                <XCircle class="w-3.5 h-3.5" />
                                <span class="line-through">Pesanan Dibatalkan</span>
                            </div>
                            <div
                                v-else
                                class="rounded-xl bg-muted/35 border border-border/50 p-3 space-y-2"
                            >
                                <div class="flex items-center flex-wrap gap-x-2 gap-y-1.5">
                                    <div
                                        v-for="(label, idx) in getOrderSteps(item)"
                                        :key="idx"
                                        class="inline-flex items-center gap-1 text-[11px]"
                                    >
                                        <template v-if="getStepState(item, idx) === 'done'">
                                            <span class="w-3.5 h-3.5 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                                <Check class="w-2.5 h-2.5 stroke-[3]" />
                                            </span>
                                            <span class="line-through text-muted-foreground/75 font-medium">{{ label }}</span>
                                        </template>

                                        <template v-else-if="getStepState(item, idx) === 'current'">
                                            <span class="relative flex h-2 w-2 shrink-0">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-60"></span>
                                                <span class="relative inline-flex rounded-full h-2 w-2 bg-primary"></span>
                                            </span>
                                            <span class="font-extrabold text-primary">{{ label }}</span>
                                        </template>

                                        <template v-else>
                                            <span class="w-1.5 h-1.5 rounded-full border border-muted-foreground/40 shrink-0"></span>
                                            <span class="text-muted-foreground/60">{{ label }}</span>
                                        </template>

                                        <span v-if="idx < getOrderSteps(item).length - 1" class="text-border ml-0.5">›</span>
                                    </div>
                                </div>

                                <!-- Thin Progress Bar -->
                                <div class="flex items-center gap-2.5">
                                    <div class="flex-1 h-1.5 rounded-full bg-muted overflow-hidden">
                                        <div
                                            class="h-full rounded-full transition-all duration-300"
                                            :class="item.status === 'completed' ? 'bg-emerald-500' : 'bg-primary'"
                                            :style="{ width: `${getProgressPercent(item)}%` }"
                                        ></div>
                                    </div>
                                    <span class="text-[10px] font-bold text-muted-foreground tabular-nums shrink-0">
                                        {{ getProgressPercent(item) }}%
                                    </span>
                                </div>
                            </div>

                            <!-- Row 3: Last Chat Preview (Actual Human Chat + Sender + Turn Tag) & Action CTA -->
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                <div
                                    v-if="item.last_message_preview"
                                    class="text-xs rounded-xl px-3 py-2 border flex items-center gap-2 min-w-0 flex-1"
                                    :class="
                                        item.unread_customer_messages > 0
                                            ? 'bg-card border-emerald-500/45 text-foreground shadow-2xs'
                                            : 'bg-muted/20 border-border/50 text-muted-foreground'
                                    "
                                >
                                    <MessageCircle
                                        class="w-3.5 h-3.5 shrink-0"
                                        :class="item.unread_customer_messages > 0 ? 'text-emerald-600' : 'text-muted-foreground/70'"
                                    />
                                    <span
                                        class="font-extrabold shrink-0"
                                        :class="item.last_message_sender_role === 'customer' ? 'text-foreground' : 'text-primary'"
                                    >
                                        {{ item.last_message_sender }}:
                                    </span>
                                    <span class="truncate flex-1" :class="item.unread_customer_messages > 0 ? 'font-semibold text-foreground' : ''">
                                        {{ item.last_message_preview }}
                                    </span>
                                    <span
                                        v-if="item.last_message_sender_role === 'customer' && !item.is_chat_closed"
                                        class="hidden md:inline-flex px-2 py-0.5 rounded-full text-[9px] font-extrabold bg-amber-500/15 text-amber-700 dark:text-amber-300 shrink-0"
                                    >
                                        Menunggu balasan
                                    </span>
                                    <span
                                        v-else-if="item.last_message_sender_role === 'admin' && !item.is_chat_closed"
                                        class="hidden md:inline-flex px-2 py-0.5 rounded-full text-[9px] font-bold bg-primary/10 text-primary shrink-0"
                                    >
                                        Sudah dibalas
                                    </span>
                                </div>

                                <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                                    <span class="text-xs sm:text-sm font-black text-foreground tabular-nums">
                                        {{ item.total_amount > 0 ? formatRupiah(item.total_amount) : 'Belum ada tagihan' }}
                                    </span>

                                    <span
                                        class="inline-flex items-center gap-1 px-3.5 py-2 rounded-xl text-xs font-bold transition-all"
                                        :class="
                                            item.unread_customer_messages > 0
                                                ? 'bg-emerald-600 text-white shadow-xs group-hover:bg-emerald-700'
                                                : 'bg-muted/60 text-foreground group-hover:bg-primary group-hover:text-primary-foreground'
                                        "
                                    >
                                        <span>{{ item.unread_customer_messages > 0 ? 'Balas Chat' : 'Proses' }}</span>
                                        <ChevronRight class="w-3.5 h-3.5" />
                                    </span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </Link>
            </div>

            <div v-else class="rounded-2xl border bg-card p-12 text-center space-y-2">
                <ClipboardList class="w-8 h-8 text-muted-foreground mx-auto" />
                <h3 class="text-sm font-bold text-foreground">Pesanan Tidak Ditemukan</h3>
                <p class="text-xs text-muted-foreground">Coba ubah kata kunci pencarian atau filter status lainnya.</p>
            </div>
        </div>
    </DashboardLayout>
</template>
