<script setup>
import { ref, computed } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Sparkles,
    Wrench,
    Home,
    Truck,
    Palette,
    BookOpen,
    Search,
    ShoppingBag,
    ArrowUpRight,
    MessageCircle,
    Settings,
    Star,
    Users,
    Loader2,
    X,
} from 'lucide-vue-next';

const props = defineProps({
    services: { type: Array, default: () => [] },
    activeOrdersCount: { type: Number, default: 0 },
    unreadChatCount: { type: Number, default: 0 },
    isManager: { type: Boolean, default: false },
});

const page = usePage();
const searchQuery = ref('');
const selectedCategory = ref('all');
const startingServiceId = ref(null);
const activeOrderModalService = ref(null);

const handleServiceClick = (srv) => {
    if (startingServiceId.value !== null) return;
    if (srv.active_order) {
        activeOrderModalService.value = srv;
        return;
    }
    startRealtimeChat(srv, false);
};

const startRealtimeChat = (srv, forceNew = false) => {
    if (startingServiceId.value !== null) return;
    startingServiceId.value = srv.id;
    activeOrderModalService.value = null;
    router.post(
        route('solution.orders.start-chat', srv.slug),
        forceNew ? { force_new: true } : {},
        {
            onFinish: () => {
                startingServiceId.value = null;
            },
        }
    );
};

const continueExistingOrder = (srv) => {
    if (!srv?.active_order) return;
    activeOrderModalService.value = null;
    router.visit(route('solution.orders.show', srv.active_order.id));
};

const categories = computed(() => {
    const unique = new Set(props.services.map((s) => s.category).filter(Boolean));
    return ['all', ...Array.from(unique)];
});

const filteredServices = computed(() => {
    return props.services.filter((s) => {
        const matchesCat = selectedCategory.value === 'all' || s.category === selectedCategory.value;
        const q = searchQuery.value.trim().toLowerCase();
        const matchesQuery =
            !q ||
            s.name.toLowerCase().includes(q) ||
            (s.category || '').toLowerCase().includes(q);
        return matchesCat && matchesQuery;
    });
});

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const formatRating = (val) => {
    if (val === null || val === undefined) return null;
    return Number(val).toFixed(1);
};

const placeholderTheme = (icon) => {
    return (
        {
            wrench: {
                bg: 'from-amber-500/20 via-orange-500/10 to-background',
                badge: 'bg-amber-500/15 text-amber-600 dark:text-amber-400 ring-amber-500/25',
            },
            sparkles: {
                bg: 'from-violet-500/20 via-fuchsia-500/10 to-background',
                badge: 'bg-violet-500/15 text-violet-600 dark:text-violet-400 ring-violet-500/25',
            },
            home: {
                bg: 'from-sky-500/20 via-cyan-500/10 to-background',
                badge: 'bg-sky-500/15 text-sky-600 dark:text-sky-400 ring-sky-500/25',
            },
            truck: {
                bg: 'from-emerald-500/20 via-teal-500/10 to-background',
                badge: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 ring-emerald-500/25',
            },
            palette: {
                bg: 'from-rose-500/20 via-pink-500/10 to-background',
                badge: 'bg-rose-500/15 text-rose-600 dark:text-rose-400 ring-rose-500/25',
            },
            'book-open': {
                bg: 'from-indigo-500/20 via-blue-500/10 to-background',
                badge: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 ring-indigo-500/25',
            },
        }[icon] || {
            bg: 'from-primary/20 via-primary/5 to-background',
            badge: 'bg-primary/15 text-primary ring-primary/25',
        }
    );
};
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        title="Sirkelta Solution"
    >
        <div class="max-w-6xl mx-auto space-y-6">
            <!-- Modern Header -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-black tracking-tight text-foreground">
                        Sirkelta Solution
                    </h1>
                    <p class="text-xs sm:text-sm text-muted-foreground mt-1">
                        Pilih layanan terbaik sesuai kebutuhan Anda — lihat rating, ulasan, dan pesan secara instan.
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <Link v-if="isManager" :href="route('solution.admin.orders.index')">
                        <Button variant="outline" size="sm" class="gap-1.5 text-xs font-bold rounded-xl cursor-pointer">
                            <Settings class="h-3.5 w-3.5 text-primary" />
                            <span>Admin</span>
                        </Button>
                    </Link>

                    <Link :href="route('solution.orders.index')">
                        <Button size="sm" class="gap-2 text-xs font-bold rounded-xl cursor-pointer">
                            <ShoppingBag class="h-3.5 w-3.5" />
                            <span>Pesanan Saya</span>
                            <span
                                v-if="activeOrdersCount > 0"
                                class="px-1.5 py-0.5 rounded-full text-[10px] bg-primary-foreground/20 text-primary-foreground"
                            >
                                {{ activeOrdersCount }}
                            </span>
                            <span
                                v-if="unreadChatCount > 0"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] bg-emerald-500 text-white"
                            >
                                <MessageCircle class="w-3 h-3" />
                                {{ unreadChatCount }}
                            </span>
                        </Button>
                    </Link>
                </div>
            </div>

            <!-- Compact Search & Category Filter -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
                    <button
                        v-for="cat in categories"
                        :key="cat"
                        type="button"
                        class="px-3.5 py-1.5 rounded-full text-xs font-bold whitespace-nowrap transition-all cursor-pointer border"
                        :class="
                            selectedCategory === cat
                                ? 'bg-foreground text-background border-foreground shadow-2xs'
                                : 'bg-card text-muted-foreground border-border hover:text-foreground hover:border-foreground/30'
                        "
                        @click="selectedCategory = cat"
                    >
                        {{ cat === 'all' ? 'Semua' : cat }}
                    </button>
                </div>

                <div class="relative w-full sm:w-72 shrink-0">
                    <Input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari layanan..."
                        class="text-xs pl-9 pr-8 h-9 rounded-full bg-card"
                    />
                    <Search class="w-3.5 h-3.5 text-muted-foreground absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <button
                        v-if="searchQuery"
                        type="button"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                        @click="searchQuery = ''"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>
            </div>

            <!-- Modern 4:3 Landscape Catalog Grid -->
            <div v-if="filteredServices.length > 0" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                <button
                    v-for="srv in filteredServices"
                    :key="srv.id"
                    type="button"
                    class="group relative rounded-2xl border border-border/80 bg-card overflow-hidden flex flex-col text-left transition-all duration-300 hover:-translate-y-1 hover:border-primary/50 hover:shadow-xl hover:shadow-primary/5 cursor-pointer disabled:opacity-70"
                    :disabled="startingServiceId !== null"
                    @click="handleServiceClick(srv)"
                >
                    <!-- 4:3 Landscape Cover Image / Elegant Fallback -->
                    <div class="relative aspect-[4/3] w-full overflow-hidden bg-muted/40">
                        <img
                            v-if="srv.thumbnail_image_url"
                            :src="srv.thumbnail_image_url"
                            :alt="srv.name"
                            loading="lazy"
                            class="h-full w-full object-cover transition-transform duration-500 ease-out group-hover:scale-105"
                        />
                        <div
                            v-else
                            class="h-full w-full bg-gradient-to-br flex items-center justify-center relative"
                            :class="placeholderTheme(srv.thumbnail_icon).bg"
                        >
                            <div
                                class="h-16 w-16 rounded-2xl flex items-center justify-center ring-1 backdrop-blur-xs transition-transform duration-300 group-hover:scale-110"
                                :class="placeholderTheme(srv.thumbnail_icon).badge"
                            >
                                <Wrench v-if="srv.thumbnail_icon === 'wrench'" class="h-8 w-8" />
                                <Home v-else-if="srv.thumbnail_icon === 'home'" class="h-8 w-8" />
                                <Truck v-else-if="srv.thumbnail_icon === 'truck'" class="h-8 w-8" />
                                <Palette v-else-if="srv.thumbnail_icon === 'palette'" class="h-8 w-8" />
                                <BookOpen v-else-if="srv.thumbnail_icon === 'book-open'" class="h-8 w-8" />
                                <Sparkles v-else class="h-8 w-8" />
                            </div>
                        </div>

                        <!-- Subtle Bottom Gradient for Polish -->
                        <div
                            v-if="srv.thumbnail_image_url"
                            class="pointer-events-none absolute inset-x-0 bottom-0 h-16 bg-gradient-to-t from-black/45 via-black/15 to-transparent"
                        />

                        <!-- Top Floating Category Pill -->
                        <div class="absolute top-3 left-3 right-3 flex items-center justify-between gap-2">
                            <span
                                v-if="srv.category"
                                class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold tracking-wide bg-background/90 text-foreground backdrop-blur-md border border-border/60 shadow-2xs truncate max-w-[65%]"
                            >
                                {{ srv.category }}
                            </span>

                            <!-- Rating Floating Pill -->
                            <span
                                v-if="srv.rating_avg !== null"
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-background/90 text-foreground backdrop-blur-md border border-border/60 shadow-2xs shrink-0"
                            >
                                <Star class="h-3 w-3 fill-amber-400 text-amber-400" />
                                <span class="tabular-nums">{{ formatRating(srv.rating_avg) }}</span>
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-background/85 text-muted-foreground backdrop-blur-md border border-border/60 shadow-2xs shrink-0"
                            >
                                Baru
                            </span>
                        </div>

                        <!-- Bottom-Left Active Chat Indicator -->
                        <div
                            v-if="srv.active_order"
                            class="absolute bottom-3 left-3 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-emerald-600/95 text-white backdrop-blur-md shadow-sm"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-white animate-pulse"></span>
                            <span>Chat Aktif</span>
                        </div>
                    </div>

                    <!-- Card Content -->
                    <div class="p-4 sm:p-5 flex-1 flex flex-col justify-between gap-4">
                        <div class="space-y-2.5">
                            <h3 class="text-base font-extrabold text-foreground leading-snug tracking-tight line-clamp-2 group-hover:text-primary transition-colors">
                                {{ srv.name }}
                            </h3>

                            <!-- Social Proof: Rating + Total Orders -->
                            <div class="flex items-center gap-2.5 flex-wrap text-xs text-muted-foreground">
                                <div class="inline-flex items-center gap-1">
                                    <Star
                                        class="h-3.5 w-3.5 shrink-0"
                                        :class="
                                            srv.rating_avg !== null
                                                ? 'fill-amber-400 text-amber-400'
                                                : 'text-muted-foreground/50'
                                        "
                                    />
                                    <template v-if="srv.rating_avg !== null">
                                        <span class="font-bold text-foreground tabular-nums">{{ formatRating(srv.rating_avg) }}</span>
                                        <span class="text-[11px]">({{ srv.ratings_count }})</span>
                                    </template>
                                    <span v-else class="text-[11px]">Belum ada ulasan</span>
                                </div>

                                <span class="text-border">•</span>

                                <div class="inline-flex items-center gap-1 text-[11px] font-semibold">
                                    <Users class="h-3.5 w-3.5 text-primary/70 shrink-0" />
                                    <span class="tabular-nums">{{ srv.orders_count }}</span>
                                    <span>dipesan</span>
                                </div>
                            </div>
                        </div>

                        <!-- Price & Action Footer -->
                        <div class="pt-3 border-t border-border/60 flex items-end justify-between gap-3">
                            <div class="min-w-0">
                                <template v-if="srv.pricing_mode === 'quote'">
                                    <span class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground block">
                                        Estimasi Biaya
                                    </span>
                                    <span class="text-xs font-extrabold text-amber-600 dark:text-amber-400">
                                        Cek & ACC Admin
                                    </span>
                                </template>
                                <template v-else-if="srv.max_price > srv.min_price">
                                    <span class="text-[10px] font-medium text-muted-foreground block">Mulai dari</span>
                                    <div class="text-sm sm:text-base font-black text-foreground tabular-nums truncate">
                                        {{ formatRupiah(srv.min_price) }}
                                        <span class="text-[11px] font-semibold text-muted-foreground">
                                            – {{ formatRupiah(srv.max_price) }}
                                        </span>
                                    </div>
                                </template>
                                <template v-else>
                                    <span class="text-[10px] font-medium text-muted-foreground block">Mulai dari</span>
                                    <div class="text-sm sm:text-base font-black text-foreground tabular-nums">
                                        {{ formatRupiah(srv.min_price) }}
                                    </div>
                                </template>
                            </div>

                            <div
                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-xs font-bold shrink-0 transition-all duration-200"
                                :class="
                                    srv.active_order
                                        ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 group-hover:bg-emerald-600 group-hover:text-white'
                                        : 'bg-muted/60 text-foreground group-hover:bg-primary group-hover:text-primary-foreground'
                                "
                            >
                                <Loader2 v-if="startingServiceId === srv.id" class="h-3.5 w-3.5 animate-spin" />
                                <template v-else>
                                    <span>{{ srv.active_order ? 'Lanjut Chat' : 'Mulai Chat' }}</span>
                                    <ArrowUpRight class="h-3.5 w-3.5 transition-transform duration-200 group-hover:translate-x-0.5 group-hover:-translate-y-0.5" />
                                </template>
                            </div>
                        </div>
                    </div>
                </button>
            </div>

            <!-- Empty State -->
            <div v-else class="rounded-2xl border bg-card p-12 text-center space-y-3">
                <Sparkles class="h-7 w-7 text-muted-foreground mx-auto" />
                <div class="space-y-1">
                    <p class="text-sm font-bold text-foreground">Layanan tidak ditemukan</p>
                    <p class="text-xs text-muted-foreground">Coba kata kunci atau kategori lain.</p>
                </div>
                <Button
                    v-if="searchQuery || selectedCategory !== 'all'"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="text-xs font-bold rounded-xl cursor-pointer"
                    @click="searchQuery = ''; selectedCategory = 'all'"
                >
                    Reset Pencarian
                </Button>
            </div>

            <!-- Modal Konfirmasi: Pesanan Aktif Sudah Ada (Lanjutkan vs Buat Baru) -->
            <div
                v-if="activeOrderModalService"
                class="fixed inset-0 z-50 bg-background/80 backdrop-blur-xs flex items-center justify-center p-4"
                @click.self="activeOrderModalService = null"
            >
                <div class="bg-card border rounded-2xl shadow-2xl max-w-md w-full p-6 space-y-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-2.5">
                            <div class="h-10 w-10 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                <MessageCircle class="w-5 h-5" />
                            </div>
                            <div>
                                <h2 class="text-base font-extrabold text-foreground leading-snug">
                                    Pesanan Sedang Berlangsung
                                </h2>
                                <p class="text-[11px] text-muted-foreground font-mono">
                                    {{ activeOrderModalService.active_order?.order_number }}
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground p-1 rounded-lg cursor-pointer"
                            @click="activeOrderModalService = null"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <p class="text-xs sm:text-sm text-muted-foreground leading-relaxed">
                        Anda sudah memiliki ruang chat aktif untuk layanan
                        <strong class="text-foreground">{{ activeOrderModalService.name }}</strong>
                        yang belum selesai. Sebaiknya lanjutkan chat sebelumnya agar pesanan Anda tidak menumpuk.
                    </p>

                    <div class="space-y-3 pt-1">
                        <!-- Primary Prominent Action: Continue Existing Chat -->
                        <Button
                            type="button"
                            size="lg"
                            class="w-full h-11 text-sm font-extrabold rounded-xl gap-2 cursor-pointer shadow-xs"
                            @click="continueExistingOrder(activeOrderModalService)"
                        >
                            <MessageCircle class="w-4 h-4" />
                            <span>Lanjutkan Pesanan Ini</span>
                            <ArrowUpRight class="w-4 h-4" />
                        </Button>

                        <!-- Subtle Low-Emphasis Text Link Below: Create New Order -->
                        <div class="text-center">
                            <button
                                type="button"
                                class="text-[11px] font-medium text-muted-foreground hover:text-foreground underline-offset-4 hover:underline cursor-pointer transition-colors"
                                @click="startRealtimeChat(activeOrderModalService, true)"
                            >
                                atau buat pesanan baru
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </DashboardLayout>
</template>
