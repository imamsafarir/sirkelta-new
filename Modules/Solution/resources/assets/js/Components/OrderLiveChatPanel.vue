<script setup>
import { ref, computed, onMounted, onBeforeUnmount, nextTick, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    MessageCircle,
    Send,
    Paperclip,
    Loader2,
    X,
    FileText,
    ClipboardList,
    CheckCircle2,
    CreditCard,
    Star,
    Lock,
    MapPin,
    ExternalLink,
    Phone,
    AlertCircle,
    SlidersHorizontal,
    RotateCcw,
    Zap,
} from 'lucide-vue-next';

const props = defineProps({
    orderId: { type: Number, required: true },
    orderNumber: { type: String, required: true },
    initialMessages: { type: Array, default: () => [] },
    asAdmin: { type: Boolean, default: false },
    isChatClosed: { type: Boolean, default: false },
    canSubmitForm: { type: Boolean, default: false },
    isInlineFormOpen: { type: Boolean, default: false },
    canPay: { type: Boolean, default: false },
    canRate: { type: Boolean, default: false },
    fullHeight: { type: Boolean, default: false },
    hideHeader: { type: Boolean, default: false },
});

const emit = defineEmits([
    'snapshot-updated',
    'open-inline-form',
    'open-admin-review',
    'open-admin-revision',
    'focus-payment',
    'focus-rating',
]);

const messages = ref([...props.initialMessages]);
const messageText = ref('');
const selectedFile = ref(null);
const fileInputRef = ref(null);
const isSending = ref(false);
const sendError = ref('');
const showQuickReplies = ref(false);
const scrollBox = ref(null);
const localChatClosed = ref(props.isChatClosed);
let pollTimer = null;

const adminQuickReplies = [
    'Halo kak! Ada yang bisa kami bantu untuk pesanan ini?',
    'Baik kak, silakan lengkapi form pemesanan di bawah ya.',
    'Terima kasih kak, data sudah kami terima dan sedang dicek.',
    'Pesanan sedang kami kerjakan, akan kami kabari progresnya ya kak.',
    'Pesanan sudah selesai kak! Silakan dicek dan klik Selesai jika sudah sesuai.',
    'Terima kasih sudah memesan di Sirkelta Solution! Jangan lupa beri rating bintangnya ya kak.',
];

const useQuickReply = (text, sendImmediately = false) => {
    messageText.value = text;
    showQuickReplies.value = false;
    if (sendImmediately) {
        sendMessage();
    }
};

watch(
    () => props.isChatClosed,
    (val) => {
        localChatClosed.value = val;
        if (val && pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
    }
);

const getCookieValue = (name) => {
    if (typeof document === 'undefined') return '';
    const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
    return match ? decodeURIComponent(match[1]) : '';
};

const getAuthHeaders = () => {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const xsrf = getCookieValue('XSRF-TOKEN');
    if (xsrf) {
        headers['X-XSRF-TOKEN'] = xsrf;
    } else {
        const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        if (metaToken) {
            headers['X-CSRF-TOKEN'] = metaToken;
        }
    }
    return headers;
};

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const scrollToBottom = async () => {
    await nextTick();
    if (scrollBox.value) {
        scrollBox.value.scrollTop = scrollBox.value.scrollHeight;
    }
};

const scrollToChild = async (elementId) => {
    await nextTick();
    const el = document.getElementById(elementId);
    if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } else {
        scrollToBottom();
    }
};

defineExpose({
    scrollToBottom,
    scrollToChild,
});

watch(
    () => props.initialMessages,
    (newVal) => {
        if (Array.isArray(newVal) && newVal.length >= messages.value.length) {
            messages.value = [...newVal];
            scrollToBottom();
        }
    }
);

const fetchMessages = async () => {
    if (localChatClosed.value) return;
    if (typeof document !== 'undefined' && document.hidden) return;

    try {
        const url = route('solution.orders.messages.index', props.orderId) + (props.asAdmin ? '?as_admin=1' : '');
        const res = await fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });
        if (!res.ok) return;
        const data = await res.json();
        if (Array.isArray(data.messages)) {
            const hadCount = messages.value.length;
            messages.value = data.messages;
            if (data.messages.length > hadCount) {
                scrollToBottom();
            }
        }
        if (data.order_snapshot) {
            if (data.order_snapshot.is_chat_closed) {
                localChatClosed.value = true;
                if (pollTimer) {
                    clearInterval(pollTimer);
                    pollTimer = null;
                }
            }
            emit('snapshot-updated', data.order_snapshot);
        }
    } catch {
        // Ignore transient network hiccups during background poll
    }
};

const handleFilePick = (ev) => {
    const file = ev.target.files?.[0];
    if (file) {
        selectedFile.value = file;
    }
};

const clearFile = () => {
    selectedFile.value = null;
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
};

const sendMessage = async () => {
    if (localChatClosed.value) return;
    const text = messageText.value.trim();
    if (!text && !selectedFile.value) return;
    if (isSending.value) return;

    isSending.value = true;
    sendError.value = '';
    try {
        const formData = new FormData();
        if (text) formData.append('message', text);
        if (selectedFile.value) formData.append('attachment', selectedFile.value);
        if (props.asAdmin) formData.append('as_admin', '1');

        const res = await fetch(route('solution.orders.messages.store', props.orderId), {
            method: 'POST',
            headers: getAuthHeaders(),
            credentials: 'same-origin',
            body: formData,
        });

        if (res.ok) {
            const data = await res.json();
            if (data.message && !messages.value.some((m) => m.id === data.message.id)) {
                messages.value.push(data.message);
            }
            messageText.value = '';
            clearFile();
            scrollToBottom();
        } else if (res.status === 419) {
            sendError.value = 'Sesi kadaluwarsa (CSRF). Muat ulang halaman lalu coba kirim lagi.';
        } else {
            let errMsg = 'Gagal mengirim pesan. Silakan coba lagi.';
            try {
                const errData = await res.json();
                if (errData?.message) errMsg = errData.message;
            } catch {
                // ignore parse error
            }
            sendError.value = errMsg;
        }
    } catch {
        sendError.value = 'Koneksi terputus saat mengirim pesan. Periksa internet Anda.';
    } finally {
        isSending.value = false;
    }
};

const isOwnMessage = (msg) => {
    if (msg.sender_role === 'system') return false;
    return props.asAdmin ? msg.sender_role === 'admin' : msg.sender_role === 'customer';
};

const isRichCardType = (type) => {
    return ['form_request', 'form_submitted', 'payment_card', 'rating_prompt'].includes(type);
};

const closed = computed(() => localChatClosed.value || props.isChatClosed);

const formSubmittedMessages = computed(() =>
    messages.value.filter((m) => m.message_type === 'form_submitted')
);

const latestFormSubmittedId = computed(() => {
    const list = formSubmittedMessages.value;
    return list.length > 0 ? list[list.length - 1].id : null;
});

const hasSupersededForm = (msg) => {
    return (
        msg.message_type === 'form_submitted' &&
        latestFormSubmittedId.value !== null &&
        msg.id !== latestFormSubmittedId.value
    );
};

const isRevisedLatestForm = (msg) => {
    return (
        msg.message_type === 'form_submitted' &&
        msg.id === latestFormSubmittedId.value &&
        formSubmittedMessages.value.length > 1
    );
};

const isWaitingRevisionForForm = (msg) => {
    if (msg.message_type !== 'form_submitted' || msg.id !== latestFormSubmittedId.value) return false;
    return messages.value.some(
        (m) => m.id > msg.id && m.message_type === 'form_request' && m.metadata?.is_revision
    );
};

const expandedOldFormIds = ref([]);
const toggleOldForm = (id) => {
    const idx = expandedOldFormIds.value.indexOf(id);
    if (idx === -1) {
        expandedOldFormIds.value.push(id);
    } else {
        expandedOldFormIds.value.splice(idx, 1);
    }
};

onMounted(() => {
    scrollToBottom();
    if (!closed.value) {
        pollTimer = setInterval(fetchMessages, 2500);
    }
});

onBeforeUnmount(() => {
    if (pollTimer) clearInterval(pollTimer);
});
</script>

<template>
    <div
        class="rounded-2xl border bg-card shadow-2xs flex flex-col overflow-hidden"
        :class="fullHeight ? 'h-[calc(100dvh-11.5rem)] min-h-[540px] max-h-[840px]' : 'h-[560px] lg:h-[620px]'"
    >
        <!-- Optional Chat Header -->
        <div
            v-if="!hideHeader"
            class="px-4 py-3 border-b bg-muted/30 flex items-center justify-between gap-2 shrink-0"
        >
            <div class="flex items-center gap-2.5 min-w-0">
                <div
                    class="h-8 w-8 rounded-xl flex items-center justify-center shrink-0"
                    :class="
                        closed
                            ? 'bg-muted text-muted-foreground'
                            : 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                    "
                >
                    <Lock v-if="closed" class="h-4 w-4" />
                    <MessageCircle v-else class="h-4 w-4" />
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                        <h3 class="text-xs font-extrabold text-foreground truncate">Live Chat Transaksi</h3>
                        <span
                            v-if="!closed"
                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            Realtime
                        </span>
                        <span
                            v-else
                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-muted text-muted-foreground"
                        >
                            Ditutup
                        </span>
                    </div>
                    <p class="text-[10px] text-muted-foreground truncate font-mono">{{ orderNumber }}</p>
                </div>
            </div>

            <slot name="header-actions" />
        </div>

        <!-- Messages Stream + Inline Interactive Cards -->
        <div ref="scrollBox" class="flex-1 overflow-y-auto p-3.5 sm:p-5 space-y-3 bg-muted/10">
            <div
                v-for="msg in messages"
                :key="msg.id"
                class="flex flex-col"
                :class="
                    msg.sender_role === 'system' || isRichCardType(msg.message_type)
                        ? 'items-center'
                        : isOwnMessage(msg)
                          ? 'items-end'
                          : 'items-start'
                "
            >
                <!-- Interactive Card: Admin Form Request / Revision Request (Clean, No Duplicate Boilerplate) -->
                <div
                    v-if="msg.message_type === 'form_request'"
                    class="w-full max-w-xl rounded-2xl border p-3 sm:p-3.5 space-y-2 text-xs shadow-2xs"
                    :class="
                        msg.metadata?.is_revision
                            ? 'border-amber-500/45 bg-amber-500/[0.06]'
                            : 'border-primary/30 bg-primary/[0.04]'
                    "
                >
                    <div class="flex items-center justify-between gap-2">
                        <div
                            class="flex items-center gap-1.5 font-extrabold"
                            :class="msg.metadata?.is_revision ? 'text-amber-700 dark:text-amber-400' : 'text-primary'"
                        >
                            <RotateCcw v-if="msg.metadata?.is_revision" class="w-3.5 h-3.5 shrink-0" />
                            <ClipboardList v-else class="w-3.5 h-3.5 shrink-0" />
                            <span>{{ msg.metadata?.is_revision ? 'Permintaan Revisi Form' : 'Admin Mengirim Form Pesanan' }}</span>
                        </div>
                        <span class="text-[10px] text-muted-foreground">{{ msg.created_at }}</span>
                    </div>
                    <p v-if="msg.message" class="text-foreground/90 leading-relaxed">{{ msg.message }}</p>

                    <!-- Highlighted Fields Requested for Revision -->
                    <div
                        v-if="msg.metadata?.is_revision && msg.metadata?.revision_fields?.length"
                        class="flex flex-wrap items-center gap-1.5 pt-0.5"
                    >
                        <span class="text-[10px] font-bold text-amber-700 dark:text-amber-400">Bagian perlu direvisi:</span>
                        <span
                            v-for="(rf, rIdx) in msg.metadata.revision_fields"
                            :key="rIdx"
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-500/30"
                        >
                            {{ rf }}
                        </span>
                    </div>

                    <div v-if="!asAdmin && !isInlineFormOpen" class="pt-0.5">
                        <Button
                            v-if="canSubmitForm && !closed"
                            type="button"
                            size="sm"
                            class="h-8 px-3.5 text-xs font-bold rounded-xl gap-1.5 cursor-pointer"
                            @click="emit('open-inline-form')"
                        >
                            <RotateCcw v-if="msg.metadata?.is_revision" class="w-3.5 h-3.5" />
                            <ClipboardList v-else class="w-3.5 h-3.5" />
                            <span>{{ msg.metadata?.is_revision ? 'Buka & Revisi Form' : 'Buka Form Pesanan' }}</span>
                        </Button>
                        <span
                            v-else
                            class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-600 dark:text-emerald-400"
                        >
                            <CheckCircle2 class="w-3.5 h-3.5" />
                            <span>Form sudah diisi</span>
                        </span>
                    </div>
                </div>

                <!-- Superseded Older Form Submission (Compact "Telah direvisi di bawah" Pill) -->
                <div
                    v-else-if="msg.message_type === 'form_submitted' && hasSupersededForm(msg) && !expandedOldFormIds.includes(msg.id)"
                    class="w-full max-w-xl rounded-xl border border-border/70 bg-muted/40 px-3.5 py-2.5 flex items-center justify-between gap-2 text-[11px] text-muted-foreground"
                >
                    <div class="flex items-center gap-2 min-w-0">
                        <RotateCcw class="w-3.5 h-3.5 text-muted-foreground/80 shrink-0" />
                        <span class="line-through truncate">Data Form Pesanan sebelumnya</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-muted text-foreground/80 shrink-0">
                            Telah direvisi di bawah ↓
                        </span>
                    </div>
                    <button
                        type="button"
                        class="text-[10px] font-bold text-primary hover:underline cursor-pointer shrink-0"
                        @click="toggleOldForm(msg.id)"
                    >
                        Lihat lama
                    </button>
                </div>

                <!-- Interactive Card: Customer Form Submitted Summary (Latest / Expanded) -->
                <div
                    v-else-if="msg.message_type === 'form_submitted'"
                    class="w-full max-w-xl rounded-2xl border-2 p-3.5 sm:p-4 space-y-2.5 text-xs"
                    :class="
                        hasSupersededForm(msg)
                            ? 'border-border/70 bg-muted/25 opacity-80'
                            : isWaitingRevisionForForm(msg)
                              ? 'border-amber-500/40 bg-amber-500/[0.03]'
                              : 'border-emerald-500/35 bg-emerald-500/[0.04]'
                    "
                >
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div
                            class="flex items-center gap-1.5 font-extrabold"
                            :class="
                                hasSupersededForm(msg)
                                    ? 'text-muted-foreground'
                                    : isWaitingRevisionForForm(msg)
                                      ? 'text-amber-700 dark:text-amber-400'
                                      : 'text-emerald-700 dark:text-emerald-400'
                            "
                        >
                            <CheckCircle2 class="w-4 h-4 shrink-0" />
                            <span :class="hasSupersededForm(msg) ? 'line-through' : ''">
                                {{
                                    hasSupersededForm(msg)
                                        ? 'Data Form Pesanan (Versi Lama)'
                                        : isRevisedLatestForm(msg)
                                          ? 'Data Form Pesanan (Hasil Revisi)'
                                          : 'Data Form Pesanan dari Customer'
                                }}
                            </span>
                            <span
                                v-if="isRevisedLatestForm(msg) && !isWaitingRevisionForForm(msg)"
                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-600 text-white"
                            >
                                Terbaru
                            </span>
                            <span
                                v-else-if="isWaitingRevisionForForm(msg)"
                                class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30"
                            >
                                Menunggu Revisi di Bawah
                            </span>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                v-if="hasSupersededForm(msg)"
                                type="button"
                                class="text-[10px] font-bold text-primary hover:underline cursor-pointer"
                                @click="toggleOldForm(msg.id)"
                            >
                                Sembunyikan
                            </button>
                            <span class="text-[10px] text-muted-foreground">{{ msg.created_at }}</span>
                        </div>
                    </div>

                    <!-- Logistics & WhatsApp (Always shown, dash '-' if empty) -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 bg-card/90 rounded-xl p-2.5 border text-[11px]">
                        <div>
                            <span class="text-muted-foreground block text-[10px]">Metode Layanan</span>
                            <span class="font-bold text-foreground">{{ msg.metadata?.logistics_label || '-' }}</span>
                        </div>
                        <div>
                            <span class="text-muted-foreground block text-[10px]">Nomor WhatsApp</span>
                            <span class="font-bold text-foreground font-mono inline-flex items-center gap-1">
                                <Phone v-if="msg.metadata?.customer_phone && msg.metadata.customer_phone !== '-'" class="w-3 h-3 text-emerald-600" />
                                {{ msg.metadata?.customer_phone || '-' }}
                            </span>
                        </div>
                    </div>

                    <!-- Dynamic Form Answers (All fields shown; empty ones display '-') -->
                    <div
                        v-if="msg.metadata?.summary_lines?.length"
                        class="space-y-1.5 bg-card/90 rounded-xl p-2.5 border text-[11px]"
                    >
                        <div
                            v-for="(line, lIdx) in msg.metadata.summary_lines"
                            :key="lIdx"
                            class="flex justify-between gap-3 border-b last:border-b-0 pb-1 last:pb-0 border-border/50"
                        >
                            <span class="text-muted-foreground">{{ line.label }}</span>
                            <span
                                class="text-right"
                                :class="
                                    line.is_empty || !line.value || line.value === '-'
                                        ? 'text-muted-foreground/70 font-normal'
                                        : 'font-bold text-foreground'
                                "
                            >
                                {{ line.value || '-' }}
                            </span>
                        </div>
                    </div>

                    <!-- Address & Map Link (Shown for physical logistics or when filled) -->
                    <div
                        v-if="
                            ['workshop', 'onsite', 'point_to_point'].includes(msg.metadata?.fulfillment_mode) ||
                            (msg.metadata?.pickup_address && msg.metadata.pickup_address !== '-')
                        "
                        class="bg-card/90 rounded-xl p-2.5 border text-[11px] space-y-1"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-bold text-foreground inline-flex items-center gap-1">
                                <MapPin class="w-3 h-3 text-primary" />
                                Alamat Lokasi {{ msg.metadata?.distance_km > 0 ? `(${msg.metadata.distance_km} km)` : '' }}
                            </span>
                            <a
                                v-if="msg.metadata?.pickup_lat && msg.metadata?.pickup_lng"
                                :href="`https://www.openstreetmap.org/?mlat=${msg.metadata.pickup_lat}&mlon=${msg.metadata.pickup_lng}#map=17/${msg.metadata.pickup_lat}/${msg.metadata.pickup_lng}`"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-0.5 text-primary font-bold hover:underline"
                            >
                                <span>Buka Peta</span>
                                <ExternalLink class="w-3 h-3" />
                            </a>
                        </div>
                        <p class="text-muted-foreground">{{ msg.metadata?.pickup_address || '-' }}</p>
                        <p
                            v-if="msg.metadata?.fulfillment_mode === 'point_to_point' || (msg.metadata?.dropoff_address && msg.metadata.dropoff_address !== '-')"
                            class="text-muted-foreground"
                        >
                            <strong>Tujuan:</strong> {{ msg.metadata?.dropoff_address || '-' }}
                        </p>
                    </div>

                    <!-- Customer Notes (Always shown, '-' if empty) -->
                    <div class="bg-card/90 rounded-xl p-2.5 border text-[11px]">
                        <span class="text-muted-foreground block text-[10px]">Catatan Tambahan</span>
                        <p class="text-foreground whitespace-pre-wrap mt-0.5">{{ msg.metadata?.customer_notes || '-' }}</p>
                    </div>

                    <!-- Evidence Photos / Videos (Shows '-' if none uploaded) -->
                    <div v-if="msg.metadata?.fulfillment_mode !== 'digital_instant'" class="space-y-1">
                        <span class="text-[10px] font-bold text-muted-foreground block">Bukti Foto / Video Awal:</span>
                        <div v-if="msg.metadata?.evidence_files?.length" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                            <div
                                v-for="(ev, eIdx) in msg.metadata.evidence_files"
                                :key="eIdx"
                                class="rounded-lg overflow-hidden border bg-card"
                            >
                                <video v-if="ev.type === 'video'" :src="ev.url" controls class="h-24 w-full object-cover" />
                                <a v-else :href="ev.url" target="_blank" rel="noopener">
                                    <img :src="ev.url" :alt="ev.original_name" class="h-24 w-full object-cover" />
                                </a>
                            </div>
                        </div>
                        <span v-else class="text-[11px] text-muted-foreground">-</span>
                    </div>

                    <!-- Estimated Total & Admin Quick Action -->
                    <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-emerald-500/20 flex-wrap">
                        <div class="text-[11px] font-extrabold text-foreground">
                            <span>Estimasi Total: </span>
                            <span class="text-primary tabular-nums">
                                {{ msg.metadata?.total_amount > 0 ? formatRupiah(msg.metadata.total_amount) : 'Dihitung Admin' }}
                            </span>
                        </div>

                        <div v-if="asAdmin && !closed && !hasSupersededForm(msg) && !isWaitingRevisionForForm(msg)" class="flex items-center gap-1.5 flex-wrap">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="h-7 px-2.5 text-[11px] font-bold rounded-lg gap-1 border-amber-500/40 text-amber-700 dark:text-amber-400 hover:bg-amber-500/10 cursor-pointer"
                                @click="emit('open-admin-revision')"
                            >
                                <RotateCcw class="w-3 h-3" />
                                <span>Minta Revisi</span>
                            </Button>

                            <Button
                                type="button"
                                size="sm"
                                class="h-7 px-2.5 text-[11px] font-bold rounded-lg gap-1 cursor-pointer"
                                @click="emit('open-admin-review')"
                            >
                                <SlidersHorizontal class="w-3 h-3" />
                                <span>ACC / Atur Harga</span>
                            </Button>
                        </div>
                    </div>
                </div>

                <!-- Interactive Card: Payment / ACC Invoice (Compact, Clean) -->
                <div
                    v-else-if="msg.message_type === 'payment_card'"
                    class="w-full max-w-xl rounded-2xl border border-amber-500/40 bg-amber-500/[0.05] p-3 sm:p-3.5 space-y-1.5 text-xs shadow-2xs"
                >
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 font-extrabold text-amber-700 dark:text-amber-400">
                            <CreditCard class="w-3.5 h-3.5 shrink-0" />
                            <span>Tagihan Pembayaran</span>
                            <span v-if="msg.metadata?.total_amount > 0" class="text-foreground font-black tabular-nums">
                                • {{ formatRupiah(msg.metadata.total_amount) }}
                            </span>
                        </div>
                        <span class="text-[10px] text-muted-foreground">{{ msg.created_at }}</span>
                    </div>
                    <p class="text-foreground/90 leading-relaxed">{{ msg.message }}</p>
                </div>

                <!-- Interactive Card: Order Completed & Rating Prompt -->
                <div
                    v-else-if="msg.message_type === 'rating_prompt'"
                    class="w-full max-w-xl rounded-2xl border border-emerald-500/35 bg-emerald-500/[0.05] p-3.5 space-y-2.5 text-xs text-center"
                >
                    <div class="flex items-center justify-center gap-1.5 font-extrabold text-emerald-700 dark:text-emerald-400">
                        <CheckCircle2 class="w-4 h-4 shrink-0" />
                        <span>Pesanan Selesai</span>
                    </div>
                    <p class="text-muted-foreground leading-relaxed">{{ msg.message }}</p>
                    <Button
                        v-if="!asAdmin && canRate"
                        type="button"
                        size="sm"
                        class="h-8 px-4 text-xs font-bold rounded-xl gap-1.5 bg-amber-500 hover:bg-amber-600 text-white cursor-pointer"
                        @click="emit('focus-rating')"
                    >
                        <Star class="w-3.5 h-3.5 fill-white" />
                        <span>Beri Rating Bintang 1–5</span>
                    </Button>
                </div>

                <!-- System Log Pill -->
                <div
                    v-else-if="msg.sender_role === 'system'"
                    class="max-w-lg px-3 py-1.5 rounded-xl bg-muted/80 border border-border/70 text-[11px] text-muted-foreground text-center leading-relaxed"
                >
                    {{ msg.message }}
                    <span class="block text-[9px] opacity-70 mt-0.5">{{ msg.created_at }}</span>
                </div>

                <!-- User / Admin Bubble -->
                <div
                    v-else
                    class="max-w-[85%] sm:max-w-[75%] rounded-2xl px-3.5 py-2.5 text-xs space-y-1.5 shadow-2xs"
                    :class="
                        isOwnMessage(msg)
                            ? 'bg-primary text-primary-foreground rounded-br-sm'
                            : 'bg-card border border-border text-foreground rounded-bl-sm'
                    "
                >
                    <div class="flex items-center justify-between gap-3 text-[10px] opacity-80 font-semibold">
                        <span>{{ msg.sender_role === 'admin' ? `Admin (${msg.sender_name})` : msg.sender_name }}</span>
                        <span>{{ msg.created_at }}</span>
                    </div>

                    <p v-if="msg.message" class="whitespace-pre-wrap break-words leading-relaxed">
                        {{ msg.message }}
                    </p>

                    <div v-if="msg.attachment_path" class="pt-1">
                        <a
                            v-if="msg.attachment_type === 'image'"
                            :href="msg.attachment_path"
                            target="_blank"
                            rel="noopener"
                            class="block rounded-lg overflow-hidden border border-white/20"
                        >
                            <img :src="msg.attachment_path" alt="Lampiran Chat" class="max-h-48 object-cover w-full" />
                        </a>
                        <a
                            v-else
                            :href="msg.attachment_path"
                            target="_blank"
                            rel="noopener"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-background/20 underline text-[11px] font-semibold"
                        >
                            <FileText class="w-3.5 h-3.5 shrink-0" />
                            <span>Unduh Lampiran File</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Inline Interactive Slots (Embedded directly inside the Chat Stream!) -->
            <div v-if="$slots['inline-form']" class="w-full max-w-xl mx-auto pt-1">
                <slot name="inline-form" />
            </div>

            <div v-if="$slots['inline-payment']" class="w-full max-w-xl mx-auto pt-1">
                <slot name="inline-payment" />
            </div>

            <div v-if="$slots['inline-deliverables']" class="w-full max-w-xl mx-auto pt-1">
                <slot name="inline-deliverables" />
            </div>

            <div v-if="$slots['inline-rating']" class="w-full max-w-xl mx-auto pt-1">
                <slot name="inline-rating" />
            </div>
        </div>

        <!-- Contextual Quick Action Bar (Right above input bar) -->
        <div
            v-if="$slots['action-bar'] && !closed"
            class="px-3.5 py-2 border-t bg-muted/30 flex items-center gap-2 overflow-x-auto shrink-0"
        >
            <slot name="action-bar" />
        </div>

        <!-- Closed Chat Locked Footer -->
        <div
            v-if="closed"
            class="px-4 py-3 border-t bg-muted/40 flex items-center justify-center gap-2 text-xs text-muted-foreground shrink-0"
        >
            <Lock class="w-3.5 h-3.5 shrink-0" />
            <span class="font-semibold">Chat realtime telah ditutup karena pesanan selesai.</span>
        </div>

        <template v-else>
            <!-- Send Error Banner (never fail silently) -->
            <div
                v-if="sendError"
                class="px-3.5 py-2 bg-destructive/10 border-t border-destructive/30 flex items-center justify-between gap-2 text-[11px] text-destructive font-semibold shrink-0"
            >
                <span class="inline-flex items-center gap-1.5">
                    <AlertCircle class="w-3.5 h-3.5 shrink-0" />
                    {{ sendError }}
                </span>
                <button type="button" class="hover:opacity-75 cursor-pointer" @click="sendError = ''">
                    <X class="w-3.5 h-3.5" />
                </button>
            </div>

            <!-- Admin Quick Replies Drawer (1-Click Fast Templates) -->
            <div
                v-if="asAdmin && showQuickReplies"
                class="px-3.5 py-2.5 border-t bg-muted/40 space-y-1.5 shrink-0"
            >
                <div class="flex items-center justify-between text-[10px] font-extrabold uppercase tracking-wider text-muted-foreground">
                    <span class="inline-flex items-center gap-1">
                        <Zap class="w-3 h-3 text-amber-500" />
                        Balasan Cepat Admin (Klik untuk langsung kirim)
                    </span>
                    <button type="button" class="hover:text-foreground cursor-pointer" @click="showQuickReplies = false">
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(tpl, tIdx) in adminQuickReplies"
                        :key="tIdx"
                        type="button"
                        class="px-2.5 py-1.5 rounded-xl border bg-card hover:border-primary/60 hover:bg-primary/5 text-[11px] font-medium text-foreground text-left transition-colors cursor-pointer"
                        @click="useQuickReply(tpl, true)"
                    >
                        {{ tpl }}
                    </button>
                </div>
            </div>

            <!-- Selected Attachment Bar -->
            <div v-if="selectedFile" class="px-3.5 py-1.5 bg-muted/50 border-t flex items-center justify-between text-[11px] shrink-0">
                <span class="truncate font-medium text-foreground">📎 {{ selectedFile.name }}</span>
                <button type="button" class="text-muted-foreground hover:text-destructive p-0.5 cursor-pointer" @click="clearFile">
                    <X class="w-3.5 h-3.5" />
                </button>
            </div>

            <!-- Input Bar -->
            <form class="p-3 border-t bg-card flex items-center gap-2 shrink-0" @submit.prevent="sendMessage">
                <input
                    ref="fileInputRef"
                    type="file"
                    accept=".jpg,.jpeg,.png,.webp,.pdf,.zip"
                    class="hidden"
                    @change="handleFilePick"
                />
                <Button
                    type="button"
                    variant="outline"
                    size="icon"
                    class="h-10 w-10 shrink-0 rounded-xl cursor-pointer"
                    title="Lampirkan Foto / File"
                    @click="fileInputRef?.click()"
                >
                    <Paperclip class="h-4 w-4 text-muted-foreground" />
                </Button>
                <Button
                    v-if="asAdmin"
                    type="button"
                    :variant="showQuickReplies ? 'default' : 'outline'"
                    size="icon"
                    class="h-10 w-10 shrink-0 rounded-xl cursor-pointer"
                    title="Balasan Cepat Admin"
                    @click="showQuickReplies = !showQuickReplies"
                >
                    <Zap class="h-4 w-4" :class="showQuickReplies ? '' : 'text-amber-500'" />
                </Button>
                <Input
                    v-model="messageText"
                    type="text"
                    placeholder="Tulis pesan diskusi transaksi..."
                    class="text-xs sm:text-sm h-10 rounded-xl"
                />
                <Button
                    type="submit"
                    size="icon"
                    class="h-10 w-10 shrink-0 rounded-xl cursor-pointer"
                    :disabled="isSending || (!messageText.trim() && !selectedFile)"
                >
                    <Loader2 v-if="isSending" class="h-4 w-4 animate-spin" />
                    <Send v-else class="h-4 w-4" />
                </Button>
            </form>
        </template>
    </div>
</template>
