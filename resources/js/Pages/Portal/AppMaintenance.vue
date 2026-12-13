<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Wrench, ArrowLeft } from 'lucide-vue-next';

defineProps({
    appKey: { type: String, required: true },
    appName: { type: String, required: true },
    message: { type: String, required: true },
});
</script>

<template>
    <Head :title="`${appName} Sedang Dalam Perbaikan`" />

    <div class="min-h-screen bg-muted/20 flex items-center justify-center p-4 font-sans">
        <Card class="max-w-md w-full rounded-3xl border shadow-lg">
            <CardContent class="p-8 text-center space-y-5">
                <div class="mx-auto h-16 w-16 rounded-2xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center ring-1 ring-amber-500/30">
                    <Wrench class="h-8 w-8" />
                </div>

                <div class="space-y-2">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-[11px] font-extrabold bg-amber-500/15 text-amber-700 dark:text-amber-300">
                        Sedang Dalam Pembangunan / Perbaikan
                    </span>
                    <h1 class="text-xl font-extrabold text-foreground tracking-tight">
                        {{ appName }}
                    </h1>
                    <p class="text-xs sm:text-sm text-muted-foreground leading-relaxed">
                        {{ message }}
                    </p>
                </div>

                <div class="pt-2">
                    <Link :href="route('portal')">
                        <Button class="w-full h-11 rounded-xl text-xs sm:text-sm font-bold gap-2 cursor-pointer">
                            <ArrowLeft class="h-4 w-4" />
                            <span>Kembali ke Portal Aplikasi</span>
                        </Button>
                    </Link>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
