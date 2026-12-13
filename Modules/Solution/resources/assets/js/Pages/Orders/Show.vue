<script setup>
import { ref, computed, watch, onMounted } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Label } from '@/components/ui/label';
import OrderLiveChatPanel from '../../Components/OrderLiveChatPanel.vue';
import InlineOrderFormCard from '../../Components/InlineOrderFormCard.vue';
import {
    ArrowLeft,
    CheckCircle2,
    CreditCard,
    Download,
    ExternalLink,
    FileText,
    Lock,
    MapPin,
    Sparkles,
    Upload,
    Loader2,
    Banknote,
    ShieldCheck,
    Star,
    MessageCircle,
    ClipboardList,
    Info,
    X,
    Check,
} from 'lucide-vue-next';

const props = defineProps({
    order: { type: Object, required: true },
    customerOrders: { type: Array, default: () => [] },
    messages: { type: Array, default: () => [] },
    settings: { type: Object, required: true },
    isManager: { type: Boolean, default: false },
});

const page = usePage();
const chatPanelRef = ref(null);
const liveOrder = ref({ ...props.order });
const showInlineForm = ref(Boolean(props.order.can_submit_form));
const showDetailModal = ref(false);
const completeForm = useForm({});

watch(
    () => props.order,
    (val) => {
        liveOrder.value = { ...val };
        if (val.can_submit_form) {
            showInlineForm.value = true;
            chatPanelRef.value?.scrollToChild('inline-form-section');
        }
    },
    { deep: true }
);

const handleSnapshotUpdate = (snap) => {
    const prevCanPay = liveOrder.value.can_pay;
    const prevPaymentStatus = liveOrder.value.payment_status;
    const prevStatus = liveOrder.value.status;
    const prevCanSubmitForm = liveOrder.value.can_submit_form;
    const prevCanComplete = liveOrder.value.can_complete;
    const prevClosed = liveOrder.value.is_chat_closed;

    liveOrder.value = { ...liveOrder.value, ...snap };

    if (!prevCanSubmitForm && snap.can_submit_form) {
        showInlineForm.value = true;
        chatPanelRef.value?.scrollToChild('inline-form-section');
    }

    if (
        (!prevCanPay && snap.can_pay) ||
        prevPaymentStatus !== snap.payment_status ||
        prevStatus !== snap.status ||
        prevCanComplete !== snap.can_complete ||
        prevClosed !== snap.is_chat_closed
    ) {
        router.reload({ only: ['order'] });
    }
};

const completeOrderAndCloseChat = () => {
    if (
        !confirm(
            'Tandai pesanan ini SELESAI dan tutup ruang chat realtime? Setelah ditutup, Anda dapat langsung memberikan rating bintang 1–5.'
        )
    ) {
        return;
    }
    completeForm.post(route('solution.orders.complete', liveOrder.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            chatPanelRef.value?.scrollToChild('rating-section');
        },
    });
};

const openInlineFormInChat = () => {
    showInlineForm.value = true;
    chatPanelRef.value?.scrollToChild('inline-form-section');
};

const defaultPayMethod = () => {
    if (props.settings.payment?.midtrans_enabled) return 'midtrans';
    if (props.settings.payment?.manual_enabled) return 'manual_bank';
    if (props.settings.payment?.cod_enabled && props.order.allow_cod) return 'cod';
    return 'manual_bank';
};

const payForm = useForm({
    payment_method: defaultPayMethod(),
    payment_proof: null,
});

const hoverRating = ref(0);
const ratingForm = useForm({
    rating: 0,
    review_comment: '',
});

const ratingLabels = {
    1: 'Sangat Kurang',
    2: 'Kurang Memuaskan',
    3: 'Cukup Baik',
    4: 'Memuaskan',
    5: 'Sangat Memuaskan',
};

const activeRatingDisplay = computed(() => hoverRating.value || ratingForm.rating);

const submitRating = () => {
    if (ratingForm.rating < 1 || ratingForm.rating > 5) return;
    ratingForm.post(route('solution.orders.rate', liveOrder.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            hoverRating.value = 0;
        },
    });
};

const canUseCod = computed(() => {
    return (
        props.settings.payment?.cod_enabled &&
        liveOrder.value.allow_cod &&
        ['workshop', 'onsite', 'point_to_point'].includes(liveOrder.value.fulfillment_mode)
    );
});

const hasDeliverables = computed(() => {
    return (
        liveOrder.value.has_digital_download ||
        Boolean(liveOrder.value.deliverable_url) ||
        (liveOrder.value.deliverable_files || []).length > 0 ||
        liveOrder.value.deliverables_locked_count > 0
    );
});

const loadMidtransSnapJs = () => {
    return new Promise((resolve) => {
        if (typeof window !== 'undefined' && window.snap) {
            resolve(window.snap);
            return;
        }
        const isProd = props.settings.payment?.midtrans_mode === 'production';
        const src = isProd
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js';

        const existing = document.getElementById('midtrans-snap-script');
        if (existing) {
            existing.addEventListener('load', () => resolve(window.snap));
            return;
        }

        const s = document.createElement('script');
        s.id = 'midtrans-snap-script';
        s.src = src;
        s.setAttribute('data-client-key', props.settings.payment?.midtrans_client_key || '');
        s.onload = () => resolve(window.snap);
        document.head.appendChild(s);
    });
};

const openSnapPopup = async (token) => {
    if (!token) return;
    const snap = await loadMidtransSnapJs();
    if (!snap) return;

    snap.pay(token, {
        onSuccess: () => {
            router.post(route('solution.orders.verify-midtrans', liveOrder.value.id), {}, { preserveScroll: true });
        },
        onPending: () => {
            router.post(route('solution.orders.verify-midtrans', liveOrder.value.id), {}, { preserveScroll: true });
        },
        onError: () => {},
        onClose: () => {},
    });
};

onMounted(() => {
    if (props.order.midtrans_snap_token && props.order.payment_status === 'unpaid') {
        openSnapPopup(props.order.midtrans_snap_token);
    }
});

const submitPayment = () => {
    payForm.post(route('solution.orders.pay', liveOrder.value.id), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            if (payForm.payment_method === 'midtrans' && page.props.order?.midtrans_snap_token) {
                openSnapPopup(page.props.order.midtrans_snap_token);
            }
        },
    });
};

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const statusLabel = (s) =>
    ({
        chatting: 'Diskusi Chat',
        pending_review: 'Menunggu ACC',
        revision_needed: 'Perlu Info',
        approved: 'Disetujui',
        in_progress: 'Dikerjakan',
        ready: 'Siap Diserahkan',
        completed: 'Selesai',
        cancelled: 'Dibatalkan',
    })[s] || s;

const workflowSteps = computed(() => {
    return Array.isArray(liveOrder.value.workflow_steps) && liveOrder.value.workflow_steps.length > 0
        ? liveOrder.value.workflow_steps
        : ['Diskusi', 'ACC & Bayar', 'Dikerjakan', 'Selesai'];
});

const currentWorkflowIndex = computed(() => {
    if (liveOrder.value.status === 'completed') return workflowSteps.value.length;
    return Number(liveOrder.value.current_step_index || 0);
});
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        :title="`Chat ${liveOrder.service_name}`"
    >
        <div class="max-w-4xl mx-auto space-y-3">
            <!-- Compact Single-Row Chat Header -->
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <div class="flex items-center gap-2.5 min-w-0">
                    <Link
                        :href="route('solution.orders.index', { list: 1 })"
                        class="h-8 w-8 rounded-xl border bg-card hover:bg-muted flex items-center justify-center text-muted-foreground hover:text-foreground shrink-0 transition-colors"
                        title="Semua Ruang Chat Pesanan"
                    >
                        <ArrowLeft class="h-4 w-4" />
                    </Link>

                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-sm sm:text-base font-extrabold text-foreground truncate">
                                {{ liveOrder.service_name }}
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
                                          ? 'VERIFIKASI BAYAR'
                                          : liveOrder.payment_status === 'cod_pending'
                                            ? 'COD'
                                            : 'BELUM BAYAR'
                                }}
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

                <div class="flex items-center gap-1.5 shrink-0">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-8 px-2.5 text-xs font-bold gap-1.5 rounded-xl cursor-pointer"
                        @click="showDetailModal = true"
                    >
                        <Info class="w-3.5 h-3.5 text-primary" />
                        <span>Detail</span>
                    </Button>

                    <Link v-if="isManager" :href="route('solution.admin.orders.show', liveOrder.id)">
                        <Button variant="outline" size="sm" class="h-8 px-2.5 text-xs font-bold rounded-xl cursor-pointer">
                            Admin →
                        </Button>
                    </Link>
                </div>
            </div>

            <!-- Multi-Order Chat Switcher (only shown if customer has > 1 order) -->
            <div v-if="customerOrders.length > 1" class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                <span class="text-[11px] font-bold text-muted-foreground shrink-0 mr-0.5">Chat:</span>
                <Link
                    v-for="co in customerOrders"
                    :key="co.id"
                    :href="route('solution.orders.show', co.id)"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11px] font-bold whitespace-nowrap transition-all shrink-0"
                    :class="
                        co.id === liveOrder.id
                            ? 'bg-primary text-primary-foreground border-primary shadow-2xs'
                            : 'bg-card text-muted-foreground border-border hover:text-foreground hover:border-primary/40'
                    "
                >
                    <Lock v-if="co.is_chat_closed" class="w-3 h-3 opacity-70" />
                    <MessageCircle v-else class="w-3 h-3 text-emerald-500" />
                    <span class="max-w-[140px] truncate">{{ co.service_name }}</span>
                    <span
                        v-if="co.unread_messages_count > 0 && co.id !== liveOrder.id"
                        class="px-1.5 rounded-full text-[9px] bg-emerald-600 text-white"
                    >
                        {{ co.unread_messages_count }}
                    </span>
                </Link>
            </div>

            <!-- Compact Live Custom Workflow Progress Strip -->
            <div
                v-if="liveOrder.status !== 'cancelled'"
                class="flex items-center gap-x-2.5 gap-y-1 overflow-x-auto py-2 px-3 rounded-xl bg-card border border-border/70 text-[11px]"
            >
                <div
                    v-for="(label, idx) in workflowSteps"
                    :key="idx"
                    class="inline-flex items-center gap-1.5 whitespace-nowrap shrink-0"
                >
                    <template v-if="idx < currentWorkflowIndex">
                        <span class="w-4 h-4 rounded-full bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <Check class="w-2.5 h-2.5 stroke-[3]" />
                        </span>
                        <span class="line-through text-muted-foreground/75 font-medium">{{ label }}</span>
                    </template>
                    <template v-else-if="idx === currentWorkflowIndex">
                        <span class="relative flex h-2 w-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-primary opacity-60"></span>
                            <span class="relative inline-flex rounded-full h-2 w-2 bg-primary"></span>
                        </span>
                        <span class="font-extrabold text-primary">{{ label }}</span>
                    </template>
                    <template v-else>
                        <span class="w-2 h-2 rounded-full border border-muted-foreground/40"></span>
                        <span class="text-muted-foreground/60">{{ label }}</span>
                    </template>
                    <span v-if="idx < workflowSteps.length - 1" class="text-border ml-0.5">›</span>
                </div>
            </div>

            <!-- FULL-FOCUS REALTIME CHAT WORKSPACE (All Forms, Payment, Deliverables & Rating live inside!) -->
            <OrderLiveChatPanel
                ref="chatPanelRef"
                :order-id="liveOrder.id"
                :order-number="liveOrder.order_number"
                :initial-messages="messages"
                :as-admin="false"
                :is-chat-closed="Boolean(liveOrder.is_chat_closed)"
                :can-submit-form="Boolean(liveOrder.can_submit_form)"
                :is-inline-form-open="showInlineForm"
                :can-pay="Boolean(liveOrder.can_pay)"
                :can-rate="Boolean(liveOrder.can_rate)"
                :full-height="true"
                @snapshot-updated="handleSnapshotUpdate"
                @open-inline-form="openInlineFormInChat"
                @focus-payment="() => chatPanelRef?.scrollToChild('payment-section')"
                @focus-rating="() => chatPanelRef?.scrollToChild('rating-section')"
            >
                <!-- 1. Inline Order Form directly inside Chat -->
                <template v-if="showInlineForm && liveOrder.service_form && !liveOrder.is_chat_closed" #inline-form>
                    <InlineOrderFormCard
                        id="inline-form-section"
                        :order="liveOrder"
                        :service-form="liveOrder.service_form"
                        :settings="settings"
                        @submitted="showInlineForm = false"
                        @close="showInlineForm = false"
                    />
                </template>

                <!-- 2. Inline Payment Card directly inside Chat -->
                <template v-if="liveOrder.can_pay" #inline-payment>
                    <Card
                        id="payment-section"
                        class="rounded-2xl border-2 border-primary/40 bg-card shadow-xs"
                    >
                        <CardContent class="p-4 sm:p-5 space-y-3.5">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <CreditCard class="w-4 h-4 text-primary" />
                                    <h2 class="text-sm font-extrabold text-foreground">Bayar Pesanan</h2>
                                </div>
                                <span class="text-base font-black text-primary tabular-nums">
                                    {{ formatRupiah(liveOrder.total_amount) }}
                                </span>
                            </div>

                            <form class="space-y-3.5" @submit.prevent="submitPayment">
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <button
                                        v-if="settings.payment?.midtrans_enabled"
                                        type="button"
                                        class="p-2.5 rounded-xl border text-left text-xs cursor-pointer transition-all"
                                        :class="
                                            payForm.payment_method === 'midtrans'
                                                ? 'border-primary bg-primary/10 font-bold text-foreground'
                                                : 'border-border hover:bg-muted/40 text-muted-foreground'
                                        "
                                        @click="payForm.payment_method = 'midtrans'"
                                    >
                                        <Sparkles class="w-3.5 h-3.5 text-primary mb-1" />
                                        <div>Otomatis (QRIS/VA)</div>
                                    </button>

                                    <button
                                        v-if="settings.payment?.manual_enabled"
                                        type="button"
                                        class="p-2.5 rounded-xl border text-left text-xs cursor-pointer transition-all"
                                        :class="
                                            payForm.payment_method === 'manual_bank'
                                                ? 'border-primary bg-primary/10 font-bold text-foreground'
                                                : 'border-border hover:bg-muted/40 text-muted-foreground'
                                        "
                                        @click="payForm.payment_method = 'manual_bank'"
                                    >
                                        <CreditCard class="w-3.5 h-3.5 text-primary mb-1" />
                                        <div>Transfer Manual</div>
                                    </button>

                                    <button
                                        v-if="canUseCod"
                                        type="button"
                                        class="p-2.5 rounded-xl border text-left text-xs cursor-pointer transition-all"
                                        :class="
                                            payForm.payment_method === 'cod'
                                                ? 'border-emerald-600 bg-emerald-500/10 font-bold text-foreground'
                                                : 'border-border hover:bg-muted/40 text-muted-foreground'
                                        "
                                        @click="payForm.payment_method = 'cod'"
                                    >
                                        <Banknote class="w-3.5 h-3.5 text-emerald-600 mb-1" />
                                        <div>Bayar di Tempat (COD)</div>
                                    </button>
                                </div>

                                <div
                                    v-if="payForm.payment_method === 'manual_bank'"
                                    class="p-3 rounded-xl bg-muted/40 border space-y-2.5 text-xs"
                                >
                                    <div>
                                        <span class="text-muted-foreground block text-[10px]">Transfer ke Rekening Resmi:</span>
                                        <div class="font-extrabold text-foreground mt-0.5">
                                            {{ settings.payment?.bank_name }} —
                                            <span class="font-mono text-primary">{{ settings.payment?.bank_account_number }}</span>
                                        </div>
                                        <div class="text-[11px] text-muted-foreground">
                                            a.n. {{ settings.payment?.bank_account_holder }}
                                        </div>
                                    </div>

                                    <div class="space-y-1">
                                        <Label class="text-[11px] font-bold">Upload Bukti Transfer *</Label>
                                        <label class="flex items-center justify-center gap-2 p-2.5 border border-dashed rounded-xl bg-card hover:bg-muted/30 cursor-pointer">
                                            <Upload class="w-3.5 h-3.5 text-primary" />
                                            <span class="font-semibold truncate">
                                                {{ payForm.payment_proof ? payForm.payment_proof.name : 'Pilih Foto Bukti Transfer' }}
                                            </span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                class="hidden"
                                                @change="(e) => (payForm.payment_proof = e.target.files?.[0] || null)"
                                            />
                                        </label>
                                        <p v-if="payForm.errors.payment_proof" class="text-[11px] text-destructive">
                                            {{ payForm.errors.payment_proof }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2">
                                    <Button
                                        v-if="liveOrder.midtrans_snap_token && payForm.payment_method === 'midtrans'"
                                        type="button"
                                        class="flex-1 h-9 text-xs font-bold rounded-xl cursor-pointer"
                                        @click="openSnapPopup(liveOrder.midtrans_snap_token)"
                                    >
                                        Buka Jendela Midtrans
                                    </Button>

                                    <Button
                                        type="submit"
                                        class="flex-1 h-9 text-xs font-bold rounded-xl cursor-pointer gap-1.5"
                                        :disabled="payForm.processing"
                                    >
                                        <Loader2 v-if="payForm.processing" class="w-3.5 h-3.5 animate-spin" />
                                        <span>
                                            {{
                                                payForm.payment_method === 'cod'
                                                    ? 'Konfirmasi COD'
                                                    : payForm.payment_method === 'midtrans'
                                                      ? `Bayar Otomatis (${formatRupiah(liveOrder.total_amount)})`
                                                      : 'Kirim Bukti Pembayaran'
                                            }}
                                        </span>
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </template>

                <!-- 3. Inline Deliverables / Hasil Kerja directly inside Chat -->
                <template v-if="hasDeliverables" #inline-deliverables>
                    <Card class="rounded-2xl border border-emerald-500/35 bg-card shadow-2xs">
                        <CardContent class="p-4 space-y-3 text-xs">
                            <div class="font-extrabold text-foreground flex items-center gap-1.5">
                                <Download class="w-4 h-4 text-emerald-600" />
                                <span>Hasil Pengerjaan & File Digital</span>
                            </div>

                            <div
                                v-if="!liveOrder.can_access_deliverables"
                                class="p-3 rounded-xl bg-muted/50 border flex items-center gap-2.5 text-muted-foreground"
                            >
                                <Lock class="w-4 h-4 text-amber-600 shrink-0" />
                                <span>File hasil otomatis terbuka segera setelah pembayaran berstatus <strong>LUNAS</strong>.</span>
                            </div>

                            <div v-else class="space-y-2.5">
                                <p v-if="liveOrder.digital_notes" class="text-muted-foreground whitespace-pre-wrap bg-muted/30 p-2.5 rounded-xl border">
                                    {{ liveOrder.digital_notes }}
                                </p>

                                <div class="flex flex-wrap gap-2">
                                    <a v-if="liveOrder.digital_download_url" :href="liveOrder.digital_download_url" class="inline-flex">
                                        <Button size="sm" class="h-8 gap-1.5 text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer">
                                            <Download class="w-3.5 h-3.5" />
                                            <span>Download File Digital</span>
                                        </Button>
                                    </a>

                                    <a
                                        v-if="liveOrder.deliverable_url"
                                        :href="liveOrder.deliverable_url"
                                        target="_blank"
                                        rel="noopener"
                                        class="inline-flex"
                                    >
                                        <Button variant="outline" size="sm" class="h-8 gap-1.5 text-xs font-bold cursor-pointer">
                                            <ExternalLink class="w-3.5 h-3.5 text-primary" />
                                            <span>Buka Tautan Hasil</span>
                                        </Button>
                                    </a>
                                </div>

                                <div v-if="(liveOrder.deliverable_files || []).length > 0" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                    <a
                                        v-for="(df, idx) in liveOrder.deliverable_files"
                                        :key="idx"
                                        :href="df.path"
                                        target="_blank"
                                        rel="noopener"
                                        class="p-2 rounded-xl border hover:border-primary/50 bg-muted/20 flex flex-col gap-1"
                                    >
                                        <img v-if="df.type === 'image'" :src="df.path" class="h-24 w-full object-cover rounded-lg" />
                                        <video v-else-if="df.type === 'video'" :src="df.path" class="h-24 w-full object-cover rounded-lg" controls />
                                        <div v-else class="h-16 flex items-center justify-center bg-muted rounded-lg">
                                            <FileText class="w-5 h-5 text-primary" />
                                        </div>
                                        <span class="truncate font-semibold text-[10px]">{{ df.original_name }}</span>
                                    </a>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </template>

                <!-- 4. Inline Rating 1-5 directly inside Chat when Completed -->
                <template v-if="liveOrder.status === 'completed' && (liveOrder.can_rate || liveOrder.rating !== null)" #inline-rating>
                    <Card
                        id="rating-section"
                        class="rounded-2xl border shadow-2xs"
                        :class="liveOrder.can_rate ? 'border-amber-500/45 bg-card' : 'border-emerald-500/35 bg-card'"
                    >
                        <CardContent class="p-4 sm:p-5 space-y-3.5">
                            <template v-if="liveOrder.can_rate">
                                <div class="space-y-0.5">
                                    <div class="flex items-center gap-1.5">
                                        <Star class="w-4 h-4 fill-amber-400 text-amber-400" />
                                        <h2 class="text-sm font-extrabold text-foreground">Beri Penilaian Layanan</h2>
                                    </div>
                                    <p class="text-xs text-muted-foreground">
                                        Pesanan selesai! Berikan rating bintang 1–5 untuk <strong>{{ liveOrder.service_name }}</strong>.
                                    </p>
                                </div>

                                <form class="space-y-3" @submit.prevent="submitRating">
                                    <div class="flex flex-col sm:flex-row sm:items-center gap-2.5">
                                        <div class="inline-flex items-center gap-1" @mouseleave="hoverRating = 0">
                                            <button
                                                v-for="star in 5"
                                                :key="star"
                                                type="button"
                                                class="p-1 rounded-lg transition-transform duration-150 hover:scale-110 focus:outline-none cursor-pointer"
                                                :aria-label="`Beri ${star} bintang`"
                                                @mouseenter="hoverRating = star"
                                                @click="ratingForm.rating = star"
                                            >
                                                <Star
                                                    class="w-7 h-7 transition-colors"
                                                    :class="
                                                        star <= activeRatingDisplay
                                                            ? 'fill-amber-400 text-amber-400'
                                                            : 'text-muted-foreground/35 hover:text-amber-300'
                                                    "
                                                />
                                            </button>
                                        </div>

                                        <span v-if="activeRatingDisplay > 0" class="text-xs font-extrabold text-amber-600 dark:text-amber-400">
                                            {{ activeRatingDisplay }}/5 — {{ ratingLabels[activeRatingDisplay] }}
                                        </span>
                                        <span v-else class="text-xs text-muted-foreground">Klik bintang 1 sampai 5</span>
                                    </div>

                                    <p v-if="ratingForm.errors.rating" class="text-[11px] text-destructive font-medium">
                                        {{ ratingForm.errors.rating }}
                                    </p>

                                    <textarea
                                        v-model="ratingForm.review_comment"
                                        rows="2"
                                        maxlength="1000"
                                        placeholder="Tulis ulasan singkat Anda (opsional)..."
                                        class="w-full rounded-xl border border-input bg-background px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-primary/30"
                                    ></textarea>

                                    <div class="flex justify-end">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            class="h-9 px-4 text-xs font-bold rounded-xl gap-1.5 cursor-pointer"
                                            :disabled="ratingForm.processing || ratingForm.rating < 1"
                                        >
                                            <Loader2 v-if="ratingForm.processing" class="w-3.5 h-3.5 animate-spin" />
                                            <Star v-else class="w-3.5 h-3.5" />
                                            <span>Kirim Penilaian</span>
                                        </Button>
                                    </div>
                                </form>
                            </template>

                            <template v-else-if="liveOrder.rating !== null">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <div class="flex items-center gap-1.5">
                                        <CheckCircle2 class="w-4 h-4 text-emerald-600 shrink-0" />
                                        <h2 class="text-xs font-extrabold text-foreground">Penilaian Anda</h2>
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
                                    <span class="text-xs font-extrabold text-foreground tabular-nums">{{ liveOrder.rating }}/5</span>
                                    <span class="text-xs text-muted-foreground">({{ ratingLabels[liveOrder.rating] || '' }})</span>
                                </div>
                                <p v-if="liveOrder.review_comment" class="text-xs text-muted-foreground bg-muted/30 p-2.5 rounded-xl border whitespace-pre-wrap">
                                    "{{ liveOrder.review_comment }}"
                                </p>
                            </template>
                        </CardContent>
                    </Card>
                </template>

                <!-- 5. Contextual Quick Action Buttons right above the Chat Input -->
                <template
                    v-if="
                        !liveOrder.is_chat_closed &&
                        ((liveOrder.service_form && !showInlineForm && (liveOrder.status === 'chatting' || liveOrder.can_submit_form)) ||
                            liveOrder.can_pay ||
                            liveOrder.can_complete)
                    "
                    #action-bar
                >
                    <Button
                        v-if="liveOrder.service_form && !showInlineForm && (liveOrder.status === 'chatting' || liveOrder.can_submit_form)"
                        type="button"
                        :variant="liveOrder.can_submit_form ? 'default' : 'outline'"
                        size="sm"
                        class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        @click="openInlineFormInChat"
                    >
                        <ClipboardList class="w-3.5 h-3.5" />
                        <span>{{ liveOrder.can_submit_form ? 'Isi Form dari Admin' : 'Isi Form Pesanan' }}</span>
                    </Button>

                    <Button
                        v-if="liveOrder.can_pay"
                        type="button"
                        size="sm"
                        class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl cursor-pointer shrink-0"
                        @click="() => chatPanelRef?.scrollToChild('payment-section')"
                    >
                        <CreditCard class="w-3.5 h-3.5" />
                        <span>Bayar ({{ formatRupiah(liveOrder.total_amount) }})</span>
                    </Button>

                    <Button
                        v-if="liveOrder.can_complete"
                        type="button"
                        size="sm"
                        class="h-8 px-3 text-xs font-bold gap-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer shrink-0"
                        :disabled="completeForm.processing"
                        @click="completeOrderAndCloseChat"
                    >
                        <Loader2 v-if="completeForm.processing" class="w-3.5 h-3.5 animate-spin" />
                        <CheckCircle2 v-else class="w-3.5 h-3.5" />
                        <span>Pesanan Selesai & Tutup Chat</span>
                    </Button>
                </template>
            </OrderLiveChatPanel>

            <!-- Slide-Over / Modal: Rincian Pesanan (Only opened when user clicks "Detail") -->
            <div
                v-if="showDetailModal"
                class="fixed inset-0 z-50 bg-background/80 backdrop-blur-xs flex items-center justify-center p-4"
                @click.self="showDetailModal = false"
            >
                <div class="bg-card border rounded-2xl shadow-2xl max-w-lg w-full max-h-[88vh] overflow-y-auto p-5 space-y-4 text-xs">
                    <div class="flex items-center justify-between border-b pb-3">
                        <div>
                            <h2 class="text-sm font-extrabold text-foreground">Detail & Rincian Pesanan</h2>
                            <p class="text-[11px] text-muted-foreground font-mono">{{ liveOrder.order_number }}</p>
                        </div>
                        <button
                            type="button"
                            class="text-muted-foreground hover:text-foreground p-1 rounded-lg cursor-pointer"
                            @click="showDetailModal = false"
                        >
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Dynamic Workflow Steps in Detail Modal -->
                    <div class="flex flex-wrap items-center gap-2 py-1">
                        <div
                            v-for="(label, idx) in workflowSteps"
                            :key="idx"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border text-[11px] font-bold"
                            :class="
                                idx < currentWorkflowIndex
                                    ? 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-emerald-400 line-through'
                                    : idx === currentWorkflowIndex
                                      ? 'bg-primary/10 border-primary text-primary'
                                      : 'bg-muted/30 border-border text-muted-foreground'
                            "
                        >
                            <span>{{ idx + 1 }}. {{ label }}</span>
                        </div>
                    </div>

                    <!-- Admin Notes -->
                    <div
                        v-if="liveOrder.admin_notes || liveOrder.follow_up_plan"
                        class="p-3.5 rounded-xl bg-primary/5 border border-primary/25 space-y-1"
                    >
                        <div class="font-extrabold text-foreground flex items-center gap-1.5">
                            <ShieldCheck class="w-4 h-4 text-primary shrink-0" />
                            <span>Catatan Resmi Admin</span>
                        </div>
                        <p v-if="liveOrder.follow_up_plan" class="font-bold text-primary">
                            Tindak Lanjut: {{ liveOrder.follow_up_plan }}
                        </p>
                        <p v-if="liveOrder.admin_notes" class="text-muted-foreground whitespace-pre-wrap">
                            {{ liveOrder.admin_notes }}
                        </p>
                    </div>

                    <!-- Pricing Breakdown -->
                    <div class="space-y-1.5 pt-1 border-t">
                        <div class="flex justify-between text-muted-foreground">
                            <span>Biaya Dasar</span>
                            <span class="font-semibold text-foreground tabular-nums">{{ formatRupiah(liveOrder.base_price) }}</span>
                        </div>
                        <div v-if="liveOrder.addons_amount > 0" class="flex justify-between text-muted-foreground">
                            <span>Opsi Tambahan</span>
                            <span class="font-semibold text-foreground tabular-nums">+{{ formatRupiah(liveOrder.addons_amount) }}</span>
                        </div>
                        <div v-if="liveOrder.admin_adjustment_amount !== 0" class="flex justify-between text-muted-foreground">
                            <span>Penyesuaian Admin</span>
                            <span class="font-semibold text-foreground tabular-nums">
                                {{ liveOrder.admin_adjustment_amount > 0 ? '+' : '' }}{{ formatRupiah(liveOrder.admin_adjustment_amount) }}
                            </span>
                        </div>
                        <div v-if="liveOrder.shipping_fee > 0" class="flex justify-between text-muted-foreground">
                            <span>Ongkos Kirim ({{ liveOrder.distance_km }} km)</span>
                            <span class="font-semibold text-foreground tabular-nums">+{{ formatRupiah(liveOrder.shipping_fee) }}</span>
                        </div>
                        <div class="pt-2 border-t flex justify-between text-sm font-black text-foreground">
                            <span>Total</span>
                            <span class="text-primary tabular-nums">{{ formatRupiah(liveOrder.total_amount) }}</span>
                        </div>
                    </div>

                    <!-- Submitted Form Answers -->
                    <div v-if="(liveOrder.form_answers || []).length > 0" class="pt-3 border-t space-y-1.5">
                        <span class="font-bold text-foreground block">Data Form Pesanan:</span>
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

                    <!-- Addresses -->
                    <div v-if="liveOrder.pickup_address" class="pt-3 border-t space-y-1">
                        <span class="font-bold text-foreground flex items-center gap-1.5">
                            <MapPin class="w-3.5 h-3.5 text-primary" />
                            Lokasi Penjemputan / Kunjungan
                        </span>
                        <p class="text-muted-foreground">{{ liveOrder.pickup_address }}</p>
                        <p v-if="liveOrder.dropoff_address" class="text-muted-foreground pt-1">
                            <strong>Tujuan Antar:</strong> {{ liveOrder.dropoff_address }}
                        </p>
                    </div>

                    <!-- Evidence Files -->
                    <div v-if="(liveOrder.evidence_files || []).length > 0" class="pt-3 border-t space-y-2">
                        <span class="font-bold text-foreground block">Foto / Video Bukti Awal:</span>
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div v-for="(ev, i) in liveOrder.evidence_files" :key="i" class="rounded-xl overflow-hidden border bg-muted/20">
                                <video v-if="ev.type === 'video'" :src="ev.url" controls class="h-24 w-full object-cover" />
                                <a v-else :href="ev.url" target="_blank" rel="noopener">
                                    <img :src="ev.url" :alt="ev.original_name" class="h-24 w-full object-cover" />
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </DashboardLayout>
</template>
