<script setup>
import { ref, computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OpenStreetMapPicker from './OpenStreetMapPicker.vue';
import { ClipboardList, Loader2, Upload, Truck, Store, CheckCircle2, X } from 'lucide-vue-next';

const props = defineProps({
    order: { type: Object, required: true },
    serviceForm: { type: Object, required: true },
    settings: { type: Object, required: true },
});

const emit = defineEmits(['submitted', 'close']);

const defaultLogistics = () => {
    const mode = props.serviceForm.fulfillment_mode;
    if (mode === 'workshop') {
        return props.serviceForm.allow_pickup_delivery ? 'pickup_delivery' : 'dropoff';
    }
    if (mode === 'onsite') return 'onsite';
    if (mode === 'point_to_point') return 'point_to_point';
    return 'digital';
};

const initialAnswers = {};
(props.serviceForm.custom_fields || []).forEach((f) => {
    const existing = (props.order.form_answers || []).find((a) => a.key === f.key);
    if (existing) {
        initialAnswers[f.key] = existing.value;
    } else {
        initialAnswers[f.key] = f.type === 'checkbox' ? [] : '';
    }
});

const form = useForm({
    logistics_choice: props.order.logistics_choice || defaultLogistics(),
    customer_phone: props.order.customer_phone || '',
    customer_notes: props.order.customer_notes || '',
    answers: initialAnswers,
    pickup_lat: props.order.pickup_lat ?? null,
    pickup_lng: props.order.pickup_lng ?? null,
    pickup_address: props.order.pickup_address || '',
    dropoff_lat: props.order.dropoff_lat ?? null,
    dropoff_lng: props.order.dropoff_lng ?? null,
    dropoff_address: props.order.dropoff_address || '',
    evidence_files: [],
});

const shippingEstimate = ref({
    distance_km: Number(props.order.distance_km || 0),
    shipping_fee: Number(props.order.shipping_fee || 0),
    within_limit: true,
    max_km: props.settings.shipping_max_km || 30,
    loading: false,
});

const needsPhysicalContact = computed(() =>
    ['workshop', 'onsite', 'point_to_point'].includes(props.serviceForm.fulfillment_mode)
);

const needsMapPickup = computed(() =>
    ['pickup_delivery', 'onsite', 'point_to_point'].includes(form.logistics_choice)
);

const needsMapDropoff = computed(() => form.logistics_choice === 'point_to_point');

const addonsTotal = computed(() => {
    let sum = 0;
    (props.serviceForm.custom_fields || []).forEach((field) => {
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
    const base = props.serviceForm.pricing_mode === 'fixed' ? Number(props.serviceForm.base_price || 0) : 0;
    return base + addonsTotal.value;
});

const grandTotal = computed(() => subtotalService.value + Number(shippingEstimate.value.shipping_fee || 0));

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
            const xsrfMatch = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
            const headers = {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            };
            if (xsrfMatch) {
                headers['X-XSRF-TOKEN'] = decodeURIComponent(xsrfMatch[1]);
            } else {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                if (csrf) headers['X-CSRF-TOKEN'] = csrf;
            }
            const res = await fetch(route('solution.shipping.estimate'), {
                method: 'POST',
                headers,
                credentials: 'same-origin',
                body: JSON.stringify({
                    fulfillment_mode: props.serviceForm.fulfillment_mode,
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
    }, 400);
};

watch(
    () => [form.logistics_choice, form.pickup_lat, form.pickup_lng, form.dropoff_lat, form.dropoff_lng, subtotalService.value],
    triggerShippingEstimate
);

const toggleCheckboxOption = (fieldKey, optLabel) => {
    if (!Array.isArray(form.answers[fieldKey])) {
        form.answers[fieldKey] = [];
    }
    const idx = form.answers[fieldKey].indexOf(optLabel);
    if (idx === -1) {
        form.answers[fieldKey].push(optLabel);
    } else {
        form.answers[fieldKey].splice(idx, 1);
    }
};

const submit = () => {
    form.post(route('solution.orders.submit-form', props.order.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.evidence_files = [];
            emit('submitted');
        },
    });
};
</script>

<template>
    <Card class="rounded-2xl border-2 border-primary/40 bg-primary/[0.02] shadow-xs">
        <CardContent class="p-5 space-y-4">
            <div class="flex items-start justify-between gap-2 border-b pb-3">
                <div class="space-y-0.5">
                    <div class="flex items-center gap-1.5 text-sm font-extrabold text-foreground">
                        <ClipboardList class="w-4 h-4 text-primary shrink-0" />
                        <span>Form Pemesanan — {{ serviceForm.name }}</span>
                    </div>
                    <p class="text-[11px] text-muted-foreground">
                        Lengkapi data di bawah ini dan kirim langsung ke Admin di ruang chat.
                    </p>
                </div>
                <button
                    type="button"
                    class="text-muted-foreground hover:text-foreground p-1 rounded-lg cursor-pointer"
                    @click="emit('close')"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <form class="space-y-4 text-xs" @submit.prevent="submit">
                <!-- Logistics choice for workshop -->
                <div v-if="serviceForm.fulfillment_mode === 'workshop'" class="space-y-1.5">
                    <Label class="text-xs font-bold">Metode Pengantaran / Penjemputan</Label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <button
                            v-if="serviceForm.allow_pickup_delivery"
                            type="button"
                            class="p-3 rounded-xl border text-left transition-all cursor-pointer flex items-center gap-2"
                            :class="
                                form.logistics_choice === 'pickup_delivery'
                                    ? 'border-primary bg-primary/10 font-bold text-foreground'
                                    : 'border-border bg-card text-muted-foreground'
                            "
                            @click="form.logistics_choice = 'pickup_delivery'"
                        >
                            <Truck class="w-4 h-4 text-primary shrink-0" />
                            <span>Jemput & Antar Kurir</span>
                        </button>
                        <button
                            v-if="serviceForm.allow_dropoff"
                            type="button"
                            class="p-3 rounded-xl border text-left transition-all cursor-pointer flex items-center gap-2"
                            :class="
                                form.logistics_choice === 'dropoff'
                                    ? 'border-primary bg-primary/10 font-bold text-foreground'
                                    : 'border-border bg-card text-muted-foreground'
                            "
                            @click="form.logistics_choice = 'dropoff'"
                        >
                            <Store class="w-4 h-4 text-primary shrink-0" />
                            <span>Antar Sendiri (Drop-off)</span>
                        </button>
                    </div>
                </div>

                <!-- Dynamic Custom Fields -->
                <div
                    v-for="field in serviceForm.custom_fields || []"
                    :key="field.key"
                    class="space-y-1.5"
                >
                    <Label class="text-xs font-bold">
                        {{ field.label }}
                        <span v-if="field.required" class="text-destructive">*</span>
                    </Label>

                    <Input
                        v-if="field.type === 'text' || field.type === 'number'"
                        v-model="form.answers[field.key]"
                        :type="field.type"
                        :placeholder="field.placeholder || ''"
                        :required="Boolean(field.required)"
                        class="text-xs bg-card"
                    />

                    <Input
                        v-else-if="field.type === 'datetime'"
                        v-model="form.answers[field.key]"
                        type="datetime-local"
                        :required="Boolean(field.required)"
                        class="text-xs bg-card"
                    />

                    <textarea
                        v-else-if="field.type === 'textarea'"
                        v-model="form.answers[field.key]"
                        rows="2"
                        :placeholder="field.placeholder || ''"
                        :required="Boolean(field.required)"
                        class="w-full rounded-xl border border-input bg-card px-3 py-2 text-xs"
                    ></textarea>

                    <select
                        v-else-if="field.type === 'select'"
                        v-model="form.answers[field.key]"
                        :required="Boolean(field.required)"
                        class="w-full h-9 rounded-xl border border-input bg-card px-3 text-xs font-semibold"
                    >
                        <option value="">-- Pilih Opsi --</option>
                        <option v-for="(opt, oIdx) in field.options || []" :key="oIdx" :value="opt.label">
                            {{ opt.label }}
                        </option>
                    </select>

                    <div v-else-if="field.type === 'checkbox'" class="space-y-1.5">
                        <label
                            v-for="(opt, oIdx) in field.options || []"
                            :key="oIdx"
                            class="flex items-center gap-2 p-2.5 rounded-xl border bg-card cursor-pointer hover:border-primary/40"
                        >
                            <input
                                type="checkbox"
                                :checked="(form.answers[field.key] || []).includes(opt.label)"
                                @change="toggleCheckboxOption(field.key, opt.label)"
                            />
                            <span class="font-medium">{{ opt.label }}</span>
                        </label>
                    </div>

                    <p v-if="form.errors[`answers.${field.key}`]" class="text-[11px] text-destructive">
                        {{ form.errors[`answers.${field.key}`] }}
                    </p>
                </div>

                <!-- WhatsApp Phone (Physical Services) -->
                <div v-if="needsPhysicalContact" class="space-y-1">
                    <Label class="text-xs font-bold">Nomor WhatsApp Aktif *</Label>
                    <Input
                        v-model="form.customer_phone"
                        type="text"
                        placeholder="0812xxxxxxxx"
                        required
                        class="text-xs bg-card"
                    />
                    <p v-if="form.errors.customer_phone" class="text-[11px] text-destructive">
                        {{ form.errors.customer_phone }}
                    </p>
                </div>

                <!-- Map Pickers (when needed) -->
                <div v-if="needsMapPickup" class="space-y-2 p-3 rounded-xl border bg-card">
                    <Label class="text-xs font-bold">Titik Lokasi Penjemputan / Kunjungan *</Label>
                    <OpenStreetMapPicker
                        :lat="form.pickup_lat"
                        :lng="form.pickup_lng"
                        :address="form.pickup_address"
                        :default-lat="settings.workshop_lat"
                        :default-lng="settings.workshop_lng"
                        @update:lat="(v) => (form.pickup_lat = v)"
                        @update:lng="(v) => (form.pickup_lng = v)"
                        @update:address="(v) => (form.pickup_address = v)"
                    />
                    <p v-if="form.errors.pickup_address" class="text-[11px] text-destructive">
                        {{ form.errors.pickup_address }}
                    </p>
                </div>

                <div v-if="needsMapDropoff" class="space-y-2 p-3 rounded-xl border bg-card">
                    <Label class="text-xs font-bold">Titik Tujuan Pengantaran *</Label>
                    <OpenStreetMapPicker
                        :lat="form.dropoff_lat"
                        :lng="form.dropoff_lng"
                        :address="form.dropoff_address"
                        :default-lat="settings.workshop_lat"
                        :default-lng="settings.workshop_lng"
                        @update:lat="(v) => (form.dropoff_lat = v)"
                        @update:lng="(v) => (form.dropoff_lng = v)"
                        @update:address="(v) => (form.dropoff_address = v)"
                    />
                    <p v-if="form.errors.dropoff_address" class="text-[11px] text-destructive">
                        {{ form.errors.dropoff_address }}
                    </p>
                </div>

                <!-- Evidence Upload -->
                <div v-if="serviceForm.fulfillment_mode !== 'digital_instant'" class="space-y-1.5">
                    <Label class="text-xs font-bold">
                        Foto / Video Kondisi Awal
                        <span v-if="serviceForm.require_evidence_upload" class="text-destructive">*</span>
                    </Label>
                    <label class="flex items-center justify-center gap-2 p-3 border border-dashed rounded-xl bg-card hover:bg-muted/30 cursor-pointer">
                        <Upload class="w-4 h-4 text-primary" />
                        <span class="font-semibold">
                            {{
                                form.evidence_files.length > 0
                                    ? `${form.evidence_files.length} file dipilih`
                                    : 'Pilih Foto / Video (Opsional / Sesuai Layanan)'
                            }}
                        </span>
                        <input
                            type="file"
                            multiple
                            accept="image/*,video/*"
                            class="hidden"
                            @change="(e) => (form.evidence_files = Array.from(e.target.files || []))"
                        />
                    </label>
                    <p v-if="form.errors.evidence_files" class="text-[11px] text-destructive">
                        {{ form.errors.evidence_files }}
                    </p>
                </div>

                <!-- Notes -->
                <div class="space-y-1">
                    <Label class="text-xs font-bold">Catatan Tambahan (Opsional)</Label>
                    <textarea
                        v-model="form.customer_notes"
                        rows="2"
                        placeholder="Catatan khusus untuk tim kami..."
                        class="w-full rounded-xl border border-input bg-card px-3 py-2 text-xs"
                    ></textarea>
                </div>

                <!-- Live Total Preview & Submit -->
                <div class="pt-3 border-t flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <span class="text-[10px] text-muted-foreground block">Estimasi Total</span>
                        <span class="text-base font-black text-primary tabular-nums">
                            {{ serviceForm.pricing_mode === 'quote' ? 'Dihitung Admin' : formatRupiah(grandTotal) }}
                        </span>
                        <span v-if="shippingEstimate.shipping_fee > 0" class="text-[10px] text-muted-foreground ml-1.5">
                            (termasuk ongkir {{ formatRupiah(shippingEstimate.shipping_fee) }})
                        </span>
                    </div>

                    <Button
                        type="submit"
                        size="sm"
                        class="h-10 px-5 text-xs font-bold rounded-xl gap-1.5 cursor-pointer"
                        :disabled="form.processing || !shippingEstimate.within_limit"
                    >
                        <Loader2 v-if="form.processing" class="w-4 h-4 animate-spin" />
                        <CheckCircle2 v-else class="w-4 h-4" />
                        <span>Kirim Form ke Chat</span>
                    </Button>
                </div>
            </form>
        </CardContent>
    </Card>
</template>
