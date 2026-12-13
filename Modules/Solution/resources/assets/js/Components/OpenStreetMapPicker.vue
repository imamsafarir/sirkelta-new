<script setup>
import { ref, watch, onMounted, onBeforeUnmount } from 'vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { MapPin, Navigation, Search, Loader2 } from 'lucide-vue-next';

const props = defineProps({
    lat: { type: Number, default: null },
    lng: { type: Number, default: null },
    defaultLat: { type: Number, default: -6.200000 },
    defaultLng: { type: Number, default: 106.816666 },
    referenceLat: { type: Number, default: null },
    referenceLng: { type: Number, default: null },
    referenceLabel: { type: String, default: 'Lokasi Workshop' },
    heightClass: { type: String, default: 'h-60' },
});

const emit = defineEmits(['update:lat', 'update:lng', 'address-Suggested']);

const mapContainer = ref(null);
const searchQuery = ref('');
const isSearching = ref(false);
const isLocating = ref(false);
const mapReady = ref(false);

let mapInstance = null;
let markerInstance = null;
let refMarkerInstance = null;

const loadLeafletFromCdn = () => {
    return new Promise((resolve, reject) => {
        if (typeof window !== 'undefined' && window.L) {
            resolve(window.L);
            return;
        }

        if (!document.getElementById('leaflet-cdn-css')) {
            const link = document.createElement('link');
            link.id = 'leaflet-cdn-css';
            link.rel = 'stylesheet';
            link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
            document.head.appendChild(link);
        }

        const existingScript = document.getElementById('leaflet-cdn-js');
        if (existingScript) {
            existingScript.addEventListener('load', () => resolve(window.L));
            existingScript.addEventListener('error', reject);
            return;
        }

        const script = document.createElement('script');
        script.id = 'leaflet-cdn-js';
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.async = true;
        script.onload = () => resolve(window.L);
        script.onerror = reject;
        document.head.appendChild(script);
    });
};

const reverseGeocode = async (latVal, lngVal) => {
    try {
        const res = await fetch(
            `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${latVal}&lon=${lngVal}`,
            { headers: { Accept: 'application/json' } }
        );
        if (res.ok) {
            const data = await res.json();
            if (data?.display_name) {
                emit('address-Suggested', data.display_name);
            }
        }
    } catch {
        // Silent fallback if Nominatim rate-limits; user can still edit address text manually
    }
};

const setPin = (latVal, lngVal, pan = true, fetchAddress = true) => {
    const cleanLat = Number(Number(latVal).toFixed(7));
    const cleanLng = Number(Number(lngVal).toFixed(7));

    emit('update:lat', cleanLat);
    emit('update:lng', cleanLng);

    if (mapInstance && window.L) {
        if (!markerInstance) {
            markerInstance = window.L.marker([cleanLat, cleanLng], { draggable: true }).addTo(mapInstance);
            markerInstance.on('dragend', (ev) => {
                const pos = ev.target.getLatLng();
                setPin(pos.lat, pos.lng, false, true);
            });
        } else {
            markerInstance.setLatLng([cleanLat, cleanLng]);
        }

        if (pan) {
            mapInstance.setView([cleanLat, cleanLng], Math.max(mapInstance.getZoom(), 15));
        }
    }

    if (fetchAddress) {
        reverseGeocode(cleanLat, cleanLng);
    }
};

const handleSearch = async () => {
    const q = searchQuery.value.trim();
    if (!q) return;

    isSearching.value = true;
    try {
        const res = await fetch(
            `https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&q=${encodeURIComponent(q)}`,
            { headers: { Accept: 'application/json' } }
        );
        if (res.ok) {
            const items = await res.json();
            if (Array.isArray(items) && items.length > 0) {
                const first = items[0];
                setPin( parseFloat(first.lat), parseFloat(first.lon), true, false);
                if (first.display_name) {
                    emit('address-Suggested', first.display_name);
                }
            }
        }
    } catch {
        // Ignore network errors
    } finally {
        isSearching.value = false;
    }
};

const locateMe = () => {
    if (typeof navigator === 'undefined' || !navigator.geolocation) return;
    isLocating.value = true;
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            isLocating.value = false;
            setPin(pos.coords.latitude, pos.coords.longitude, true, true);
        },
        () => {
            isLocating.value = false;
        },
        { enableHighAccuracy: true, timeout: 8000 }
    );
};

onMounted(async () => {
    try {
        const L = await loadLeafletFromCdn();
        if (!mapContainer.value) return;

        const initLat = props.lat ?? props.defaultLat;
        const initLng = props.lng ?? props.defaultLng;

        mapInstance = L.map(mapContainer.value).setView([initLat, initLng], 14);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap',
        }).addTo(mapInstance);

        if (props.referenceLat !== null && props.referenceLng !== null) {
            refMarkerInstance = L.circleMarker([props.referenceLat, props.referenceLng], {
                radius: 8,
                color: '#059669',
                fillColor: '#10b981',
                fillOpacity: 0.9,
            })
                .addTo(mapInstance)
                .bindPopup(props.referenceLabel);
        }

        if (props.lat !== null && props.lng !== null) {
            setPin(props.lat, props.lng, false, false);
        }

        mapInstance.on('click', (e) => {
            setPin(e.latlng.lat, e.latlng.lng, false, true);
        });

        mapReady.value = true;
    } catch {
        mapReady.value = false;
    }
});

watch(
    () => [props.lat, props.lng],
    ([newLat, newLng]) => {
        if (newLat !== null && newLng !== null && mapInstance && window.L) {
            if (!markerInstance) {
                setPin(newLat, newLng, false, false);
            } else {
                const cur = markerInstance.getLatLng();
                if (Math.abs(cur.lat - newLat) > 0.00001 || Math.abs(cur.lng - newLng) > 0.00001) {
                    markerInstance.setLatLng([newLat, newLng]);
                }
            }
        }
    }
);

onBeforeUnmount(() => {
    if (mapInstance) {
        mapInstance.remove();
        mapInstance = null;
    }
});
</script>

<template>
    <div class="space-y-2.5">
        <div class="flex flex-col sm:flex-row gap-2">
            <div class="relative flex-1">
                <Input
                    v-model="searchQuery"
                    type="text"
                    placeholder="Cari nama jalan, gedung, atau kelurahan..."
                    class="text-xs pr-9"
                    @keydown.enter.prevent="handleSearch"
                />
                <button
                    type="button"
                    class="absolute right-2.5 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground cursor-pointer"
                    @click="handleSearch"
                >
                    <Loader2 v-if="isSearching" class="w-4 h-4 animate-spin" />
                    <Search v-else class="w-4 h-4" />
                </button>
            </div>
            <Button
                type="button"
                variant="outline"
                size="sm"
                class="text-xs font-semibold gap-1.5 shrink-0 cursor-pointer h-9"
                :disabled="isLocating"
                @click="locateMe"
            >
                <Loader2 v-if="isLocating" class="w-3.5 h-3.5 animate-spin" />
                <Navigation v-else class="w-3.5 h-3.5 text-primary" />
                <span>Lokasi Saya</span>
            </Button>
        </div>

        <div class="relative rounded-xl overflow-hidden border border-border bg-muted/30">
            <div ref="mapContainer" class="w-full z-0" :class="heightClass"></div>
            <div class="px-3 py-1.5 bg-card/95 border-t text-[11px] text-muted-foreground flex items-center justify-between gap-2">
                <span class="flex items-center gap-1.5">
                    <MapPin class="w-3.5 h-3.5 text-primary shrink-0" />
                    <span v-if="lat !== null && lng !== null" class="font-mono text-foreground font-semibold">
                        {{ Number(lat).toFixed(5) }}, {{ Number(lng).toFixed(5) }}
                    </span>
                    <span v-else>Klik pada peta untuk menandai titik lokasi</span>
                </span>
                <span v-if="referenceLat !== null" class="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold hidden sm:inline">
                    ● Titik hijau = Workshop
                </span>
            </div>
        </div>
    </div>
</template>
