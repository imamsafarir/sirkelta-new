<script setup>
import { ref, computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import {
    ShoppingBag,
    ArrowLeft,
    MessageCircle,
    ChevronRight,
    ChevronDown,
    Sparkles,
    Star,
    Lock,
    Check,
    XCircle,
    Search,
    X,
    ArrowUpDown,
} from 'lucide-vue-next';

const props = defineProps({
    orders: { type: Array, default: () => [] },
    isManager: { type: Boolean, default: false },
});

const page = usePage();
const searchQuery = ref('');
const selectedSort = ref('priority');
const selectedMode = ref('all');
const selectedServiceName = ref('all');
const selectedStatusTab = ref('all');
const showClosedChats = ref(false);

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const sortOptions = [
    { key: 'priority', label: 'Prioritas (Chat Baru di Atas)' },
    { key: 'latest_activity', label: 'Terakhir Chat / Update' },
    { key: 'newest', label: 'Pesanan Terbaru' },
    { key: 'oldest', label: 'Pesanan Terlama' },
];

const modeOptions = [
    { key: 'all', label: 'Semua Tipe Layanan' },
    { key: 'workshop', label: 'Fisik / Workshop (Servis & Cuci)' },
    { key: 'onsite', label: 'Panggilan ke Lokasi (Home Service)' },
    { key: 'point_to_point', label: 'Kurir / Pengiriman' },
    { key: 'creative', label: 'Karya & Desain Digital' },
    { key: 'digital_instant', label: 'Produk Digital Instan' },
];

const statusTabs = [
    { key: 'all', label: 'Semua' },
    { key: 'unread', label: 'Chat Baru' },
    { key: 'can_pay', label: 'Siap Dibayar' },
    { key: 'in_progress', label: 'Diproses' },
    { key: 'completed', label: 'Selesai' },
];

const uniqueServiceNames = computed(() => {
    const names = new Set(props.orders.map((o) => o.service_name).filter(Boolean));
    return Array.from(names).sort();
});

const hasActiveFilter = computed(
    () =>
        searchQuery.value.trim().length > 0 ||
        selectedMode.value !== 'all' ||
        selectedServiceName.value !== 'all' ||
        selectedStatusTab.value !== 'all'
);

const resetFilters = () => {
    searchQuery.value = '';
    selectedMode.value = 'all';
    selectedServiceName.value = 'all';
    selectedStatusTab.value = 'all';
    selectedSort.value = 'priority';
};

const filteredAndSortedOrders = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const list = props.orders.filter((o) => {
        if (selectedMode.value !== 'all' && o.fulfillment_mode !== selectedMode.value) return false;
        if (selectedServiceName.value !== 'all' && o.service_name !== selectedServiceName.value) return false;
        if (selectedStatusTab.value === 'unread' && !(o.unread_messages_count > 0)) return false;
        if (selectedStatusTab.value === 'can_pay' && !o.can_pay) return false;
        if (selectedStatusTab.value === 'in_progress' && (o.is_chat_closed || o.status === 'completed')) return false;
        if (selectedStatusTab.value === 'completed' && o.status !== 'completed') return false;
        if (!q) return true;
        return (
            (o.service_name || '').toLowerCase().includes(q) ||
            (o.service_category || '').toLowerCase().includes(q) ||
            (o.order_number || '').toLowerCase().includes(q) ||
            (o.last_message_preview || '').toLowerCase().includes(q)
        );
    });

    return [...list].sort((a, b) => {
        if (selectedSort.value === 'latest_activity') {
            return (b.last_activity_ts || 0) - (a.last_activity_ts || 0);
        }
        if (selectedSort.value === 'newest') {
            return (b.created_ts || 0) - (a.created_ts || 0);
        }
        if (selectedSort.value === 'oldest') {
            return (a.created_ts || 0) - (b.created_ts || 0);
        }
        // priority: unread first, then latest activity
        const unreadDiff = (b.unread_messages_count > 0 ? 1 : 0) - (a.unread_messages_count > 0 ? 1 : 0);
        if (unreadDiff !== 0) return unreadDiff;
        return (b.last_activity_ts || 0) - (a.last_activity_ts || 0);
    });
});

const activeChats = computed(() => filteredAndSortedOrders.value.filter((o) => !o.is_chat_closed));
const closedChats = computed(() => filteredAndSortedOrders.value.filter((o) => o.is_chat_closed));
const unratedClosedCount = computed(() => closedChats.value.filter((o) => o.can_rate).length);
const isSearching = computed(() => hasActiveFilter.value);

const fallbackSteps = ['Diskusi & Form', 'ACC & Bayar', 'Dikerjakan', 'Selesai'];

const getOrderSteps = (order) => {
    return Array.isArray(order.workflow_steps) && order.workflow_steps.length > 0
        ? order.workflow_steps
        : fallbackSteps;
};

const getStepState = (order, idx) => {
    const steps = getOrderSteps(order);
    const current = order.status === 'completed' ? steps.length : Number(order.current_step_index || 0);
    if (idx < current) return 'done';
    if (idx === current) return 'current';
    return 'upcoming';
};

const getProgressPercent = (order) => {
    const steps = getOrderSteps(order);
    if (order.status === 'completed') return 100;
    const current = Number(order.current_step_index || 0);
    return Math.min(100, Math.round((current / Math.max(1, steps.length)) * 100));
};

const paymentBadge = (order) => {
    if (order.payment_status === 'paid') return { label: 'Lunas', class: 'bg-emerald-600 text-white' };
    if (order.payment_status === 'pending_verification') return { label: 'Verifikasi Bayar', class: 'bg-sky-600 text-white' };
    if (order.payment_status === 'cod_pending') {
        return { label: 'COD', class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30' };
    }
    if (order.can_pay) return { label: 'Siap Dibayar', class: 'bg-amber-500 text-white' };
    return null;
};
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        title="Pesanan Saya - Sirkelta Solution"
    >
        <div class="max-w-5xl mx-auto space-y-5">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b">
                <div>
                    <Link
                        :href="route('solution.catalog')"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" />
                        <span>Kembali ke Katalog</span>
                    </Link>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-foreground mt-1">
                        Pesanan & Live Chat Saya
                    </h1>
                    <p class="text-xs text-muted-foreground mt-0.5">
                        Pantau progres setiap layanan dan buka ruang chat realtime bersama tim kami.
                    </p>
                </div>

                <Link :href="route('solution.catalog')">
                    <Button size="sm" class="text-xs font-bold gap-1.5 rounded-xl cursor-pointer">
                        <Sparkles class="w-3.5 h-3.5" />
                        <span>Pesan Layanan Baru</span>
                    </Button>
                </Link>
            </div>

            <!-- Smart Search + Specific Type/Service Filters + Sort Bar (Unified Panel) -->
            <div v-if="orders.length > 0" class="rounded-2xl border bg-card/80 p-3.5 shadow-2xs space-y-2.5">
                <div class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-center">
                    <div class="relative flex-1">
                        <Search class="w-4 h-4 text-muted-foreground absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <Input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nomor transaksi (SOL-...), nama layanan, atau isi chat..."
                            class="pl-10 pr-9 h-10 rounded-xl bg-card text-xs sm:text-sm"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                            @click="searchQuery = ''"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <div class="relative sm:w-60 shrink-0">
                        <ArrowUpDown class="w-3.5 h-3.5 text-muted-foreground absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <select
                            v-model="selectedSort"
                            class="w-full h-10 pl-9 pr-3 rounded-xl border border-input bg-card text-xs font-bold text-foreground focus:outline-none focus:ring-2 focus:ring-primary/30 cursor-pointer"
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
                    >
                        <option v-for="m in modeOptions" :key="m.key" :value="m.key">
                            {{ m.label }}
                        </option>
                    </select>

                    <select
                        v-model="selectedServiceName"
                        class="h-9 px-3 rounded-xl border border-input bg-card text-xs font-semibold text-foreground focus:outline-none focus:ring-2 focus:ring-primary/30 cursor-pointer flex-1 sm:max-w-xs"
                    >
                        <option value="all">Semua Nama Layanan / Produk</option>
                        <option v-for="name in uniqueServiceNames" :key="name" :value="name">
                            {{ name }}
                        </option>
                    </select>

                    <Button
                        v-if="hasActiveFilter"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-9 px-3 text-xs font-bold text-muted-foreground hover:text-foreground cursor-pointer shrink-0"
                        @click="resetFilters"
                    >
                        Reset Filter
                    </Button>
                </div>

                <!-- Quick Status Filter Pills -->
                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                    <button
                        v-for="tab in statusTabs"
                        :key="tab.key"
                        type="button"
                        class="px-3 py-1 rounded-full text-xs font-bold whitespace-nowrap border cursor-pointer transition-all"
                        :class="
                            selectedStatusTab === tab.key
                                ? 'bg-foreground text-background border-foreground'
                                : 'bg-card text-muted-foreground border-border hover:text-foreground'
                        "
                        @click="selectedStatusTab = tab.key"
                    >
                        {{ tab.label }}
                    </button>
                </div>
            </div>

            <template v-if="filteredAndSortedOrders.length > 0">
                <!-- Active Realtime Chats -->
                <div v-if="activeChats.length > 0" class="space-y-3">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h2 class="text-xs font-extrabold uppercase tracking-wider text-foreground">
                            Pesanan Aktif ({{ activeChats.length }})
                        </h2>
                    </div>

                    <Link
                        v-for="order in activeChats"
                        :key="order.id"
                        :href="route('solution.orders.show', order.id)"
                        class="block group"
                    >
                        <Card
                            class="rounded-2xl transition-all duration-200 hover:-translate-y-0.5"
                            :class="
                                order.unread_messages_count > 0
                                    ? 'border-2 border-emerald-500/70 bg-emerald-500/[0.04] shadow-md shadow-emerald-500/10 hover:border-emerald-500'
                                    : 'border border-border/80 hover:border-primary/50 hover:shadow-sm shadow-2xs'
                            "
                        >
                            <CardContent class="p-4 sm:p-5 space-y-3.5">
                                <!-- Row 1: Service Title + Small Transaction Number + Unread / Payment Pills -->
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <h3 class="text-sm sm:text-base font-extrabold text-foreground group-hover:text-primary transition-colors truncate">
                                            {{ order.service_name }}
                                        </h3>
                                        <p class="text-[10px] text-muted-foreground font-mono mt-0.5">
                                            {{ order.order_number }} • {{ order.last_message_at || order.created_at }}
                                        </p>
                                    </div>

                                    <div class="flex items-center gap-1.5 shrink-0 flex-wrap justify-end">
                                        <span
                                            v-if="order.unread_messages_count > 0"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-600 text-white shadow-xs"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-ping"></span>
                                            {{ order.unread_messages_count }} Chat Baru
                                        </span>

                                        <span
                                            v-if="order.can_submit_form"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-primary text-primary-foreground"
                                        >
                                            Form Siap Diisi
                                        </span>

                                        <Badge
                                            v-if="paymentBadge(order)"
                                            :class="paymentBadge(order).class"
                                            class="text-[10px] font-bold"
                                        >
                                            {{ paymentBadge(order).label }}
                                        </Badge>
                                    </div>
                                </div>

                                <!-- Row 2: Visual Progress Bubbles (Crossed Out when Done) + Sleek Progress Bar -->
                                <div class="rounded-xl bg-muted/35 border border-border/50 p-3 space-y-2">
                                    <div class="flex items-center flex-wrap gap-x-2 gap-y-1.5">
                                        <div
                                            v-for="(label, idx) in getOrderSteps(order)"
                                            :key="idx"
                                            class="inline-flex items-center gap-1 text-[11px]"
                                        >
                                            <template v-if="getStepState(order, idx) === 'done'">
                                                <span class="w-3.5 h-3.5 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                                    <Check class="w-2.5 h-2.5 stroke-[3]" />
                                                </span>
                                                <span class="line-through text-muted-foreground/75 font-medium">{{ label }}</span>
                                            </template>

                                            <template v-else-if="getStepState(order, idx) === 'current'">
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

                                            <span v-if="idx < getOrderSteps(order).length - 1" class="text-border ml-0.5">›</span>
                                        </div>
                                    </div>

                                    <div class="flex items-center gap-2.5">
                                        <div class="flex-1 h-1.5 rounded-full bg-muted overflow-hidden">
                                            <div
                                                class="h-full rounded-full bg-primary transition-all duration-300"
                                                :style="{ width: `${getProgressPercent(order)}%` }"
                                            ></div>
                                        </div>
                                        <span class="text-[10px] font-bold text-muted-foreground tabular-nums shrink-0">
                                            {{ getProgressPercent(order) }}%
                                        </span>
                                    </div>
                                </div>

                                <!-- Row 3: Last Chat Preview with Sender + Total & Open Chat CTA -->
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                    <div
                                        v-if="order.last_message_preview"
                                        class="text-xs rounded-xl px-3 py-2 border flex items-center gap-2 min-w-0 flex-1"
                                        :class="
                                            order.unread_messages_count > 0
                                                ? 'bg-card border-emerald-500/45 text-foreground shadow-2xs'
                                                : 'bg-muted/20 border-border/50 text-muted-foreground'
                                        "
                                    >
                                        <MessageCircle
                                            class="w-3.5 h-3.5 shrink-0"
                                            :class="order.unread_messages_count > 0 ? 'text-emerald-600' : 'text-muted-foreground/70'"
                                        />
                                        <span
                                            class="font-extrabold shrink-0"
                                            :class="order.last_message_sender_role === 'admin' ? 'text-primary' : 'text-foreground'"
                                        >
                                            {{ order.last_message_sender || 'Chat' }}:
                                        </span>
                                        <span class="truncate flex-1" :class="order.unread_messages_count > 0 ? 'font-semibold text-foreground' : ''">
                                            {{ order.last_message_preview }}
                                        </span>
                                    </div>

                                    <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                                        <span class="text-xs sm:text-sm font-black text-foreground tabular-nums">
                                            {{ order.total_amount > 0 ? formatRupiah(order.total_amount) : 'Diskusi Admin' }}
                                        </span>

                                        <span
                                            class="inline-flex items-center gap-1 px-3.5 py-2 rounded-xl text-xs font-bold transition-all"
                                            :class="
                                                order.unread_messages_count > 0
                                                    ? 'bg-emerald-600 text-white shadow-xs group-hover:bg-emerald-700'
                                                    : 'bg-muted/60 text-foreground group-hover:bg-primary group-hover:text-primary-foreground'
                                            "
                                        >
                                            <span>{{ order.unread_messages_count > 0 ? 'Balas Chat' : 'Buka Chat' }}</span>
                                            <ChevronRight class="h-3.5 w-3.5" />
                                        </span>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </Link>
                </div>

                <!-- Closed / Archived Chats (Hidden by default, revealed on click or when searching) -->
                <div v-if="closedChats.length > 0" class="space-y-3 pt-1">
                    <button
                        type="button"
                        class="w-full flex items-center justify-between gap-2 px-4 py-3 rounded-2xl border bg-card hover:bg-muted/40 transition-colors cursor-pointer text-left"
                        @click="showClosedChats = !showClosedChats"
                    >
                        <div class="flex items-center gap-2 flex-wrap">
                            <Lock class="w-3.5 h-3.5 text-muted-foreground shrink-0" />
                            <span class="text-xs font-extrabold uppercase tracking-wider text-muted-foreground">
                                Riwayat & Chat Selesai ({{ closedChats.length }})
                            </span>
                            <Badge
                                v-if="unratedClosedCount > 0"
                                class="bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30 text-[10px] font-bold gap-1"
                            >
                                <Star class="w-3 h-3 fill-amber-400 text-amber-400" />
                                {{ unratedClosedCount }} Belum Dinilai
                            </Badge>
                        </div>

                        <div class="inline-flex items-center gap-1 text-[11px] font-bold text-muted-foreground shrink-0">
                            <span>{{ showClosedChats || isSearching ? 'Sembunyikan' : 'Tampilkan' }}</span>
                            <ChevronDown
                                class="w-4 h-4 transition-transform duration-200"
                                :class="showClosedChats || isSearching ? 'rotate-180' : ''"
                            />
                        </div>
                    </button>

                    <div v-if="showClosedChats || isSearching" class="space-y-2.5">
                        <Link
                            v-for="order in closedChats"
                            :key="order.id"
                            :href="route('solution.orders.show', order.id)"
                            class="block group"
                        >
                            <Card class="rounded-2xl border border-border/70 hover:border-primary/40 transition-all shadow-2xs opacity-90 hover:opacity-100">
                                <CardContent class="p-4 space-y-2.5">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <h3 class="text-sm font-extrabold text-foreground truncate">
                                                {{ order.service_name }}
                                            </h3>
                                            <p class="text-[10px] text-muted-foreground font-mono">
                                                {{ order.order_number }} • {{ order.created_at }}
                                            </p>
                                        </div>

                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <Badge
                                                v-if="order.can_rate"
                                                class="bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30 text-[10px] font-bold gap-1"
                                            >
                                                <Star class="w-3 h-3 fill-amber-400 text-amber-400" />
                                                Beri Rating
                                            </Badge>
                                            <Badge
                                                v-else-if="order.rating !== null"
                                                variant="outline"
                                                class="text-[10px] font-bold gap-1"
                                            >
                                                <Star class="w-3 h-3 fill-amber-400 text-amber-400" />
                                                {{ order.rating }}/5
                                            </Badge>
                                        </div>
                                    </div>

                                    <div
                                        v-if="order.status === 'cancelled'"
                                        class="inline-flex items-center gap-1.5 text-xs font-bold text-destructive"
                                    >
                                        <XCircle class="w-3.5 h-3.5" />
                                        <span class="line-through">Dibatalkan</span>
                                    </div>
                                    <div v-else class="flex items-center flex-wrap gap-x-2 gap-y-1 text-[11px]">
                                        <div
                                            v-for="(label, idx) in getOrderSteps(order)"
                                            :key="idx"
                                            class="inline-flex items-center gap-1"
                                        >
                                            <Check class="w-3 h-3 text-emerald-600 dark:text-emerald-400 stroke-[3]" />
                                            <span class="line-through text-muted-foreground/80">{{ label }}</span>
                                            <span v-if="idx < getOrderSteps(order).length - 1" class="text-border ml-0.5">›</span>
                                        </div>
                                    </div>

                                    <div class="flex items-center justify-between text-xs pt-0.5">
                                        <span class="font-bold text-foreground tabular-nums">
                                            {{ formatRupiah(order.total_amount) }}
                                        </span>
                                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-muted-foreground group-hover:text-primary">
                                            <span>Lihat Arsip</span>
                                            <ChevronRight class="h-3.5 w-3.5" />
                                        </span>
                                    </div>
                                </CardContent>
                            </Card>
                        </Link>
                    </div>
                </div>
            </template>

            <div v-else-if="orders.length > 0" class="rounded-2xl border bg-card p-12 text-center space-y-3">
                <Search class="h-7 w-7 text-muted-foreground mx-auto" />
                <div class="space-y-1">
                    <p class="text-sm font-bold text-foreground">Pesanan tidak ditemukan</p>
                    <p class="text-xs text-muted-foreground">Coba kata kunci nomor order atau nama layanan lain.</p>
                </div>
                <Button
                    v-if="hasActiveFilter"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="text-xs font-bold rounded-xl cursor-pointer"
                    @click="resetFilters"
                >
                    Reset Semua Filter
                </Button>
            </div>

            <div v-else class="rounded-2xl border bg-card p-12 text-center space-y-3">
                <ShoppingBag class="h-8 w-8 text-muted-foreground mx-auto" />
                <h3 class="text-sm font-bold text-foreground">Belum Ada Pesanan</h3>
                <p class="text-xs text-muted-foreground">Pilih layanan di katalog Sirkelta Solution untuk langsung memulai chat transaksi.</p>
                <Link :href="route('solution.catalog')" class="inline-block pt-1">
                    <Button size="sm" class="text-xs font-bold cursor-pointer">Jelajahi Katalog</Button>
                </Link>
            </div>
        </div>
    </DashboardLayout>
</template>
