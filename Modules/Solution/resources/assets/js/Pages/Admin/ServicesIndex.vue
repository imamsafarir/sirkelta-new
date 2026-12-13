<script setup>
import { ref, computed } from 'vue';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import DashboardLayout from '@/Layouts/DashboardLayout.vue';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Badge } from '@/components/ui/badge';
import {
    ArrowLeft,
    Plus,
    Pencil,
    Trash2,
    Sparkles,
    X,
    Save,
    Loader2,
    Copy,
    Check,
    Link2,
    ImagePlus,
    Star,
    Users,
    Search,
} from 'lucide-vue-next';

const props = defineProps({
    services: { type: Array, default: () => [] },
    presets: { type: Object, default: () => ({}) },
    baseShortUrl: { type: String, default: '/s/' },
    isSuperadmin: { type: Boolean, default: false },
});

const page = usePage();
const isModalOpen = ref(false);
const editingId = ref(null);
const slugTouched = ref(false);
const copiedId = ref(null);
const thumbnailPreviewUrl = ref(null);
const searchQuery = ref('');
const statusFilter = ref('all');

const filteredServices = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return props.services.filter((srv) => {
        if (statusFilter.value === 'active' && !srv.is_active) return false;
        if (statusFilter.value === 'inactive' && srv.is_active) return false;
        if (!q) return true;
        return (
            (srv.name || '').toLowerCase().includes(q) ||
            (srv.category || '').toLowerCase().includes(q) ||
            (srv.slug || '').toLowerCase().includes(q)
        );
    });
});

const slugify = (text) => {
    return String(text || '')
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9\s-]/g, '')
        .replace(/\s+/g, '-')
        .replace(/-+/g, '-');
};

const copyOrderLink = async (srv) => {
    const rawUrl = srv.public_order_url || `${props.baseShortUrl}${srv.slug}`;
    const fullUrl = /^https?:\/\//i.test(rawUrl)
        ? rawUrl
        : `${window.location.origin}${rawUrl.startsWith('/') ? '' : '/'}${rawUrl}`;

    let copied = false;

    if (typeof navigator !== 'undefined' && navigator.clipboard && window.isSecureContext) {
        try {
            await navigator.clipboard.writeText(fullUrl);
            copied = true;
        } catch {
            copied = false;
        }
    }

    if (!copied && typeof document !== 'undefined') {
        try {
            const textarea = document.createElement('textarea');
            textarea.value = fullUrl;
            textarea.setAttribute('readonly', '');
            textarea.style.position = 'fixed';
            textarea.style.top = '-9999px';
            textarea.style.left = '-9999px';
            document.body.appendChild(textarea);
            textarea.focus();
            textarea.select();
            textarea.setSelectionRange(0, fullUrl.length);
            copied = document.execCommand('copy');
            document.body.removeChild(textarea);
        } catch {
            copied = false;
        }
    }

    if (copied) {
        copiedId.value = srv.id;
        setTimeout(() => {
            if (copiedId.value === srv.id) copiedId.value = null;
        }, 2500);
    } else if (typeof window !== 'undefined') {
        window.prompt('Salin link order berikut:', fullUrl);
    }
};

const emptyFormState = () => ({
    name: '',
    slug: '',
    category: 'Service & Perbaikan',
    fulfillment_mode: 'workshop',
    pricing_mode: 'fixed',
    base_price: 50000,
    payment_flow: 'pay_after_acc',
    allow_cod: true,
    allow_pickup_delivery: true,
    allow_dropoff: true,
    require_evidence_upload: false,
    max_evidence_files: 5,
    description: '',
    thumbnail_icon: 'sparkles',
    thumbnail_image: null,
    remove_thumbnail_image: false,
    workflow_steps: ['Diskusi', 'ACC & Bayar', 'Pengerjaan', 'Selesai'],
    custom_fields: [],
    digital_access_url: '',
    digital_notes: '',
    digital_file: null,
    is_active: true,
    sort_order: 0,
});

const form = useForm(emptyFormState());

const openCreate = () => {
    editingId.value = null;
    slugTouched.value = false;
    thumbnailPreviewUrl.value = null;
    Object.assign(form, emptyFormState());
    form.clearErrors();
    isModalOpen.value = true;
};

const openEdit = (srv) => {
    editingId.value = srv.id;
    slugTouched.value = true;
    thumbnailPreviewUrl.value = srv.thumbnail_image_url || null;
    form.name = srv.name;
    form.slug = srv.slug || '';
    form.category = srv.category;
    form.fulfillment_mode = srv.fulfillment_mode;
    form.pricing_mode = srv.pricing_mode;
    form.base_price = srv.base_price;
    form.payment_flow = srv.payment_flow;
    form.allow_cod = Boolean(srv.allow_cod);
    form.allow_pickup_delivery = Boolean(srv.allow_pickup_delivery);
    form.allow_dropoff = Boolean(srv.allow_dropoff);
    form.require_evidence_upload = Boolean(srv.require_evidence_upload);
    form.max_evidence_files = srv.max_evidence_files || 5;
    form.description = srv.description || '';
    form.thumbnail_icon = srv.thumbnail_icon || 'sparkles';
    form.thumbnail_image = null;
    form.remove_thumbnail_image = false;
    form.workflow_steps = Array.isArray(srv.workflow_steps) && srv.workflow_steps.length > 0
        ? [...srv.workflow_steps]
        : ['Diskusi', 'ACC & Bayar', 'Pengerjaan', 'Selesai'];
    form.custom_fields = JSON.parse(JSON.stringify(srv.custom_fields || []));
    form.digital_access_url = srv.digital_access_url || '';
    form.digital_notes = srv.digital_notes || '';
    form.digital_file = null;
    form.is_active = Boolean(srv.is_active);
    form.sort_order = srv.sort_order || 0;
    form.clearErrors();
    isModalOpen.value = true;
};

const handleThumbnailChange = (event) => {
    const file = event.target.files?.[0] || null;
    form.thumbnail_image = file;
    if (file) {
        form.remove_thumbnail_image = false;
        thumbnailPreviewUrl.value = URL.createObjectURL(file);
    }
};

const clearThumbnail = () => {
    form.thumbnail_image = null;
    form.remove_thumbnail_image = true;
    thumbnailPreviewUrl.value = null;
};

const applyPreset = (presetKey) => {
    const p = props.presets[presetKey];
    if (!p) return;
    if (!form.name) form.name = p.label;
    form.category = p.category;
    form.fulfillment_mode = p.fulfillment_mode;
    form.pricing_mode = p.pricing_mode;
    form.base_price = p.base_price;
    form.payment_flow = p.payment_flow;
    form.allow_cod = p.allow_cod;
    form.allow_pickup_delivery = p.allow_pickup_delivery;
    form.allow_dropoff = p.allow_dropoff;
    form.require_evidence_upload = p.require_evidence_upload;
    form.thumbnail_icon = p.thumbnail_icon;
    form.workflow_steps = Array.isArray(p.workflow_steps) ? [...p.workflow_steps] : ['Diskusi', 'ACC & Bayar', 'Pengerjaan', 'Selesai'];
    form.custom_fields = JSON.parse(JSON.stringify(p.custom_fields || []));
};

const addWorkflowStep = () => {
    if (!Array.isArray(form.workflow_steps)) form.workflow_steps = [];
    if (form.workflow_steps.length >= 12) return;
    form.workflow_steps.push('');
};

const removeWorkflowStep = (idx) => {
    if (form.workflow_steps.length <= 2) return;
    form.workflow_steps.splice(idx, 1);
};

const addCustomField = () => {
    form.custom_fields.push({
        key: 'field_' + Date.now().toString(36),
        label: '',
        type: 'text',
        required: true,
        placeholder: '',
        options: [],
    });
};

const removeCustomField = (idx) => {
    form.custom_fields.splice(idx, 1);
};

const addFieldOption = (field) => {
    if (!Array.isArray(field.options)) field.options = [];
    field.options.push({ label: '', price_delta: 0 });
};

const submitService = () => {
    const targetUrl = editingId.value
        ? route('solution.admin.services.update', editingId.value)
        : route('solution.admin.services.store');

    form.transform((data) => ({
        ...data,
        custom_fields: JSON.stringify(data.custom_fields || []),
        workflow_steps: JSON.stringify((data.workflow_steps || []).map((s) => String(s || '').trim()).filter(Boolean)),
    })).post(targetUrl, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            isModalOpen.value = false;
        },
    });
};

const deleteService = (srv) => {
    if (!confirm(`Hapus layanan "${srv.name}" dari katalog?`)) return;
    router.delete(route('solution.admin.services.destroy', srv.id), { preserveScroll: true });
};

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');
</script>

<template>
    <DashboardLayout
        :user="page.props.auth.user"
        active-module="solution"
        title="Kelola Katalog & Form Layanan"
    >
        <div class="max-w-6xl mx-auto space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b">
                <div>
                    <Link
                        :href="route('solution.admin.orders.index')"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-muted-foreground hover:text-foreground"
                    >
                        <ArrowLeft class="h-3.5 w-3.5" />
                        <span>Kembali ke Antrean Pesanan</span>
                    </Link>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-foreground mt-1">
                        Katalog Layanan, Desain & Produk Digital
                    </h1>
                    <p class="text-xs text-muted-foreground">
                        Atur jenis jasa (fisik, kunjungan, kurir, desain logo, hingga ebook/tutorial) beserta kolom isian dinamisnya.
                    </p>
                </div>

                <Button size="sm" class="gap-1.5 text-xs font-bold rounded-xl cursor-pointer shrink-0" @click="openCreate">
                    <Plus class="w-4 h-4" />
                    <span>Tambah Jasa / Produk Baru</span>
                </Button>
            </div>

            <!-- Search & Status Filter Bar -->
            <div v-if="services.length > 0" class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center gap-1.5">
                    <button
                        v-for="tab in [
                            { key: 'all', label: `Semua (${services.length})` },
                            { key: 'active', label: `Aktif (${services.filter((s) => s.is_active).length})` },
                            { key: 'inactive', label: `Nonaktif (${services.filter((s) => !s.is_active).length})` },
                        ]"
                        :key="tab.key"
                        type="button"
                        class="px-3 py-1.5 rounded-full text-xs font-bold border transition-all cursor-pointer"
                        :class="
                            statusFilter === tab.key
                                ? 'bg-foreground text-background border-foreground'
                                : 'bg-card text-muted-foreground border-border hover:text-foreground'
                        "
                        @click="statusFilter = tab.key"
                    >
                        {{ tab.label }}
                    </button>
                </div>

                <div class="relative w-full sm:w-72">
                    <Search class="w-3.5 h-3.5 text-muted-foreground absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <Input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari nama layanan, kategori, atau slug..."
                        class="text-xs pl-9 pr-8 h-9 rounded-full bg-card"
                    />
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

            <!-- Services List -->
            <div v-if="filteredServices.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <Card v-for="srv in filteredServices" :key="srv.id" class="rounded-2xl shadow-2xs overflow-hidden hover:border-primary/40 transition-colors">
                    <CardContent class="p-5 flex flex-col justify-between gap-4 h-full">
                        <div class="flex gap-3.5 items-start">
                            <div class="w-24 aspect-[4/3] rounded-xl overflow-hidden border bg-muted/40 shrink-0 flex items-center justify-center">
                                <img
                                    v-if="srv.thumbnail_image_url"
                                    :src="srv.thumbnail_image_url"
                                    :alt="srv.name"
                                    class="h-full w-full object-cover"
                                />
                                <Sparkles v-else class="w-5 h-5 text-muted-foreground/60" />
                            </div>

                            <div class="space-y-1.5 flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2">
                                    <Badge variant="secondary" class="text-[10px] font-bold truncate">{{ srv.category }}</Badge>
                                    <Badge :class="srv.is_active ? 'bg-emerald-600 text-white' : 'bg-muted text-muted-foreground'" class="text-[10px] shrink-0">
                                        {{ srv.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </Badge>
                                </div>
                                <h3 class="text-base font-extrabold text-foreground truncate">{{ srv.name }}</h3>
                                <p class="text-xs text-muted-foreground line-clamp-2">{{ srv.description }}</p>
                                <div class="flex items-center gap-2.5 flex-wrap text-[11px] pt-0.5">
                                    <span class="font-bold text-primary">
                                        {{ srv.pricing_mode === 'quote' ? 'Harga Estimasi / Cek Admin' : formatRupiah(srv.base_price) }}
                                    </span>
                                    <span class="text-muted-foreground">• {{ (srv.custom_fields || []).length }} kolom</span>
                                    <span class="inline-flex items-center gap-1 text-muted-foreground">
                                        <Users class="w-3 h-3" /> {{ srv.orders_count || 0 }} dipesan
                                    </span>
                                    <span v-if="srv.rating_avg !== null" class="inline-flex items-center gap-0.5 font-bold text-amber-600 dark:text-amber-400">
                                        <Star class="w-3 h-3 fill-amber-400 text-amber-400" />
                                        {{ Number(srv.rating_avg).toFixed(1) }} ({{ srv.ratings_count }})
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="pt-3 border-t flex items-center justify-between gap-2 flex-wrap">
                            <button
                                type="button"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-muted/60 hover:bg-muted border text-[11px] font-mono font-semibold text-foreground cursor-pointer transition-colors"
                                title="Klik untuk menyalin link order langsung"
                                @click="copyOrderLink(srv)"
                            >
                                <Check v-if="copiedId === srv.id" class="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                                <Copy v-else class="w-3.5 h-3.5 text-primary shrink-0" />
                                <span>{{ copiedId === srv.id ? 'Link Tersalin!' : `/s/${srv.slug}` }}</span>
                            </button>

                            <div class="flex items-center gap-1.5">
                                <Button variant="outline" size="sm" class="h-8 text-xs font-bold gap-1 cursor-pointer" @click="openEdit(srv)">
                                    <Pencil class="w-3.5 h-3.5" /> Edit
                                </Button>
                                <Button variant="ghost" size="sm" class="h-8 text-xs text-destructive hover:bg-destructive/10 cursor-pointer" @click="deleteService(srv)">
                                    <Trash2 class="w-3.5 h-3.5" />
                                </Button>
                            </div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <!-- Empty State -->
            <div v-else class="rounded-2xl border bg-card p-12 text-center space-y-3">
                <Sparkles class="w-8 h-8 text-muted-foreground mx-auto" />
                <div class="space-y-1">
                    <p class="text-sm font-bold text-foreground">
                        {{ services.length === 0 ? 'Belum Ada Layanan di Katalog' : 'Layanan tidak ditemukan' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ services.length === 0 ? 'Tambahkan jasa atau produk digital pertama Anda dengan 1-klik template.' : 'Coba ubah kata kunci pencarian atau filter status.' }}
                    </p>
                </div>
                <Button
                    v-if="services.length === 0"
                    type="button"
                    size="sm"
                    class="gap-1.5 text-xs font-bold rounded-xl cursor-pointer"
                    @click="openCreate"
                >
                    <Plus class="w-4 h-4" />
                    <span>Tambah Layanan Pertama</span>
                </Button>
                <Button
                    v-else
                    type="button"
                    variant="outline"
                    size="sm"
                    class="text-xs font-bold rounded-xl cursor-pointer"
                    @click="searchQuery = ''; statusFilter = 'all'"
                >
                    Reset Filter
                </Button>
            </div>

            <!-- Modal Dynamic Service Builder -->
            <div
                v-if="isModalOpen"
                class="fixed inset-0 z-50 bg-background/80 backdrop-blur-xs flex items-center justify-center p-4"
                @click.self="isModalOpen = false"
            >
                <div class="bg-card border rounded-2xl shadow-2xl max-w-3xl w-full max-h-[92vh] overflow-y-auto p-6 space-y-5">
                    <div class="flex items-center justify-between border-b pb-3">
                        <h2 class="text-base font-extrabold text-foreground">
                            {{ editingId ? 'Edit Layanan / Produk' : 'Tambah Layanan / Produk Baru' }}
                        </h2>
                        <button type="button" class="text-muted-foreground hover:text-foreground cursor-pointer" @click="isModalOpen = false">
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- 1-Click Presets -->
                    <div v-if="!editingId" class="p-3.5 rounded-xl bg-primary/5 border border-primary/20 space-y-2">
                        <span class="text-xs font-extrabold text-foreground flex items-center gap-1.5">
                            <Sparkles class="w-3.5 h-3.5 text-primary" />
                            Gunakan Template Cepat (1-Klik Isi Otomatis):
                        </span>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="(preset, pKey) in presets"
                                :key="pKey"
                                type="button"
                                class="px-2.5 py-1 rounded-lg bg-card border hover:border-primary text-[11px] font-bold cursor-pointer transition-colors"
                                @click="applyPreset(pKey)"
                            >
                                {{ preset.label }}
                            </button>
                        </div>
                    </div>

                    <form class="space-y-4 text-xs" @submit.prevent="submitService">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Nama Jasa / Produk *</Label>
                                <Input
                                    v-model="form.name"
                                    type="text"
                                    placeholder="Contoh: Shoes Care Deep Clean / Desain Logo UMKM"
                                    class="text-xs"
                                    required
                                    @input="() => { if (!slugTouched) form.slug = slugify(form.name); }"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Kategori Label *</Label>
                                <Input v-model="form.category" type="text" placeholder="Contoh: Kreatif & Desain Digital" class="text-xs" required />
                            </div>
                        </div>

                        <!-- Link Pendek / Custom Slug -->
                        <div class="space-y-1">
                            <Label class="text-xs font-bold flex items-center gap-1.5">
                                <Link2 class="w-3.5 h-3.5 text-primary" />
                                <span>Link Pendek Order (Slug Kustom)</span>
                            </Label>
                            <div class="flex items-center rounded-xl border border-input bg-card overflow-hidden focus-within:ring-2 focus-within:ring-primary/30">
                                <span class="px-3 py-2 bg-muted/60 text-muted-foreground font-mono text-[11px] border-r shrink-0">
                                    {{ baseShortUrl }}
                                </span>
                                <input
                                    v-model="form.slug"
                                    type="text"
                                    placeholder="cuci-sepatu"
                                    class="flex-1 px-3 py-2 bg-transparent font-mono text-xs font-semibold text-foreground focus:outline-none"
                                    @input="slugTouched = true"
                                />
                            </div>
                            <p v-if="form.errors.slug" class="text-[11px] text-destructive font-medium">
                                {{ form.errors.slug }}
                            </p>
                            <p v-else class="text-[10px] text-muted-foreground">
                                Bagikan link ini ke WhatsApp/IG — customer yang klik akan otomatis diarahkan masuk/daftar lalu langsung ke halaman pemesanan layanan ini.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Jenis Pemenuhan</Label>
                                <select v-model="form.fulfillment_mode" class="w-full h-9 rounded-xl border border-input bg-card px-3 text-xs font-semibold">
                                    <option value="workshop">Fisik / Workshop (Antar/Jemput)</option>
                                    <option value="onsite">Panggilan ke Lokasi (Home Service)</option>
                                    <option value="point_to_point">Kurir Titik A ke Titik B</option>
                                    <option value="creative">Jasa Kreatif / Desain Custom</option>
                                    <option value="digital_instant">Produk Digital Instan (Ebook/Tutorial)</option>
                                </select>
                            </div>

                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Mode Penentuan Harga</Label>
                                <select v-model="form.pricing_mode" class="w-full h-9 rounded-xl border border-input bg-card px-3 text-xs font-semibold">
                                    <option value="fixed">Harga Pasti (+ Add-ons)</option>
                                    <option value="quote">Estimasi / Cek Dulu oleh Admin</option>
                                </select>
                            </div>

                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Harga Dasar (Rp)</Label>
                                <Input v-model="form.base_price" type="number" min="0" class="text-xs" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Aturan Kapan Bayar</Label>
                                <select v-model="form.payment_flow" class="w-full h-9 rounded-xl border border-input bg-card px-3 text-xs font-semibold">
                                    <option value="pay_upfront">Langsung Bayar di Awal (Tanpa ACC)</option>
                                    <option value="pay_after_acc">Tunggu ACC Admin Baru Bayar</option>
                                    <option value="pay_after_work">Bayar Setelah Selesai Dikerjakan</option>
                                </select>
                            </div>

                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Ikon Katalog</Label>
                                <select v-model="form.thumbnail_icon" class="w-full h-9 rounded-xl border border-input bg-card px-3 text-xs font-semibold">
                                    <option value="sparkles">Sparkles (Umum/Shoes Care)</option>
                                    <option value="wrench">Wrench (Service Barang)</option>
                                    <option value="home">Home (Home Cleaning)</option>
                                    <option value="truck">Truck (Kurir Delivery)</option>
                                    <option value="palette">Palette (Desain & Logo)</option>
                                    <option value="book-open">Book (Ebook & Tutorial)</option>
                                </select>
                            </div>

                            <div class="space-y-1 flex items-end pb-1 gap-4">
                                <label class="inline-flex items-center gap-2 cursor-pointer font-bold">
                                    <input v-model="form.is_active" type="checkbox" class="rounded" />
                                    <span>Tampilkan di Katalog</span>
                                </label>
                            </div>
                        </div>

                        <!-- Checkboxes for physical & upload rules -->
                        <div class="flex flex-wrap gap-4 p-3 rounded-xl bg-muted/30 border">
                            <label v-if="form.fulfillment_mode === 'workshop'" class="inline-flex items-center gap-2 cursor-pointer">
                                <input v-model="form.allow_pickup_delivery" type="checkbox" />
                                <span>Sediakan Jemput-Antar Kurir</span>
                            </label>
                            <label v-if="form.fulfillment_mode === 'workshop'" class="inline-flex items-center gap-2 cursor-pointer">
                                <input v-model="form.allow_dropoff" type="checkbox" />
                                <span>Boleh Antar Sendiri (Drop-off)</span>
                            </label>
                            <label v-if="['workshop', 'onsite', 'point_to_point'].includes(form.fulfillment_mode)" class="inline-flex items-center gap-2 cursor-pointer">
                                <input v-model="form.allow_cod" type="checkbox" />
                                <span>Izinkan Bayar di Tempat (COD)</span>
                            </label>
                            <label v-if="form.fulfillment_mode !== 'digital_instant'" class="inline-flex items-center gap-2 cursor-pointer">
                                <input v-model="form.require_evidence_upload" type="checkbox" />
                                <span>Wajibkan Upload Foto/Video Awal</span>
                            </label>
                        </div>

                        <div class="space-y-2">
                            <Label class="text-xs font-bold flex items-center gap-1.5">
                                <ImagePlus class="w-3.5 h-3.5 text-primary" />
                                <span>Foto Cover Katalog (Rasio 4:3 Landscape, Opsional)</span>
                            </Label>
                            <div class="flex flex-col sm:flex-row items-start gap-3 p-3 rounded-xl border bg-muted/20">
                                <div class="w-full sm:w-40 aspect-[4/3] rounded-xl overflow-hidden border bg-muted/50 shrink-0 flex items-center justify-center">
                                    <img
                                        v-if="thumbnailPreviewUrl"
                                        :src="thumbnailPreviewUrl"
                                        alt="Preview Cover Layanan"
                                        class="h-full w-full object-cover"
                                    />
                                    <div v-else class="text-center p-2 text-muted-foreground">
                                        <ImagePlus class="w-5 h-5 mx-auto mb-1 opacity-60" />
                                        <span class="text-[10px]">Preview 4:3</span>
                                    </div>
                                </div>
                                <div class="flex-1 space-y-2 w-full">
                                    <input
                                        type="file"
                                        accept="image/jpeg,image/png,image/webp"
                                        class="block w-full text-xs text-muted-foreground file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-primary/10 file:text-primary file:font-bold cursor-pointer"
                                        @change="handleThumbnailChange"
                                    />
                                    <p class="text-[10px] text-muted-foreground leading-relaxed">
                                        Rekomendasi gambar mendatar (4:3, misal 1200×900 px, JPG/PNG/WEBP maks. 5 MB). Jika dikosongkan, katalog akan menampilkan placeholder ikon otomatis.
                                    </p>
                                    <Button
                                        v-if="thumbnailPreviewUrl"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        class="h-7 px-2 text-[11px] text-destructive hover:text-destructive hover:bg-destructive/10 cursor-pointer"
                                        @click="clearThumbnail"
                                    >
                                        <Trash2 class="w-3 h-3 mr-1" /> Hapus Foto Cover
                                    </Button>
                                    <p v-if="form.errors.thumbnail_image" class="text-[11px] text-destructive font-medium">
                                        {{ form.errors.thumbnail_image }}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="space-y-1">
                            <Label class="text-xs font-bold">Deskripsi Layanan / Produk</Label>
                            <textarea
                                v-model="form.description"
                                rows="2"
                                placeholder="Jelaskan apa saja yang didapat customer..."
                                class="w-full rounded-xl border border-input bg-transparent px-3 py-2 text-xs"
                            ></textarea>
                        </div>

                        <!-- Digital Instant Product Assets (Ebook / Tutorial) -->
                        <div
                            v-if="form.fulfillment_mode === 'digital_instant'"
                            class="p-4 rounded-xl bg-emerald-500/10 border border-emerald-500/25 space-y-3"
                        >
                            <h3 class="font-extrabold text-foreground">Konten Produk Digital (Otomatis Terbuka Saat Lunas)</h3>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Upload File Ebook / Template (PDF/ZIP, Opsional)</Label>
                                <input
                                    type="file"
                                    accept=".pdf,.zip,.mp4,.epub,.png,.jpg"
                                    class="block w-full text-xs"
                                    @change="(e) => (form.digital_file = e.target.files?.[0] || null)"
                                />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Tautan Akses Video Tutorial / Folder Materi (Opsional)</Label>
                                <Input v-model="form.digital_access_url" type="url" placeholder="https://..." class="text-xs bg-card" />
                            </div>
                            <div class="space-y-1">
                                <Label class="text-xs font-bold">Catatan / Panduan Akses Setelah Pembelian</Label>
                                <textarea
                                    v-model="form.digital_notes"
                                    rows="2"
                                    placeholder="Instruksi penggunaan ebook atau akses kelas..."
                                    class="w-full rounded-xl border border-input bg-card px-3 py-2 text-xs"
                                ></textarea>
                            </div>
                        </div>

                        <!-- Custom Workflow Steps Builder -->
                        <div class="space-y-2.5 pt-2 border-t">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div>
                                    <h3 class="font-extrabold text-foreground text-sm">Alur Tahapan Layanan (Custom Workflow)</h3>
                                    <p class="text-[11px] text-muted-foreground">
                                        Atur urutan tahapan transaksi yang tampil sebagai bullet status di pelanggan (cth: Diskusi → Drop-off → Cek → ACC/DP → Perbaikan → Selesai).
                                    </p>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    class="h-8 text-xs font-bold gap-1 cursor-pointer"
                                    :disabled="(form.workflow_steps || []).length >= 12"
                                    @click="addWorkflowStep"
                                >
                                    <Plus class="w-3.5 h-3.5" /> Tambah Tahap
                                </Button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <div
                                    v-for="(step, sIdx) in form.workflow_steps"
                                    :key="sIdx"
                                    class="flex items-center gap-1.5"
                                >
                                    <span class="w-6 h-6 rounded-full bg-primary/10 text-primary text-[11px] font-extrabold flex items-center justify-center shrink-0">
                                        {{ sIdx + 1 }}
                                    </span>
                                    <Input
                                        v-model="form.workflow_steps[sIdx]"
                                        type="text"
                                        placeholder="Nama tahap (cth: Cek & Diagnosa)"
                                        class="text-xs bg-card h-8 flex-1"
                                        required
                                    />
                                    <button
                                        type="button"
                                        class="text-muted-foreground hover:text-destructive p-1 cursor-pointer disabled:opacity-30"
                                        :disabled="form.workflow_steps.length <= 2"
                                        @click="removeWorkflowStep(sIdx)"
                                    >
                                        <X class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Dynamic Custom Fields Builder -->
                        <div class="space-y-3 pt-2 border-t">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="font-extrabold text-foreground text-sm">Form Kebutuhan Dinamis Customer</h3>
                                    <p class="text-[11px] text-muted-foreground">Susun pertanyaan spesifik yang harus diisi customer untuk layanan ini.</p>
                                </div>
                                <Button type="button" variant="outline" size="sm" class="h-8 text-xs font-bold gap-1 cursor-pointer" @click="addCustomField">
                                    <Plus class="w-3.5 h-3.5" /> Tambah Kolom
                                </Button>
                            </div>

                            <div
                                v-for="(cf, idx) in form.custom_fields"
                                :key="cf.key"
                                class="p-3.5 rounded-xl border bg-muted/20 space-y-2.5"
                            >
                                <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                                    <div class="sm:col-span-5">
                                        <Input v-model="cf.label" type="text" placeholder="Judul Pertanyaan (cth: Merk Barang / Nama Brand)" class="text-xs bg-card" required />
                                    </div>
                                    <div class="sm:col-span-4">
                                        <select v-model="cf.type" class="w-full h-9 rounded-xl border border-input bg-card px-2.5 text-xs font-semibold">
                                            <option value="text">Teks Singkat</option>
                                            <option value="textarea">Catatan Panjang</option>
                                            <option value="select">Pilihan Tunggal (+Harga)</option>
                                            <option value="checkbox">Pilihan Ganda / Add-on (+Harga)</option>
                                            <option value="number">Angka / Jumlah</option>
                                            <option value="datetime">Jadwal Tanggal & Jam</option>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2 flex items-center gap-1.5">
                                        <input v-model="cf.required" type="checkbox" />
                                        <span class="text-[11px] font-semibold">Wajib</span>
                                    </div>
                                    <div class="sm:col-span-1 text-right">
                                        <button type="button" class="text-destructive p-1 cursor-pointer" @click="removeCustomField(idx)">
                                            <Trash2 class="w-4 h-4" />
                                        </button>
                                    </div>
                                </div>

                                <div v-if="['select', 'checkbox'].includes(cf.type)" class="pl-3 border-l-2 border-primary/30 space-y-2">
                                    <div
                                        v-for="(opt, oIdx) in cf.options || []"
                                        :key="oIdx"
                                        class="flex items-center gap-2"
                                    >
                                        <Input v-model="opt.label" type="text" placeholder="Nama Opsi (cth: Suede +Rp 20.000)" class="text-xs bg-card flex-1" required />
                                        <Input v-model="opt.price_delta" type="number" placeholder="Tambahan Rp" class="text-xs bg-card w-32" />
                                        <button type="button" class="text-muted-foreground hover:text-destructive cursor-pointer" @click="cf.options.splice(oIdx, 1)">
                                            <X class="w-3.5 h-3.5" />
                                        </button>
                                    </div>
                                    <Button type="button" variant="ghost" size="sm" class="h-7 text-[11px] font-bold gap-1 cursor-pointer" @click="addFieldOption(cf)">
                                        <Plus class="w-3 h-3" /> Tambah Opsi Pilihan
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <div class="flex justify-end gap-2 pt-3 border-t">
                            <Button type="button" variant="outline" size="sm" class="text-xs cursor-pointer" @click="isModalOpen = false">
                                Batal
                            </Button>
                            <Button type="submit" size="sm" class="gap-1.5 text-xs font-bold cursor-pointer" :disabled="form.processing">
                                <Loader2 v-if="form.processing" class="w-3.5 h-3.5 animate-spin" />
                                <Save v-else class="w-3.5 h-3.5" />
                                <span>Simpan Layanan</span>
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </DashboardLayout>
</template>
