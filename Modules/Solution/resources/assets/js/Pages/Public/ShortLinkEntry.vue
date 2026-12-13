<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
    Sparkles,
    Wrench,
    Home,
    Truck,
    Palette,
    BookOpen,
    Star,
    Users,
    MessageCircle,
    LogIn,
    UserPlus,
    ShieldCheck,
    ArrowRight,
} from 'lucide-vue-next';

const props = defineProps({
    service: { type: Object, required: true },
    shortUrl: { type: String, default: '' },
});

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');
</script>

<template>
    <Head :title="`${service.name} — Sirkelta Solution`" />

    <div class="min-h-screen bg-gradient-to-b from-background via-background to-muted/30 flex items-center justify-center p-4 sm:p-6">
        <div class="w-full max-w-lg space-y-5">
            <!-- Brand Mini Header -->
            <div class="flex items-center justify-center gap-2">
                <div class="h-8 w-8 rounded-xl bg-primary text-primary-foreground flex items-center justify-center shadow-sm">
                    <Sparkles class="h-4 w-4" />
                </div>
                <span class="text-sm font-black tracking-tight text-foreground">
                    Sirkelta <span class="text-primary">Solution</span>
                </span>
            </div>

            <!-- Service Preview Card -->
            <div class="rounded-3xl border bg-card shadow-xl overflow-hidden">
                <!-- 4:3 Cover -->
                <div class="relative aspect-[4/3] w-full bg-muted/40 overflow-hidden">
                    <img
                        v-if="service.thumbnail_image_url"
                        :src="service.thumbnail_image_url"
                        :alt="service.name"
                        class="h-full w-full object-cover"
                    />
                    <div
                        v-else
                        class="h-full w-full bg-gradient-to-br from-primary/20 via-primary/5 to-background flex items-center justify-center"
                    >
                        <div class="h-16 w-16 rounded-2xl bg-primary/15 text-primary ring-1 ring-primary/25 flex items-center justify-center">
                            <Wrench v-if="service.thumbnail_icon === 'wrench'" class="h-8 w-8" />
                            <Home v-else-if="service.thumbnail_icon === 'home'" class="h-8 w-8" />
                            <Truck v-else-if="service.thumbnail_icon === 'truck'" class="h-8 w-8" />
                            <Palette v-else-if="service.thumbnail_icon === 'palette'" class="h-8 w-8" />
                            <BookOpen v-else-if="service.thumbnail_icon === 'book-open'" class="h-8 w-8" />
                            <Sparkles v-else class="h-8 w-8" />
                        </div>
                    </div>

                    <div class="absolute top-3 left-3 right-3 flex items-center justify-between gap-2">
                        <Badge
                            v-if="service.category"
                            class="bg-background/90 text-foreground border border-border/60 backdrop-blur-md text-[10px] font-bold"
                        >
                            {{ service.category }}
                        </Badge>
                        <span
                            v-if="service.rating_avg !== null"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-extrabold bg-background/90 text-foreground backdrop-blur-md border border-border/60"
                        >
                            <Star class="h-3 w-3 fill-amber-400 text-amber-400" />
                            <span>{{ Number(service.rating_avg).toFixed(1) }}</span>
                            <span class="text-muted-foreground font-semibold">({{ service.ratings_count }})</span>
                        </span>
                    </div>
                </div>

                <!-- Content & Auth Gate -->
                <div class="p-6 space-y-5">
                    <div class="space-y-2">
                        <h1 class="text-xl sm:text-2xl font-black tracking-tight text-foreground leading-snug">
                            {{ service.name }}
                        </h1>
                        <p v-if="service.description" class="text-xs sm:text-sm text-muted-foreground leading-relaxed">
                            {{ service.description }}
                        </p>

                        <div class="flex items-center justify-between gap-3 pt-2 border-t border-border/60">
                            <div>
                                <span class="text-[10px] font-semibold uppercase tracking-wider text-muted-foreground block">
                                    {{ service.pricing_mode === 'quote' ? 'Estimasi Biaya' : 'Mulai Dari' }}
                                </span>
                                <span
                                    v-if="service.pricing_mode === 'quote'"
                                    class="text-sm font-extrabold text-amber-600 dark:text-amber-400"
                                >
                                    Diskusi & Cek Admin
                                </span>
                                <span v-else class="text-base font-black text-foreground tabular-nums">
                                    {{ formatRupiah(service.base_price) }}
                                </span>
                            </div>

                            <div class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground">
                                <Users class="h-3.5 w-3.5 text-primary/70" />
                                <span class="tabular-nums">{{ service.orders_count }}</span>
                                <span>kali dipesan</span>
                            </div>
                        </div>
                    </div>

                    <!-- Account Question Gate -->
                    <div class="rounded-2xl bg-muted/40 border border-border/70 p-4 space-y-3">
                        <div class="flex items-start gap-2.5">
                            <div class="h-8 w-8 rounded-xl bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                <MessageCircle class="h-4 w-4" />
                            </div>
                            <div>
                                <p class="text-xs sm:text-sm font-extrabold text-foreground leading-snug">
                                    Sudah punya akun Sirkelta?
                                </p>
                                <p class="text-[11px] text-muted-foreground leading-relaxed mt-0.5">
                                    Masuk atau daftar singkat dulu — setelah itu Anda akan <strong>langsung terhubung ke live chat</strong> layanan ini.
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                            <Link :href="route('login')" class="block">
                                <Button class="w-full h-11 rounded-xl font-bold text-xs gap-2 cursor-pointer shadow-sm">
                                    <LogIn class="h-4 w-4" />
                                    <span>Sudah Punya Akun · Masuk</span>
                                </Button>
                            </Link>

                            <Link :href="route('register')" class="block">
                                <Button
                                    variant="outline"
                                    class="w-full h-11 rounded-xl font-bold text-xs gap-2 cursor-pointer border-primary/40 hover:bg-primary/5"
                                >
                                    <UserPlus class="h-4 w-4 text-primary" />
                                    <span>Belum Punya · Daftar Gratis</span>
                                </Button>
                            </Link>
                        </div>

                        <p class="flex items-center justify-center gap-1.5 text-[10px] text-muted-foreground text-center pt-0.5">
                            <ShieldCheck class="h-3.5 w-3.5 text-emerald-600 shrink-0" />
                            <span>Setelah klik link konfirmasi di email, Anda langsung masuk ke chat layanan ini.</span>
                        </p>
                    </div>
                </div>
            </div>

            <div class="text-center">
                <Link
                    :href="route('welcome')"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-muted-foreground hover:text-foreground"
                >
                    <span>Kembali ke Beranda Sirkelta</span>
                    <ArrowRight class="h-3 w-3" />
                </Link>
            </div>
        </div>
    </div>
</template>
