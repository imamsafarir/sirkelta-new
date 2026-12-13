<script setup>
import { ref, computed, watch } from 'vue';
import { Link, useForm, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import OpenStreetMapPicker from '../../Components/OpenStreetMapPicker.vue';
import {
    ArrowLeft,
    Upload,
    X,
    MapPin,
    Truck,
    Store,
    Loader2,
    CheckCircle2,
    AlertCircle,
    Film,
} from 'lucide-vue-next';

const props = defineProps({
    service: { type: Object, required: true },
    settings: { type: Object, required: true },
});

const page = usePage();

const defaultLogistics = () => {
    const mode = props.service.fulfillment_mode;
    if (mode === 'workshop') {
        return props.service.allow_pickup_delivery ? 'pickup_delivery' : 'dropoff';
    }
    if (mode === 'onsite') return 'onsite';
    if (mode === 'point_to_point') return 'point_to_point';
    return 'digital';
};

const initialAnswers = {};
(props.service.custom_fields || []).forEach((f) => {
    initialAnswers[f.key] = f.type === 'checkbox' ? [] : '';
});

const form = useForm({
    logistics_choice: defaultLogistics(),
    customer_phone: '',
    customer_notes: '',
    answers: initialAnswers,
    pickup_lat: null,
    pickup_lng: null,
    pickup_address: '',
    dropoff_lat: null,
    dropoff_lng: null,
    dropoff_address: '',
    evidence_files: [],
});

const mediaPreviews = ref([]);
const shippingEstimate = ref({
    distance_km: 0,
    shipping_fee: 0,
    within_limit: true,
    max_km: props.settings.shipping_max_km || 30,
    loading: false,
});

const needsPhysicalContact = computed(() =>
    ['workshop', 'onsite', 'point_to_point'].includes(props.service.fulfillment_mode)
);

const needsMapPickup = computed(() =>
    ['pickup_delivery', 'onsite', 'point_to_point'].includes(form.logistics_choice)
);

const needsMapDropoff = computed(() => form.logistics_choice === 'point_to_point');

const addonsTotal = computed(() => {
    let sum = 0;
    (props.service.custom_fields || []).forEach((field) => {
        const val = form.answers[field.key];
        const opts = field.options || [];
        if (field.type === 'select' && val) {
            const match = opts.find((o) => o.label === val);
            if (match) sum += Number(match.price_delta || 0);
        } else if (field.type === 'checkbox' && Array.isArray(val)) {
            opts.forEach((o) => {
                if (val.includes(o.label)) sum += Number(o.price_delta || 0);
            });
        }
    });
    return sum;
});

const subtotalService = computed(() => {
    const base = props.service.pricing_mode === 'fixed' ? Number(props.service.base_price || 0) : 0;
    return base + addonsTotal.value;
});

const grandTotal = computed(() => {
    return subtotalService.value + Number(shippingEstimate.value.shipping_fee || 0);
});

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

let estimateTimer = null;
const triggerShippingEstimate = () => {
    clearTimeout(estimateTimer);
    if (!needsMapPickup.value) {
        shippingEstimate.value = { distance_km: 0, shipping_fee: 0, within_limit: true, max_km: 30, loading: false };
        return;
    }
    if (form.pickup_lat === null || form.pickup_lng === null) return;
    if (needsMapDropoff.value && (form.dropoff_lat === null || form.dropoff_lng === null)) return;

    estimateTimer = setTimeout(async () => {
        shippingEstimate.value.loading = true;
        try {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(route('solution.shipping.estimate'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    fulfillment_mode: props.service.fulfillment_mode,
                    logistics_choice: form.logistics_choice,
                    pickup_lat: form.pickup_lat,
                    pickup_lng: form.pickup_lng,
                    dropoff_lat: form.dropoff_lat,
                    dropoff_lng: form.dropoff_lng,
                    subtotal_amount: subtotalService.value,
                }),
            });
            if (res.ok) {
                const data = await res.json();
                shippingEstimate.value = { ...data, loading: false };
            } else {
                shippingEstimate.value.loading = false;
            }
        } catch {
            shippingEstimate.value.loading = false;
        }
    }, 350);
};

watch(
    () => [form.logistics_choice, form.pickup_lat, form.pickup_lng, form.dropoff_lat, form.dropoff_lng, subtotalService.value],
    triggerShippingEstimate
);

const toggleCheckboxOption = (fieldKey, optLabel) => {
    const arr = Array.isArray(form.answers[fieldKey]) ? [...form.answers[fieldKey]] : [];
    const idx = arr.indexOf(optLabel);
    if (idx >= 0) arr.splice(idx, 1);
    else arr.push(optLabel);
    form.answers[fieldKey] = arr;
};

const handleEvidenceSelect = (ev) => {
    const files = Array.from(ev.target.files || []);
    const max = props.service.max_evidence_files || 5;
    const combined = [...form.evidence_files, ...files].slice(0, max);
    form.evidence_files = combined;

    mediaPreviews.value.forEach((p) => URL.revokeObjectURL(p.url));
    mediaPreviews.value = combined.map((f) => ({
        name: f.name,
        isVideo: f.type.startsWith('video/'),
        url: URL.createObjectURL(f),
    }));
};

const removeEvidence = (idx) => {
    const next = [...form.evidence_files];
    next.splice(idx, 1);
    form.evidence_files = next;
    if (mediaPreviews.value[idx]) {
        URL.revokeObjectURL(mediaPreviews.value[idx].url);
    }
    mediaPreviews.value.splice(idx, 1);
};

const submitOrder = () => {
    form.post(route('solution.orders.store', props.service.slug), {
        forceFormData: true,
    });
};
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        :title="`Pesan ${service.name}`"
    >
        <div class="max-w-5xl mx-auto space-y-6">
            <div>
                <Link
                    :href="route('solution.catalog')"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft class="h-3.5 w-3.5" />
                    <span>Kembali ke Katalog Layanan</span>
                </Link>
                <h1 class="text-xl sm:text-2xl font-extrabold text-foreground mt-2">
                    {{ service.name }}
                </h1>
                <p class="text-xs sm:text-sm text-muted-foreground mt-0.5">
                    {{ service.description }}
                </p>
            </div>

            <form class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start" @submit.prevent="submitOrder">
                <!-- Left Column: Inputs, Evidence & Map -->
                <div class="lg:col-span-8 space-y-5">
                    <!-- 1. Dynamic Service Requirements -->
                    <Card v-if="(service.custom_fields || []).length > 0 || needsPhysicalContact" class="rounded-2xl shadow-2xs">
                        <CardContent class="p-5 space-y-4">
                            <h2 class="text-sm font-extrabold text-foreground border-b pb-2.5">
                                Rincian Kebutuhan Layanan
                            </h2>

                            <div v-if="needsPhysicalContact" class="space-y-1.5">
                                <Label class="text-xs font-bold">
                                    Nomor WhatsApp Aktif <span class="text-destructive">*</span>
                                </Label>
                                <Input
                                    v-model="form.customer_phone"
                                    type="tel"
                                    placeholder="Contoh: 081234567890"
                                    class="text-xs"
                                    required
                                />
                                <p v-if="form.errors.customer_phone" class="text-[11px] text-destructive font-medium">
                                    {{ form.errors.customer_phone }}
                                </p>
                            </div>

                            <div
                                v-for="field in service.custom_fields"
                                :key="field.key"
                                class="space-y-1.5"
                            >
                                <Label class="text-xs font-bold">
                                    {{ field.label }}
                                    <span v-if="field.required" class="text-destructive">*</span>
                                </Label>

                                <Input
                                    v-if="field.type === 'text'"
                                    v-model="form.answers[field.key]"
                                    type="text"
                                    :placeholder="field.placeholder || ''"
                                    class="text-xs"
                                />

                                <Input
                                    v-else-if="field.type === 'number'"
                                    v-model="form.answers[field.key]"
                                    type="number"
                                    :placeholder="field.placeholder || '0'"
                                    class="text-xs"
                                />

                                <Input
                                    v-else-if="field.type === 'datetime'"
                                    v-model="form.answers[field.key]"
                                    type="datetime-local"
                                    class="text-xs"
                                />

                                <textarea
                                    v-else-if="field.type === 'textarea'"
                                    v-model="form.answers[field.key]"
                                    rows="3"
                                    :placeholder="field.placeholder || ''"
                                    class="w-full rounded-xl border border-input bg-transparent px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-primary/30"
                                ></textarea>

                                <!-- Select Options with Price Delta -->
                                <div v-else-if="field.type === 'select'" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <button
                                        v-for="opt in field.options || []"
                                        :key="opt.label"
                                        type="button"
                                        class="p-3 rounded-xl border text-left text-xs transition-all cursor-pointer flex items-center justify-between gap-2"
                                        :class="
                                            form.answers[field.key] === opt.label
                                                ? 'border-primary bg-primary/5 font-bold text-foreground ring-1 ring-primary/20'
                                                : 'border-border hover:bg-muted/40 text-muted-foreground'
                                        "
                                        @click="form.answers[field.key] = opt.label"
                                    >
                                        <span>{{ opt.label }}</span>
                                        <CheckCircle2 v-if="form.answers[field.key] === opt.label" class="w-4 h-4 text-primary shrink-0" />
                                    </button>
                                </div>

                                <!-- Checkbox Add-ons -->
                                <div v-else-if="field.type === 'checkbox'" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <button
                                        v-for="opt in field.options || []"
                                        :key="opt.label"
                                        type="button"
                                        class="p-3 rounded-xl border text-left text-xs transition-all cursor-pointer flex items-center justify-between gap-2"
                                        :class="
                                            (form.answers[field.key] || []).includes(opt.label)
                                                ? 'border-emerald-500 bg-emerald-500/10 font-bold text-foreground'
                                                : 'border-border hover:bg-muted/40 text-muted-foreground'
                                        "
                                        @click="toggleCheckboxOption(field.key, opt.label)"
                                    >
                                        <span>{{ opt.label }}</span>
                                        <CheckCircle2
                                            v-if="(form.answers[field.key] || []).includes(opt.label)"
                                            class="w-4 h-4 text-emerald-600 shrink-0"
                                        />
                                    </button>
                                </div>

                                <p v-if="form.errors[`answers.${field.key}`]" class="text-[11px] text-destructive font-medium">
                                    {{ form.errors[`answers.${field.key}`] }}
                                </p>
                            </div>

                            <div class="space-y-1.5">
                                <Label class="text-xs font-bold">Catatan Tambahan untuk Admin (Opsional)</Label>
                                <textarea
                                    v-model="form.customer_notes"
                                    rows="2"
                                    placeholder="Tambahkan instruksi atau detail tambahan bila ada..."
                                    class="w-full rounded-xl border border-input bg-transparent px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-primary/30"
                                ></textarea>
                            </div>
                        </CardContent>
                    </Card>

                    <!-- 2. Upload Foto / Video Bukti Kondisi atau Referensi -->
                    <Card v-if="service.fulfillment_mode !== 'digital_instant'" class="rounded-2xl shadow-2xs">
                        <CardContent class="p-5 space-y-3">
                            <div class="flex items-center justify-between">
                                <h2 class="text-sm font-extrabold text-foreground">
                                    Upload Foto / Video Bukti
                                    <span v-if="service.require_evidence_upload" class="text-destructive">*</span>
                                </h2>
                                <span class="text-[11px] text-muted-foreground">
                                    Maks {{ service.max_evidence_files }} file (Foto/Video MP4)
                                </span>
                            </div>

                            <label class="flex flex-col items-center justify-center p-5 border-2 border-dashed rounded-xl hover:bg-muted/30 transition-colors cursor-pointer text-center">
                                <Upload class="h-6 w-6 text-primary mb-1.5" />
                                <span class="text-xs font-bold text-foreground">Klik untuk memilih foto atau video</span>
                                <span class="text-[11px] text-muted-foreground mt-0.5">JPG, PNG, WEBP, MP4, MOV (Maks 20 MB/file)</span>
                                <input
                                    type="file"
                                    multiple
                                    accept="image/*,video/mp4,video/quicktime,video/webm"
                                    class="hidden"
                                    @change="handleEvidenceSelect"
                                />
                            </label>

                            <div v-if="mediaPreviews.length > 0" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-1">
                                <div
                                    v-for="(item, idx) in mediaPreviews"
                                    :key="idx"
                                    class="relative rounded-xl overflow-hidden border bg-muted/40 aspect-square flex items-center justify-center"
                                >
                                    <video v-if="item.isVideo" :src="item.url" class="w-full h-full object-cover" muted />
                                    <img v-else :src="item.url" :alt="item.name" class="w-full h-full object-cover" />
                                    <span v-if="item.isVideo" class="absolute bottom-1.5 left-1.5 px-1.5 py-0.5 rounded bg-black/70 text-white text-[9px] flex items-center gap-1">
                                        <Film class="w-2.5 h-2.5" /> Video
                                    </span>
                                    <button
                                        type="button"
                                        class="absolute top-1.5 right-1.5 h-6 w-6 rounded-full bg-black/70 text-white flex items-center justify-center cursor-pointer hover:bg-destructive"
                                        @click="removeEvidence(idx)"
                                    >
                                        <X class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>

                            <p v-if="form.errors.evidence_files" class="text-[11px] text-destructive font-medium">
                                {{ form.errors.evidence_files }}
                            </p>
                        </CardContent>
                    </Card>

                    <!-- 3. Pengaturan Antar / Jemput & Peta OpenStreetMap -->
                    <Card v-if="needsPhysicalContact" class="rounded-2xl shadow-2xs">
                        <CardContent class="p-5 space-y-4">
                            <h2 class="text-sm font-extrabold text-foreground border-b pb-2.5">
                                Metode Penyerahan & Lokasi Peta
                            </h2>

                            <!-- Pilihan Antar Sendiri vs Jemput Kurir (Khusus Workshop) -->
                            <div v-if="service.fulfillment_mode === 'workshop'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <button
                                    v-if="service.allow_pickup_delivery"
                                    type="button"
                                    class="p-3.5 rounded-xl border text-left transition-all cursor-pointer flex items-start gap-3"
                                    :class="
                                        form.logistics_choice === 'pickup_delivery'
                                            ? 'border-primary bg-primary/5 ring-1 ring-primary/20'
                                            : 'border-border hover:bg-muted/30'
                                    "
                                    @click="form.logistics_choice = 'pickup_delivery'"
                                >
                                    <Truck class="h-5 w-5 text-primary shrink-0 mt-0.5" />
                                    <div>
                                        <div class="text-xs font-extrabold text-foreground">Jemput & Antar Kurir</div>
                                        <p class="text-[11px] text-muted-foreground mt-0.5">Kurir kami menjemput & mengantar kembali ke lokasi Anda.</p>
                                    </div>
                                </button>

                                <button
                                    v-if="service.allow_dropoff"
                                    type="button"
                                    class="p-3.5 rounded-xl border text-left transition-all cursor-pointer flex items-start gap-3"
                                    :class="
                                        form.logistics_choice === 'dropoff'
                                            ? 'border-emerald-500 bg-emerald-500/5 ring-1 ring-emerald-500/20'
                                            : 'border-border hover:bg-muted/30'
                                    "
                                    @click="form.logistics_choice = 'dropoff'"
                                >
                                    <Store class="h-5 w-5 text-emerald-600 shrink-0 mt-0.5" />
                                    <div>
                                        <div class="text-xs font-extrabold text-foreground">Antar Sendiri ke Workshop (Rp 0)</div>
                                        <p class="text-[11px] text-muted-foreground mt-0.5">Bebas ongkir, antar langsung ke lokasi kami.</p>
                                    </div>
                                </button>
                            </div>

                            <!-- Info Alamat Workshop bila Drop-off -->
                            <div
                                v-if="form.logistics_choice === 'dropoff'"
                                class="p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/25 text-xs space-y-1"
                            >
                                <div class="font-extrabold text-foreground flex items-center gap-1.5">
                                    <MapPin class="w-4 h-4 text-emerald-600" />
                                    <span>{{ settings.workshop_name }}</span>
                                </div>
                                <p class="text-muted-foreground leading-relaxed">{{ settings.workshop_address }}</p>
                            </div>

                            <!-- Peta Titik Lokasi Customer / Titik Jemput -->
                            <div v-if="needsMapPickup" class="space-y-3">
                                <Label class="text-xs font-bold">
                                    {{ needsMapDropoff ? '1. Pilih Titik Penjemputan Barang di Peta' : 'Pilih Titik Lokasi Anda di Peta OpenStreetMap' }}
                                    <span class="text-destructive">*</span>
                                </Label>

                                <OpenStreetMapPicker
                                    v-model:lat="form.pickup_lat"
                                    v-model:lng="form.pickup_lng"
                                    :default-lat="settings.workshop_lat"
                                    :default-lng="settings.workshop_lng"
                                    :reference-lat="needsMapDropoff ? null : settings.workshop_lat"
                                    :reference-lng="needsMapDropoff ? null : settings.workshop_lng"
                                    :reference-label="settings.workshop_name"
                                    @address-suggested="(addr) => { if (!form.pickup_address) form.pickup_address = addr; }"
                                />

                                <div class="space-y-1">
                                    <Label class="text-xs font-semibold">Detail Alamat Lengkap & Patokan</Label>
                                    <textarea
                                        v-model="form.pickup_address"
                                        rows="2"
                                        placeholder="Nomor rumah, RT/RW, warna pagar, atau patokan lokasi..."
                                        class="w-full rounded-xl border border-input bg-transparent px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-primary/30"
                                    ></textarea>
                                    <p v-if="form.errors.pickup_address" class="text-[11px] text-destructive font-medium">
                                        {{ form.errors.pickup_address }}
                                    </p>
                                </div>
                            </div>

                            <!-- Peta Titik Tujuan (Khusus Delivery Point-to-Point) -->
                            <div v-if="needsMapDropoff" class="space-y-3 pt-3 border-t">
                                <Label class="text-xs font-bold">
                                    2. Pilih Titik Tujuan Pengantaran di Peta <span class="text-destructive">*</span>
                                </Label>

                                <OpenStreetMapPicker
                                    v-model:lat="form.dropoff_lat"
                                    v-model:lng="form.dropoff_lng"
                                    :default-lat="settings.workshop_lat"
                                    :default-lng="settings.workshop_lng"
                                    @address-suggested="(addr) => { if (!form.dropoff_address) form.dropoff_address = addr; }"
                                />

                                <div class="space-y-1">
                                    <Label class="text-xs font-semibold">Detail Alamat Tujuan</Label>
                                    <textarea
                                        v-model="form.dropoff_address"
                                        rows="2"
                                        placeholder="Alamat lengkap penerima..."
                                        class="w-full rounded-xl border border-input bg-transparent px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-primary/30"
                                    ></textarea>
                                    <p v-if="form.errors.dropoff_address" class="text-[11px] text-destructive font-medium">
                                        {{ form.errors.dropoff_address }}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <!-- Right Column: Sticky Cost Breakdown & Submit -->
                <div class="lg:col-span-4 lg:sticky lg:top-20 space-y-4">
                    <Card class="rounded-2xl shadow-2xs border">
                        <CardContent class="p-5 space-y-4">
                            <h3 class="text-sm font-extrabold text-foreground border-b pb-2.5">
                                Ringkasan Pesanan
                            </h3>

                            <div class="space-y-2 text-xs">
                                <div class="flex items-center justify-between text-muted-foreground">
                                    <span>Biaya Dasar Layanan</span>
                                    <span v-if="service.pricing_mode === 'quote'" class="font-bold text-amber-600 dark:text-amber-400">
                                        Menunggu Cek Admin
                                    </span>
                                    <span v-else class="font-bold text-foreground tabular-nums">
                                        {{ formatRupiah(service.base_price) }}
                                    </span>
                                </div>

                                <div v-if="addonsTotal > 0" class="flex items-center justify-between text-muted-foreground">
                                    <span>Opsi / Paket Tambahan</span>
                                    <span class="font-bold text-foreground tabular-nums">+{{ formatRupiah(addonsTotal) }}</span>
                                </div>

                                <div v-if="needsMapPickup" class="flex items-center justify-between text-muted-foreground">
                                    <span>
                                        Ongkir Peta
                                        <span v-if="shippingEstimate.distance_km > 0" class="text-[10px]">
                                            ({{ shippingEstimate.distance_km }} km)
                                        </span>
                                    </span>
                                    <span v-if="shippingEstimate.loading" class="inline-flex items-center gap-1 text-[11px]">
                                        <Loader2 class="w-3 h-3 animate-spin" /> Menghitung...
                                    </span>
                                    <span v-else class="font-bold text-foreground tabular-nums">
                                        {{ formatRupiah(shippingEstimate.shipping_fee) }}
                                    </span>
                                </div>

                                <div
                                    v-if="!shippingEstimate.within_limit"
                                    class="p-2.5 rounded-xl bg-destructive/10 border border-destructive/30 text-[11px] text-destructive flex items-start gap-2"
                                >
                                    <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" />
                                    <span>Jarak lokasi melebihi batas layanan maksimal ({{ shippingEstimate.max_km }} km).</span>
                                </div>

                                <div class="pt-3 border-t flex items-center justify-between">
                                    <span class="font-extrabold text-foreground text-sm">
                                        {{ service.pricing_mode === 'quote' ? 'Estimasi Awal' : 'Total Tagihan' }}
                                    </span>
                                    <span class="text-lg font-black text-primary tabular-nums">
                                        {{ formatRupiah(grandTotal) }}
                                    </span>
                                </div>
                            </div>

                            <div class="p-3 rounded-xl bg-muted/40 border text-[11px] text-muted-foreground leading-relaxed">
                                <span v-if="service.payment_flow === 'pay_upfront' && service.pricing_mode === 'fixed'">
                                    ⚡ <strong>Akses Cepat:</strong> Anda dapat langsung melakukan pembayaran di halaman berikutnya.
                                </span>
                                <span v-else>
                                    🛡️ <strong>Aman & Transparan:</strong> Tim Admin akan memeriksa pesanan & berdiskusi lewat Live Chat sebelum Anda membayar.
                                </span>
                            </div>

                            <Button
                                type="submit"
                                class="w-full h-10 text-xs font-bold rounded-xl cursor-pointer gap-2"
                                :disabled="form.processing || !shippingEstimate.within_limit"
                            >
                                <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                                <span>{{ form.processing ? 'Membuat Pesanan...' : 'Ajukan Pesanan Sekarang' }}</span>
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </form>
        </div>
    </DashboardLayout>
</template>
