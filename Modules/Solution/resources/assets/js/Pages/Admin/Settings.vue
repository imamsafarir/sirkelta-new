<script setup>
import { computed } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OpenStreetMapPicker from '../../Components/OpenStreetMapPicker.vue';
import {
    ArrowLeft,
    MapPin,
    CreditCard,
    Wallet,
    ShieldCheck,
    Save,
    Loader2,
} from 'lucide-vue-next';

const props = defineProps({
    settings: { type: Object, required: true },
    wallets: { type: Array, default: () => [] },
});

const page = usePage();

const form = useForm({
    workshop_name: props.settings.workshop_name || 'Workshop Sirkelta Solution',
    workshop_address: props.settings.workshop_address || '',
    workshop_lat: Number(props.settings.workshop_lat || -6.200000),
    workshop_lng: Number(props.settings.workshop_lng || 106.816666),
    shipping_base_fee: props.settings.shipping_base_fee ?? 8000,
    shipping_base_km: props.settings.shipping_base_km ?? 2,
    shipping_per_km_fee: props.settings.shipping_per_km_fee ?? 2500,
    shipping_max_km: props.settings.shipping_max_km ?? 30,
    shipping_free_min_order: props.settings.shipping_free_min_order ?? 0,
    roundtrip_multiplier: props.settings.roundtrip_multiplier ?? 1.8,
    payment_midtrans_enabled: Boolean(props.settings.payment?.midtrans_toggle ?? true),
    payment_manual_enabled: Boolean(props.settings.payment?.manual_toggle ?? true),
    payment_cod_enabled: Boolean(props.settings.payment?.cod_enabled ?? true),
    keuangan_sync_enabled: Boolean(props.settings.keuangan?.sync_enabled ?? false),
    keuangan_wallet_id: props.settings.keuangan?.wallet_id || (props.wallets[0]?.id ?? null),
    keuangan_category: props.settings.keuangan?.category || 'Pendapatan Sirkelta Solution',
});

const selectedWalletInfo = computed(() => {
    return props.wallets.find((w) => Number(w.id) === Number(form.keuangan_wallet_id)) || null;
});

const saveSettings = () => {
    form.put(route('solution.admin.settings.update'), {
        preserveScroll: true,
    });
};

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        title="Pengaturan Sirkelta Solution"
    >
        <div class="max-w-4xl mx-auto space-y-6">
            <div class="pb-3 border-b">
                <Link
                    :href="route('solution.admin.orders.index')"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Antrean Pesanan</span>
                </Link>
                <h1 class="text-xl sm:text-2xl font-extrabold text-foreground mt-1">
                    Pengaturan Ongkir Peta, Pembayaran & Integrasi Keuangan
                </h1>
                <p class="text-xs text-muted-foreground">
                    Halaman ini khusus Superadmin untuk mengatur titik lokasi workshop, rumus ongkir per km, metode pembayaran customer, dan pencatatan otomatis ke Dompet Sirkelta Keuangan.
                </p>
            </div>

            <form class="space-y-6 text-xs" @submit.prevent="saveSettings">
                <!-- 1. Workshop Location & OpenStreetMap Shipping Rate -->
                <Card class="rounded-2xl shadow-2xs">
                    <CardContent class="p-5 space-y-4">
                        <div class="flex items-center gap-2 border-b pb-2.5">
                            <MapPin class="w-4 h-4 text-primary" />
                            <h2 class="text-sm font-extrabold text-foreground">
                                Titik Workshop & Tarif Ongkir OpenStreetMap
                            </h2>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Nama Lokasi / Workshop</Label>
                                <Input v-model="form.workshop_name" type="text" class="text-xs" required />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Alamat Lengkap Workshop</Label>
                                <Input v-model="form.workshop_address" type="text" class="text-xs" required />
                            </div>
                        </div>

                        <OpenStreetMapPicker
                            v-model:lat="form.workshop_lat"
                            v-model:lng="form.workshop_lng"
                            :default-lat="form.workshop_lat"
                            :default-lng="form.workshop_lng"
                            @address-suggested="(addr) => (form.workshop_address = addr)"
                        />

                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 pt-2">
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Tarif Dasar Ongkir (Rp)</Label>
                                <Input v-model="form.shipping_base_fee" type="number" min="0" class="text-xs" />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Cakupan Km Awal</Label>
                                <Input v-model="form.shipping_base_km" type="number" step="0.5" min="0" class="text-xs" />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Tarif per Km Berikutnya (Rp)</Label>
                                <Input v-model="form.shipping_per_km_fee" type="number" min="0" class="text-xs" />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Pengali Jemput-Antar PP (1 - 3x)</Label>
                                <Input v-model="form.roundtrip_multiplier" type="number" step="0.1" min="1" max="3" class="text-xs" />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Batas Jarak Maksimal (Km)</Label>
                                <Input v-model="form.shipping_max_km" type="number" min="0" class="text-xs" />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Gratis Ongkir Min. Order (Rp, 0=Off)</Label>
                                <Input v-model="form.shipping_free_min_order" type="number" min="0" class="text-xs" />
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <!-- 2. Customer Payment Settings -->
                <Card class="rounded-2xl shadow-2xs">
                    <CardContent class="p-5 space-y-3.5">
                        <div class="flex items-center gap-2 border-b pb-2.5">
                            <CreditCard class="w-4 h-4 text-primary" />
                            <h2 class="text-sm font-extrabold text-foreground">Pengaturan Metode Pembayaran Customer</h2>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <label class="p-3.5 rounded-xl border flex items-start gap-2.5 cursor-pointer hover:bg-muted/30">
                                <input v-model="form.payment_midtrans_enabled" type="checkbox" class="mt-0.5" />
                                <div>
                                    <div class="font-bold text-foreground">Midtrans Otomatis</div>
                                    <p class="text-[11px] text-muted-foreground">QRIS, Virtual Account, E-Wallet mengikuti kunci Midtrans sistem.</p>
                                </div>
                            </label>

                            <label class="p-3.5 rounded-xl border flex items-start gap-2.5 cursor-pointer hover:bg-muted/30">
                                <input v-model="form.payment_manual_enabled" type="checkbox" class="mt-0.5" />
                                <div>
                                    <div class="font-bold text-foreground">Transfer Manual + Bukti</div>
                                    <p class="text-[11px] text-muted-foreground">Customer unggah bukti transfer & diverifikasi Admin.</p>
                                </div>
                            </label>

                            <label class="p-3.5 rounded-xl border flex items-start gap-2.5 cursor-pointer hover:bg-muted/30">
                                <input v-model="form.payment_cod_enabled" type="checkbox" class="mt-0.5" />
                                <div>
                                    <div class="font-bold text-foreground">Bayar di Tempat (COD)</div>
                                    <p class="text-[11px] text-muted-foreground">Tersedia khusus jasa fisik yang mengaktifkan izin COD.</p>
                                </div>
                            </label>
                        </div>
                    </CardContent>
                </Card>

                <!-- 3. Automatic Sync to Sirkelta Keuangan (With Explicit Visibility Info) -->
                <Card class="rounded-2xl shadow-2xs border-emerald-500/30">
                    <CardContent class="p-5 space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b pb-2.5">
                            <div class="flex items-center gap-2">
                                <Wallet class="w-4 h-4 text-emerald-600 shrink-0" />
                                <h2 class="text-sm font-extrabold text-foreground">
                                    Integrasi Otomatis ke Dompet Sirkelta Keuangan
                                </h2>
                            </div>
                            <label class="inline-flex items-center gap-2 font-extrabold text-emerald-700 dark:text-emerald-400 cursor-pointer shrink-0">
                                <input v-model="form.keuangan_sync_enabled" type="checkbox" />
                                <span>Aktifkan Pencatatan Otomatis</span>
                            </label>
                        </div>

                        <div v-if="form.keuangan_sync_enabled" class="space-y-4">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="space-y-1">
                                    <Label class="text-xs font-bold">Pilih Dompet Tujuan (Milik Akun Superadmin Anda)</Label>
                                    <select
                                        v-model="form.keuangan_wallet_id"
                                        class="w-full h-9 rounded-xl border border-input bg-card px-3 text-xs font-semibold"
                                        required
                                    >
                                        <option v-for="w in wallets" :key="w.id" :value="w.id">
                                            {{ w.name }} (Saldo: {{ formatRupiah(w.current_balance) }})
                                        </option>
                                    </select>
                                    <p v-if="wallets.length === 0" class="text-[11px] text-amber-600">
                                        Anda belum membuat dompet di Sirkelta Keuangan. Silakan buat dompet terlebih dahulu.
                                    </p>
                                </div>

                                <div class="space-y-1">
                                    <Label class="text-xs font-bold">Nama Kategori Pemasukan di Keuangan</Label>
                                    <Input v-model="form.keuangan_category" type="text" class="text-xs" required />
                                </div>
                            </div>

                            <!-- Explicit Visibility Explanation Box -->
                            <div class="p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/25 space-y-1.5">
                                <div class="font-extrabold text-foreground flex items-center gap-1.5">
                                    <ShieldCheck class="w-4 h-4 text-emerald-600 shrink-0" />
                                    <span>Siapa yang Dapat Melihat Catatan Keuangan Ini?</span>
                                </div>
                                <p class="text-[11px] text-muted-foreground leading-relaxed">
                                    Customer maupun staf operator <code>admin_solution</code> <strong>TIDAK dapat melihat</strong> dompet maupun saldo kas ini.
                                    <template v-if="selectedWalletInfo">
                                        Dompet <strong>{{ selectedWalletInfo.name }}</strong> saat ini:
                                        <strong v-if="(selectedWalletInfo.shared_with || []).length === 0" class="text-emerald-700 dark:text-emerald-300">
                                            HANYA terlihat oleh Anda sendiri (Superadmin pribadi).
                                        </strong>
                                        <span v-else>
                                            terlihat oleh Anda dan rekan yang Anda beri izin Share Dompet:
                                            <strong>{{ selectedWalletInfo.shared_with.map((u) => `${u.name} (@${u.username})`).join(', ') }}</strong>.
                                        </span>
                                    </template>
                                </p>
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <div class="flex justify-end">
                    <Button type="submit" class="gap-2 text-xs font-bold h-10 px-6 rounded-xl cursor-pointer" :disabled="form.processing">
                        <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                        <Save v-else class="w-4 h-4" />
                        <span>Simpan Seluruh Pengaturan Solution</span>
                    </Button>
                </div>
            </form>
        </div>
    </DashboardLayout>
</template>
