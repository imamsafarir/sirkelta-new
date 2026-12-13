<script setup>
import { ref, computed, watch } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import OrderLiveChatPanel from '../../Components/OrderLiveChatPanel.vue';
import {
    ArrowLeft,
    CheckCircle2,
    XCircle,
    MapPin,
    ExternalLink,
    Save,
    Loader2,
    Wallet,
    Star,
    ClipboardList,
    SlidersHorizontal,
    CreditCard,
    Info,
    X,
    MessageCircle,
    Lock,
    RotateCcw,
    Check,
    ArrowRight,
} from 'lucide-vue-next';

const props = defineProps({
    order: { type: Object, required: true },
    activeOrders: { type: Array, default: () => [] },
    messages: { type: Array, default: () => [] },
    settings: { type: Object, required: true },
    isSuperadmin: { type: Boolean, default: false },
});

const page = usePage();
const chatPanelRef = ref(null);
const deliverableInputRef = ref(null);
const liveOrder = ref({ ...props.order });
const activePanel = ref(null); // null | 'send_form' | 'revision' | 'review'
const showDetailModal = ref(false);

const reviewForm = useForm({
    status: props.order.status,
    base_price: props.order.base_price,
    admin_adjustment_amount: props.order.admin_adjustment_amount,
    shipping_fee: props.order.shipping_fee,
    admin_notes: props.order.admin_notes || '',
    follow_up_plan: props.order.follow_up_plan || '',
    deliverable_url: props.order.deliverable_url || '',
    deliverable_files: [],
});

const paymentConfirmForm = useForm({
    action: 'approve',
    reason: '',
});

const sendFormRequest = useForm({
    note: '',
    is_revision: false,
    revision_fields: [],
});

const revisionFieldOptions = computed(() => {
    const dynamicLabels = (liveOrder.value.service_custom_fields || [])
        .map((f) => f.label)
        .filter(Boolean);
    const extras = ['Nomor WhatsApp', 'Alamat / Lokasi', 'Foto / Video Bukti', 'Catatan Tambahan'];
    return [...dynamicLabels, ...extras];
});

const toggleRevisionField = (label) => {
    const idx = sendFormRequest.revision_fields.indexOf(label);
    if (idx === -1) {
        sendFormRequest.revision_fields.push(label);
    } else {
        sendFormRequest.revision_fields.splice(idx, 1);
    }
};

const stepForm = useForm({
    step_index: 0,
    note: '',
});

const billForm = useForm({
    base_price: props.order.base_price,
    admin_adjustment_amount: props.order.admin_adjustment_amount,
    shipping_fee: props.order.shipping_fee,
    note: '',
});

const workflowSteps = computed(() => {
    return Array.isArray(liveOrder.value.workflow_steps) && liveOrder.value.workflow_steps.length > 0
        ? liveOrder.value.workflow_steps
        : ['Diskusi', 'ACC & Bayar', 'Dikerjakan', 'Selesai'];
});

const currentWorkflowIndex = computed(() => {
    if (liveOrder.value.status === 'completed') return workflowSteps.value.length;
    return Number(liveOrder.value.current_step_index || 0);
});

const nextStepIndex = computed(() => {
    const next = currentWorkflowIndex.value + 1;
    return next < workflowSteps.value.length ? next : null;
});

const advanceToStep = (idx) => {
    if (liveOrder.value.is_chat_closed || stepForm.processing) return;
    if (idx === workflowSteps.value.length - 1) {
        if (!confirm(`Tandai tahap akhir "${workflowSteps.value[idx]}" selesai & tutup ruang chat?`)) return;
    }
    stepForm.step_index = idx;
    stepForm.post(route('solution.admin.orders.step', liveOrder.value.id), {
        preserveScroll: true,
    });
};

const billPreviewTotal = computed(() =>
    Math.max(
        0,
        Number(billForm.base_price || 0) +
            Number(liveOrder.value.addons_amount || 0) +
            Number(billForm.admin_adjustment_amount || 0) +
            Number(billForm.shipping_fee || 0)
    )
);

const submitBillToChat = () => {
    billForm.post(route('solution.admin.orders.send-bill', liveOrder.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            billForm.reset('note');
            activePanel.value = null;
        },
    });
};

watch(
    () => props.order,
    (val) => {
        liveOrder.value = { ...val };
        reviewForm.status = val.status;
        reviewForm.base_price = val.base_price;
        reviewForm.admin_adjustment_amount = val.admin_adjustment_amount;
        reviewForm.shipping_fee = val.shipping_fee;
        reviewForm.admin_notes = val.admin_notes || '';
        reviewForm.follow_up_plan = val.follow_up_plan || '';
        reviewForm.deliverable_url = val.deliverable_url || '';
        billForm.base_price = val.base_price;
        billForm.admin_adjustment_amount = val.admin_adjustment_amount;
        billForm.shipping_fee = val.shipping_fee;
    },
    { deep: true }
);

const handleSnapshotUpdate = (snap) => {
    const changed =
        snap.status !== liveOrder.value.status ||
        snap.payment_status !== liveOrder.value.payment_status ||
        snap.form_submitted_at !== liveOrder.value.form_submitted_at ||
        snap.is_chat_closed !== liveOrder.value.is_chat_closed ||
        snap.rating !== liveOrder.value.rating;

    liveOrder.value = { ...liveOrder.value, ...snap };

    if (changed) {
        router.reload({ only: ['order'] });
    }
};

const togglePanel = (panel) => {
    activePanel.value = activePanel.value === panel ? null : panel;
    if (activePanel.value) {
        chatPanelRef.value?.scrollToChild('admin-inline-panel');
    }
};

const pushFormToChat = (isRevision = false) => {
    sendFormRequest.is_revision = isRevision;
    if (!isRevision) {
        sendFormRequest.revision_fields = [];
    }
    sendFormRequest.post(route('solution.admin.orders.send-form', liveOrder.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            sendFormRequest.reset('note', 'is_revision', 'revision_fields');
            activePanel.value = null;
        },
    });
};

const previewTotal = computed(() => {
    if (liveOrder.value.payment_status === 'paid') return Number(liveOrder.value.total_amount);
    return Math.max(
        0,
        Number(reviewForm.base_price || 0) +
            Number(liveOrder.value.addons_amount || 0) +
            Number(reviewForm.admin_adjustment_amount || 0) +
            Number(reviewForm.shipping_fee || 0)
    );
});

const submitReview = (quickStatus = null) => {
    if (quickStatus) {
        reviewForm.status = quickStatus;
    }
    reviewForm.post(route('solution.admin.orders.review', liveOrder.value.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            reviewForm.deliverable_files = [];
            if (deliverableInputRef.value) {
                deliverableInputRef.value.value = '';
            }
            activePanel.value = null;
        },
    });
};

const confirmPayment = (action) => {
    paymentConfirmForm.action = action;
    paymentConfirmForm.post(route('solution.admin.orders.confirm-payment', liveOrder.value.id), {
        preserveScroll: true,
    });
};

const needsPaymentVerification = computed(
    () =>
        liveOrder.value.payment_status === 'pending_verification' ||
        liveOrder.value.payment_status === 'cod_pending'
);

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const statusLabel = (s) =>
    ({
        chatting: 'Diskusi Chat',
        pending_review: 'Menunggu ACC',
        revision_needed: 'Perlu Info',
        approved: 'Disetujui (ACC)',
        in_progress: 'Dikerjakan',
        ready: 'Siap Diserahkan',
        completed: 'Selesai',
        cancelled: 'Dibatalkan',
    })[s] || s;
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        :title="`Admin Chat ${liveOrder.order_number}`"
    >
        <div class="max-w-4xl mx-auto space-y-3">
            <!-- Compact Single-Row Admin Chat Header -->
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-2.5 min-w-0">
                    <Link
                        :href="route('solution.admin.orders.index')"
                        class="h-8 w-8 rounded-xl border bg-card hover:bg-muted flex items-center justify-center text-muted-foreground hover:text-foreground shrink-0 transition-colors"
                        title="Kembali ke Antrean Pesanan"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>

                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-sm sm:text-base font-extrabold text-foreground truncate">
                                {{ liveOrder.customer?.name }} — {{ liveOrder.service_name }}
                            </h1>
                            <Badge variant="secondary" class="text-[10px] font-bold">
                                {{ statusLabel(liveOrder.status) }}
                            </Badge>
                            <Badge
                                :class="
                                    liveOrder.payment_status === 'paid'
                                        ? 'bg-emerald-600 text-white'
                                        : liveOrder.payment_status === 'pending_verification'
                                          ? 'bg-sky-600 text-white'
                                          : 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30'
                                "
                                class="text-[10px] font-extrabold"
                            >
                                {{
                                    liveOrder.payment_status === 'paid'
                                        ? 'LUNAS'
                                        : liveOrder.payment_status === 'pending_verification'
                                          ? 'CEK BUKTI BAYAR'
                                          : liveOrder.payment_status === 'cod_pending'
                                            ? 'COD'
                                            : 'BELUM BAYAR'
                                }}
                            </Badge>
                            <Badge v-if="liveOrder.keuangan_synced" class="bg-emerald-600 text-white text-[10px] gap-1">
                                <Wallet class="w-3 h-3" /> Keuangan
                            </Badge>
                        </div>
                        <p class="text-[11px] text-muted-foreground font-mono truncate">
                            {{ liveOrder.order_number }}
                            <span v-if="liveOrder.total_amount > 0" class="font-sans font-bold text-foreground ml-1.5">
                                • {{ formatRupiah(liveOrder.total_amount) }}
                            </span>
                        </p>
                    </div>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    class="h-8 px-2.5 text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                    @click="showDetailModal = true"
                >
                    <Info class="w-3.5 h-3.5 text-primary" />
                    <span>Data Customer</span>
                </Button>
            </div>

            <!-- Multi-Customer Active Chat Switcher -->
            <div v-if="activeOrders.length > 1" class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                <span class="text-[11px] font-bold text-muted-foreground shrink-0 mr-0.5">Chat Aktif:</span>
                <Link
                    v-for="ao in activeOrders"
                    :key="ao.id"
                    :href="route('solution.admin.orders.show', ao.id)"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11px] font-bold whitespace-nowrap transition-all shrink-0"
                    :class="
                        ao.id === liveOrder.id
                            ? 'bg-primary text-primary-foreground border-primary shadow-2xs'
                            : 'bg-card text-muted-foreground border-border hover:text-foreground hover:border-primary/40'
                    "
                >
                    <MessageCircle class="w-3 h-3 text-emerald-500" />
                    <span class="max-w-[160px] truncate">{{ ao.customer_name }} · {{ ao.service_name }}</span>
                    <span
                        v-if="ao.unread_customer_messages > 0 && ao.id !== liveOrder.id"
                        class="px-1.5 rounded-full text-[9px] bg-emerald-600 text-white"
                    >
                        {{ ao.unread_customer_messages }}
                    </span>
                </Link>
            </div>

            <!-- Interactive Custom Workflow Stepper Bar (Admin 1-Click Stage Control) -->
            <div
                v-if="liveOrder.status !== 'cancelled'"
                class="p-2.5 rounded-2xl bg-card border border-border/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5"
            >
                <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5 text-[11px]">
                    <button
                        v-for="(label, idx) in workflowSteps"
                        :key="idx"
                        type="button"
                        :disabled="liveOrder.is_chat_closed || stepForm.processing"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full border font-bold whitespace-nowrap shrink-0 transition-all cursor-pointer disabled:cursor-default"
                        :class="
                            idx < currentWorkflowIndex
                                ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-400 line-through'
                                : idx === currentWorkflowIndex
                                  ? 'bg-primary text-primary-foreground border-primary shadow-2xs'
                                  : 'bg-muted/40 border-border text-muted-foreground hover:border-primary/50 hover:text-foreground'
                        "
                        @click="advanceToStep(idx)"
                    >
                        <Check v-if="idx < currentWorkflowIndex" class="w-3 h-3 stroke-[3]" />
                        <span>{{ label }}</span>
                    </button>
                </div>

                <Button
                    v-if="!liveOrder.is_chat_closed && nextStepIndex !== null"
                    type="button"
                    size="sm"
                    class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer shrink-0"
                    :disabled="stepForm.processing"
                    @click="advanceToStep(nextStepIndex)"
                >
                    <Loader2 v-if="stepForm.processing" class="w-3.5 h-3.5 animate-spin" />
                    <template v-else>
                        <span>Lanjut: {{ workflowSteps[nextStepIndex] }}</span>
                        <ArrowRight class="w-3.5 h-3.5" />
                    </template>
                </Button>
            </div>

            <!-- FULL-FOCUS ADMIN REALTIME CHAT WORKSPACE -->
            <OrderLiveChatPanel
                ref="chatPanelRef"
                :order-id="liveOrder.id"
                :order-number="liveOrder.order_number"
                :initial-messages="messages"
                :as-admin="true"
                :is-chat-closed="Boolean(liveOrder.is_chat_closed)"
                :full-height="true"
                @snapshot-updated="handleSnapshotUpdate"
                @open-admin-review="togglePanel('review')"
                @open-admin-revision="togglePanel('revision')"
            >
                <!-- 1. Inline Admin Action Panel inside Chat (Send Form, Request Revision, OR ACC/Pricing/Deliverables) -->
                <template v-if="activePanel && !liveOrder.is_chat_closed" #inline-form>
                    <!-- Panel A: Send Form to Customer Chat -->
                    <Card
                        v-if="activePanel === 'send_form'"
                        id="admin-inline-panel"
                        class="rounded-2xl border-2 border-primary/40 bg-card shadow-xs"
                    >
                        <CardContent class="p-4 space-y-3 text-xs">
                            <div class="flex items-center justify-between gap-2 border-b pb-2">
                                <div class="flex items-center gap-1.5 font-extrabold text-sm text-foreground">
                                    <ClipboardList class="w-4 h-4 text-primary shrink-0" />
                                    <span>Kirim Form Pesanan ke Chat</span>
                                </div>
                                <button type="button" class="text-muted-foreground hover:text-foreground cursor-pointer" @click="activePanel = null">
                                    <X class="w-4 h-4" />
                                </button>
                            </div>
                            <p class="text-muted-foreground">
                                Pelanggan akan langsung menerima kartu form interaktif <strong>{{ liveOrder.service_name }}</strong> di kolom chat mereka.
                            </p>
                            <form class="space-y-2.5" @submit.prevent="pushFormToChat(false)">
                                <Input
                                    v-model="sendFormRequest.note"
                                    type="text"
                                    placeholder="Pesan pengantar opsional (cth: Silakan isi detail pesanan di bawah ya kak)..."
                                    class="text-xs bg-background"
                                />
                                <div class="flex justify-end gap-2">
                                    <Button type="button" variant="ghost" size="sm" class="h-8 text-xs cursor-pointer" @click="activePanel = null">
                                        Batal
                                    </Button>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        class="h-8 px-3.5 text-xs font-bold gap-1.5 rounded-xl cursor-pointer"
                                        :disabled="sendFormRequest.processing"
                                    >
                                        <Loader2 v-if="sendFormRequest.processing" class="w-3.5 h-3.5 animate-spin" />
                                        <ClipboardList v-else class="w-3.5 h-3.5" />
                                        <span>{{ liveOrder.form_requested_at ? 'Kirim Ulang Form' : 'Kirim Form Sekarang' }}</span>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <!-- Panel A2: Request Form Revision from Customer -->
                    <Card
                        v-else-if="activePanel === 'revision'"
                        id="admin-inline-panel"
                        class="rounded-2xl border-2 border-amber-500/45 bg-card shadow-xs"
                    >
                        <CardContent class="p-4 space-y-3 text-xs">
                            <div class="flex items-center justify-between gap-2 border-b pb-2">
                                <div class="flex items-center gap-1.5 font-extrabold text-sm text-amber-700 dark:text-amber-400">
                                    <RotateCcw class="w-4 h-4 shrink-0" />
                                    <span>Minta Revisi Form ke Pelanggan</span>
                                </div>
                                <button type="button" class="text-muted-foreground hover:text-foreground cursor-pointer" @click="activePanel = null">
                                    <X class="w-4 h-4" />
                                </button>
                            </div>
                            <p class="text-muted-foreground">
                                Pilih bagian yang ingin direvisi / dijelaskan lebih lanjut oleh pelanggan, lalu tambahkan catatan singkat:
                            </p>
                            <form class="space-y-3" @submit.prevent="pushFormToChat(true)">
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="label in revisionFieldOptions"
                                        :key="label"
                                        type="button"
                                        class="px-2.5 py-1 rounded-full text-[11px] font-bold border transition-all cursor-pointer"
                                        :class="
                                            sendFormRequest.revision_fields.includes(label)
                                                ? 'bg-amber-600 text-white border-amber-600'
                                                : 'bg-background text-muted-foreground border-border hover:border-amber-500/50 hover:text-foreground'
                                        "
                                        @click="toggleRevisionField(label)"
                                    >
                                        {{ sendFormRequest.revision_fields.includes(label) ? '✓ ' : '+ ' }}{{ label }}
                                    </button>
                                </div>

                                <textarea
                                    v-model="sendFormRequest.note"
                                    rows="2"
                                    placeholder="Jelaskan detail revisi yang diminta (cth: Mohon jelaskan lagi keluhan detail & unggah foto bagian depan)..."
                                    class="w-full rounded-xl border border-input bg-background px-3 py-2 text-xs"
                                ></textarea>
                                <div class="flex justify-end gap-2">
                                    <Button type="button" variant="ghost" size="sm" class="h-8 text-xs cursor-pointer" @click="activePanel = null">
                                        Batal
                                    </Button>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        class="h-8 px-3.5 text-xs font-bold gap-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white cursor-pointer"
                                        :disabled="sendFormRequest.processing"
                                    >
                                        <Loader2 v-if="sendFormRequest.processing" class="w-3.5 h-3.5 animate-spin" />
                                        <RotateCcw v-else class="w-3.5 h-3.5" />
                                        <span>Kirim Permintaan Revisi</span>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <!-- Panel A3: Flexible Send Payment Bill to Chat (Upfront / DP / Final) -->
                    <Card
                        v-else-if="activePanel === 'send_bill'"
                        id="admin-inline-panel"
                        class="rounded-2xl border-2 border-emerald-500/45 bg-card shadow-xs"
                    >
                        <CardContent class="p-4 space-y-3 text-xs">
                            <div class="flex items-center justify-between gap-2 border-b pb-2">
                                <div class="flex items-center gap-1.5 font-extrabold text-sm text-emerald-700 dark:text-emerald-400">
                                    <CreditCard class="w-4 h-4 shrink-0" />
                                    <span>Kirim Tagihan Pembayaran ke Chat</span>
                                </div>
                                <button type="button" class="text-muted-foreground hover:text-foreground cursor-pointer" @click="activePanel = null">
                                    <X class="w-4 h-4" />
                                </button>
                            </div>
                            <p class="text-muted-foreground">
                                Kirim kartu pembayaran (QRIS/VA, Transfer Manual, atau COD) kapan saja sesuai kesepakatan di chat (DP, harga hasil diagnosa, atau pelunasan).
                            </p>
                            <form class="space-y-3" @submit.prevent="submitBillToChat">
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <div class="space-y-1">
                                        <Label class="text-[10px] font-bold">Biaya Layanan / DP (Rp)</Label>
                                        <Input v-model="billForm.base_price" type="number" min="0" class="text-xs bg-background h-8" required />
                                    </div>
                                    <div class="space-y-1">
                                        <Label class="text-[10px] font-bold">Tambahan / Diskon (Rp)</Label>
                                        <Input v-model="billForm.admin_adjustment_amount" type="number" class="text-xs bg-background h-8" />
                                    </div>
                                    <div class="space-y-1">
                                        <Label class="text-[10px] font-bold">Ongkir (Rp)</Label>
                                        <Input v-model="billForm.shipping_fee" type="number" min="0" class="text-xs bg-background h-8" />
                                    </div>
                                </div>
                                <Input
                                    v-model="billForm.note"
                                    type="text"
                                    placeholder="Keterangan tagihan opsional (cth: Hasil diagnosa ganti LCD + ongkir)..."
                                    class="text-xs bg-background"
                                />
                                <p v-if="billForm.errors.base_price" class="text-[11px] text-destructive font-medium">
                                    {{ billForm.errors.base_price }}
                                </p>
                                <div class="flex items-center justify-between gap-2 pt-1 border-t">
                                    <div class="font-extrabold text-foreground">
                                        Total Tagihan: <span class="text-primary tabular-nums">{{ formatRupiah(billPreviewTotal) }}</span>
                                    </div>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        class="h-8 px-3.5 text-xs font-bold gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer"
                                        :disabled="billForm.processing || billPreviewTotal <= 0"
                                    >
                                        <Loader2 v-if="billForm.processing" class="w-3.5 h-3.5 animate-spin" />
                                        <CreditCard v-else class="w-3.5 h-3.5" />
                                        <span>Kirim Tagihan ke Chat</span>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>

                    <!-- Panel B: ACC, Pricing Adjustment, Status & Deliverables Upload -->
                    <Card
                        v-else-if="activePanel === 'review'"
                        id="admin-inline-panel"
                        class="rounded-2xl border-2 border-primary/40 bg-card shadow-xs"
                    >
                        <CardContent class="p-4 sm:p-5 space-y-3.5 text-xs">
                            <div class="flex items-center justify-between gap-2 border-b pb-2.5">
                                <div class="flex items-center gap-1.5 font-extrabold text-sm text-foreground">
                                    <SlidersHorizontal class="w-4 h-4 text-primary shrink-0" />
                                    <span>Konfirmasi Form, ACC Harga & Kirim Hasil</span>
                                </div>
                                <button type="button" class="text-muted-foreground hover:text-foreground cursor-pointer" @click="activePanel = null">
                                    <X class="w-4 h-4" />
                                </button>
                            </div>

                            <form class="space-y-3.5" @submit.prevent="submitReview()">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div class="space-y-1">
                                        <Label class="text-[11px] font-bold">Status Pengerjaan</Label>
                                        <select
                                            v-model="reviewForm.status"
                                            class="w-full h-9 rounded-xl border border-input bg-background px-3 text-xs font-semibold"
                                        >
                                            <option value="chatting">Diskusi Awal (Live Chat)</option>
                                            <option value="pending_review">Menunggu Review Admin</option>
                                            <option value="revision_needed">Perlu Info Tambahan Customer</option>
                                            <option value="approved">Disetujui (ACC - Kirim Tagihan)</option>
                                            <option value="in_progress">Sedang Dijemput / Dikerjakan</option>
                                            <option value="ready">Selesai Dikerjakan / Siap Diserahkan</option>
                                            <option value="completed">Tuntas & Tutup Chat</option>
                                            <option value="cancelled">Dibatalkan</option>
                                        </select>
                                    </div>

                                    <div class="space-y-1">
                                        <Label class="text-[11px] font-bold">Rencana Tindak Lanjut Singkat</Label>
                                        <Input
                                            v-model="reviewForm.follow_up_plan"
                                            type="text"
                                            placeholder="Cth: Kurir jemput jam 14.00 / Estimasi 2 hari"
                                            class="text-xs bg-background"
                                        />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 p-3 rounded-xl bg-muted/30 border">
                                    <div class="space-y-1">
                                        <Label class="text-[10px] font-bold">Harga Dasar (Rp)</Label>
                                        <Input v-model="reviewForm.base_price" type="number" :disabled="liveOrder.payment_status === 'paid'" class="text-xs bg-card h-8" />
                                    </div>
                                    <div class="space-y-1">
                                        <Label class="text-[10px] font-bold">Tambahan / Diskon (Rp)</Label>
                                        <Input v-model="reviewForm.admin_adjustment_amount" type="number" :disabled="liveOrder.payment_status === 'paid'" class="text-xs bg-card h-8" />
                                    </div>
                                    <div class="space-y-1">
                                        <Label class="text-[10px] font-bold">Ongkir (Rp)</Label>
                                        <Input v-model="reviewForm.shipping_fee" type="number" :disabled="liveOrder.payment_status === 'paid'" class="text-xs bg-card h-8" />
                                    </div>
                                    <div class="sm:col-span-3 pt-1.5 border-t flex justify-between font-extrabold text-foreground">
                                        <span>Total Tagihan (Add-ons {{ formatRupiah(liveOrder.addons_amount) }})</span>
                                        <span class="text-primary tabular-nums">{{ formatRupiah(previewTotal) }}</span>
                                    </div>
                                </div>

                                <div class="space-y-1">
                                    <Label class="text-[11px] font-bold">Catatan Diagnosa / Keterangan Admin</Label>
                                    <textarea
                                        v-model="reviewForm.admin_notes"
                                        rows="2"
                                        placeholder="Tulis rincian pemeriksaan atau instruksi..."
                                        class="w-full rounded-xl border border-input bg-background px-3 py-2 text-xs"
                                    ></textarea>
                                </div>

                                <div class="space-y-1.5 pt-1 border-t">
                                    <Label class="text-[11px] font-bold">Upload Hasil Pengerjaan / File Desain / Link</Label>
                                    <input
                                        ref="deliverableInputRef"
                                        type="file"
                                        multiple
                                        accept=".jpg,.jpeg,.png,.webp,.mp4,.pdf,.zip"
                                        class="block w-full text-xs text-muted-foreground file:mr-3 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:bg-primary/10 file:text-primary file:font-bold"
                                        @change="(e) => (reviewForm.deliverable_files = Array.from(e.target.files || []))"
                                    />
                                    <Input
                                        v-model="reviewForm.deliverable_url"
                                        type="url"
                                        placeholder="Atau tautan hasil eksternal (Google Drive / Figma / Video)..."
                                        class="text-xs bg-background h-8"
                                    />
                                </div>

                                <div class="flex items-center justify-end gap-2 pt-1">
                                    <Button
                                        v-if="liveOrder.status === 'pending_review'"
                                        type="button"
                                        size="sm"
                                        class="h-8 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold gap-1 rounded-xl cursor-pointer"
                                        :disabled="reviewForm.processing"
                                        @click="submitReview('approved')"
                                    >
                                        <CheckCircle2 class="w-3.5 h-3.5" />
                                        <span>ACC & Kirim Tagihan</span>
                                    </Button>

                                    <Button type="submit" size="sm" class="h-8 gap-1.5 text-xs font-bold rounded-xl cursor-pointer" :disabled="reviewForm.processing">
                                        <Loader2 v-if="reviewForm.processing" class="w-3.5 h-3.5 animate-spin" />
                                        <Save v-else class="w-3.5 h-3.5" />
                                        <span>Simpan Perubahan</span>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </template>

                <!-- 2. Inline Payment Verification Card inside Chat (Auto-appears when customer uploads proof / COD) -->
                <template v-if="needsPaymentVerification" #inline-payment>
                    <Card
                        id="admin-payment-verify"
                        class="rounded-2xl border-2 border-sky-500/45 bg-card shadow-xs"
                    >
                        <CardContent class="p-4 space-y-3 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 font-extrabold text-sm text-foreground">
                                    <CreditCard class="w-4 h-4 text-sky-600" />
                                    <span>
                                        {{
                                            liveOrder.payment_status === 'cod_pending'
                                                ? 'Konfirmasi Pelunasan COD'
                                                : 'Verifikasi Bukti Pembayaran'
                                        }}
                                    </span>
                                </div>
                                <span class="font-black text-sm text-primary tabular-nums">
                                    {{ formatRupiah(liveOrder.total_amount) }}
                                </span>
                            </div>

                            <div v-if="liveOrder.payment_proof_url" class="rounded-xl overflow-hidden border bg-muted/20 max-w-xs">
                                <a :href="liveOrder.payment_proof_url" target="_blank" rel="noopener">
                                    <img :src="liveOrder.payment_proof_url" alt="Bukti Transfer" class="max-h-52 w-full object-contain" />
                                </a>
                            </div>

                            <div class="flex items-center gap-2 flex-wrap">
                                <Button
                                    type="button"
                                    size="sm"
                                    class="h-8 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold gap-1.5 rounded-xl cursor-pointer"
                                    :disabled="paymentConfirmForm.processing"
                                    @click="confirmPayment('approve')"
                                >
                                    <CheckCircle2 class="w-3.5 h-3.5" />
                                    <span>Setujui LUNAS</span>
                                </Button>

                                <Button
                                    v-if="liveOrder.payment_status === 'pending_verification'"
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    class="h-8 text-xs font-bold gap-1.5 rounded-xl cursor-pointer"
                                    :disabled="paymentConfirmForm.processing"
                                    @click="confirmPayment('reject')"
                                >
                                    <XCircle class="w-3.5 h-3.5" />
                                    <span>Tolak Bukti</span>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </template>

                <!-- 3. Inline Customer Rating Summary inside Chat (when rated) -->
                <template v-if="liveOrder.rating !== null" #inline-rating>
                    <Card class="rounded-2xl border border-amber-500/35 bg-card shadow-2xs">
                        <CardContent class="p-4 space-y-2 text-xs">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-1.5 font-extrabold text-foreground">
                                    <Star class="w-4 h-4 fill-amber-400 text-amber-400" />
                                    <span>Penilaian Customer</span>
                                </div>
                                <span v-if="liveOrder.rated_at" class="text-[10px] text-muted-foreground">{{ liveOrder.rated_at }}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="inline-flex items-center gap-0.5">
                                    <Star
                                        v-for="star in 5"
                                        :key="star"
                                        class="w-4 h-4"
                                        :class="star <= liveOrder.rating ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/30'"
                                    />
                                </div>
                                <span class="font-extrabold text-foreground tabular-nums">{{ liveOrder.rating }}/5</span>
                            </div>
                            <p v-if="liveOrder.review_comment" class="text-muted-foreground bg-muted/30 p-2.5 rounded-xl border whitespace-pre-wrap">
                                "{{ liveOrder.review_comment }}"
                            </p>
                        </CardContent>
                    </Card>
                </template>

                <!-- 4. Admin Contextual Action Bar right above the Chat Input -->
                <template v-if="!liveOrder.is_chat_closed" #action-bar>
                    <Button
                        type="button"
                        :variant="activePanel === 'send_form' ? 'default' : 'outline'"
                        size="sm"
                        class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        @click="togglePanel('send_form')"
                    >
                        <ClipboardList class="w-3.5 h-3.5" />
                        <span>{{ liveOrder.form_requested_at ? 'Kirim Ulang Form' : 'Kirim Form' }}</span>
                    </Button>

                    <Button
                        v-if="liveOrder.form_submitted_at && liveOrder.payment_status !== 'paid'"
                        type="button"
                        :variant="activePanel === 'revision' ? 'default' : 'outline'"
                        size="sm"
                        class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        @click="togglePanel('revision')"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span>Minta Revisi</span>
                    </Button>

                    <Button
                        v-if="liveOrder.payment_status === 'unpaid'"
                        type="button"
                        :variant="activePanel === 'send_bill' ? 'default' : 'outline'"
                        size="sm"
                        class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        @click="togglePanel('send_bill')"
                    >
                        <CreditCard class="w-3.5 h-3.5 text-emerald-600" />
                        <span>Kirim Tagihan</span>
                    </Button>

                    <Button
                        type="button"
                        :variant="activePanel === 'review' ? 'default' : 'outline'"
                        size="sm"
                        class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        @click="togglePanel('review')"
                    >
                        <SlidersHorizontal class="w-3.5 h-3.5" />
                        <span>Hasil & Detail</span>
                    </Button>

                    <Button
                        v-if="liveOrder.status === 'pending_review'"
                        type="button"
                        size="sm"
                        class="h-8 px-3 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        :disabled="reviewForm.processing"
                        @click="submitReview('approved')"
                    >
                        <CheckCircle2 class="w-3.5 h-3.5" />
                        <span>ACC Cepat</span>
                    </Button>

                    <Button
                        v-if="needsPaymentVerification"
                        type="button"
                        size="sm"
                        class="h-8 px-3 bg-sky-600 hover:bg-sky-700 text-white text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        @click="() => chatPanelRef?.scrollToChild('admin-payment-verify')"
                    >
                        <CreditCard class="w-3.5 h-3.5" />
                        <span>Verifikasi Bayar</span>
                    </Button>
                </template>
            </OrderLiveChatPanel>

            <!-- Modal: Data Customer, Form Answers, Peta & Bukti Awal -->
            <div
                v-if="showDetailModal"
                class="fixed inset-0 z-50 bg-background/80 backdrop-blur-xs flex items-center justify-center p-4"
                @click.self="showDetailModal = false"
            >
                <div class="bg-card border rounded-2xl shadow-2xl max-w-lg w-full max-h-[88vh] overflow-y-auto p-5 space-y-4 text-xs">
                    <div class="flex items-center justify-between border-b pb-3">
                        <div>
                            <h2 class="text-sm font-extrabold text-foreground">Data Pengajuan Customer</h2>
                            <p class="text-[11px] text-muted-foreground font-mono">{{ liveOrder.order_number }}</p>
                        </div>
                        <button type="button" class="text-muted-foreground hover:text-foreground p-1 cursor-pointer" @click="showDetailModal = false">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <span class="text-muted-foreground block">Nama & Email</span>
                            <span class="font-bold text-foreground">{{ liveOrder.customer?.name }} ({{ liveOrder.customer?.email }})</span>
                        </div>
                        <div v-if="liveOrder.customer?.phone">
                            <span class="text-muted-foreground block">WhatsApp</span>
                            <span class="font-bold text-foreground font-mono">{{ liveOrder.customer.phone }}</span>
                        </div>
                    </div>

                    <div v-if="(liveOrder.form_answers || []).length > 0" class="space-y-1.5 pt-2 border-t">
                        <span class="font-bold text-foreground block">Isian Form Layanan:</span>
                        <div
                            v-for="ans in liveOrder.form_answers"
                            :key="ans.key"
                            class="p-2.5 rounded-xl bg-muted/30 border flex justify-between gap-2"
                        >
                            <span class="text-muted-foreground">{{ ans.label }}</span>
                            <span class="font-bold text-foreground text-right">
                                {{ Array.isArray(ans.value) ? ans.value.join(', ') : ans.value }}
                            </span>
                        </div>
                    </div>

                    <div v-if="liveOrder.customer_notes" class="pt-2 border-t">
                        <span class="font-bold text-foreground block">Catatan Customer:</span>
                        <p class="text-muted-foreground mt-0.5 whitespace-pre-wrap">{{ liveOrder.customer_notes }}</p>
                    </div>

                    <div v-if="liveOrder.pickup_address" class="pt-2 border-t space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-foreground flex items-center gap-1">
                                <MapPin class="w-3.5 h-3.5 text-primary" /> Lokasi ({{ liveOrder.distance_km }} km)
                            </span>
                            <a
                                v-if="liveOrder.pickup_lat && liveOrder.pickup_lng"
                                :href="`https://www.openstreetmap.org/?mlat=${liveOrder.pickup_lat}&mlon=${liveOrder.pickup_lng}#map=17/${liveOrder.pickup_lat}/${liveOrder.pickup_lng}`"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-1 text-primary font-bold hover:underline"
                            >
                                <span>Buka Peta</span>
                                <ExternalLink class="w-3 h-3" />
                            </a>
                        </div>
                        <p class="text-muted-foreground">{{ liveOrder.pickup_address }}</p>
                        <p v-if="liveOrder.dropoff_address" class="text-muted-foreground">
                            <strong>Tujuan:</strong> {{ liveOrder.dropoff_address }}
                        </p>
                    </div>

                    <div v-if="(liveOrder.evidence_files || []).length > 0" class="pt-2 border-t space-y-2">
                        <span class="font-bold text-foreground block">Bukti Foto / Video Awal:</span>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div v-for="(ev, idx) in liveOrder.evidence_files" :key="idx" class="rounded-xl overflow-hidden border">
                                <video v-if="ev.type === 'video'" :src="ev.url" controls class="h-24 w-full object-cover" />
                                <a v-else :href="ev.url" target="_blank" rel="noopener">
                                    <img :src="ev.url" class="h-24 w-full object-cover" />
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </DashboardLayout>
</template>
