<script setup>
import { ref, computed, watch, nextTick, onMounted, onUnmounted } from 'vue';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    initialFormat: {
        type: String,
        default: 'excel', // 'excel' | 'pdf'
    },
    defaultMonth: {
        type: String,
        default: () => new Date().toISOString().slice(0, 7), // 'YYYY-MM'
    },
    currentStatus: {
        type: String,
        default: '',
    },
    search: {
        type: String,
        default: '',
    },
    seksi: {
        type: [String, Number],
        default: '',
    },
    userId: {
        type: [String, Number],
        default: '',
    },
});

const emit = defineEmits(['close', 'exported']);

const format = ref(props.initialFormat);
const status = ref(props.currentStatus || '');
const startDate = ref('');
const endDate = ref('');
const activePreset = ref('this_month');
const isSubmitting = ref(false);
const closeButtonRef = ref(null);

const INDO_MONTHS = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const formatIndoDate = (dateStr) => {
    if (!dateStr) return '-';
    const parts = dateStr.split('-');
    if (parts.length !== 3) return dateStr;
    const year = parts[0];
    const month = parseInt(parts[1], 10) - 1;
    const day = parseInt(parts[2], 10);
    return `${day} ${INDO_MONTHS[month] || parts[1]} ${year}`;
};

const padZero = (n) => String(n).padStart(2, '0');

const applyPreset = (presetKey) => {
    activePreset.value = presetKey;
    const now = new Date();
    const currentYear = now.getFullYear();
    const currentMonth = now.getMonth(); // 0-indexed

    if (presetKey === 'this_month') {
        let baseYear = currentYear;
        let baseMonth = currentMonth;
        if (props.defaultMonth && props.defaultMonth.includes('-')) {
            const [y, m] = props.defaultMonth.split('-');
            baseYear = parseInt(y, 10);
            baseMonth = parseInt(m, 10) - 1;
        }
        const firstDay = new Date(baseYear, baseMonth, 1);
        const lastDay = new Date(baseYear, baseMonth + 1, 0);

        startDate.value = `${baseYear}-${padZero(baseMonth + 1)}-01`;
        endDate.value = `${baseYear}-${padZero(baseMonth + 1)}-${padZero(lastDay.getDate())}`;
    } else if (presetKey === 'last_month') {
        const lastMonthDate = new Date(currentYear, currentMonth - 1, 1);
        const lastMonthYear = lastMonthDate.getFullYear();
        const lastMonthIndex = lastMonthDate.getMonth();
        const lastMonthEnd = new Date(lastMonthYear, lastMonthIndex + 1, 0);

        startDate.value = `${lastMonthYear}-${padZero(lastMonthIndex + 1)}-01`;
        endDate.value = `${lastMonthYear}-${padZero(lastMonthIndex + 1)}-${padZero(lastMonthEnd.getDate())}`;
    } else if (presetKey === 'quarter') {
        // 3 Bulan Terakhir sampai hari ini
        const startQuarter = new Date(currentYear, currentMonth - 2, 1);
        const endQuarter = new Date(currentYear, currentMonth + 1, 0);

        startDate.value = `${startQuarter.getFullYear()}-${padZero(startQuarter.getMonth() + 1)}-01`;
        endDate.value = `${endQuarter.getFullYear()}-${padZero(endQuarter.getMonth() + 1)}-${padZero(endQuarter.getDate())}`;
    } else if (presetKey === 'ytd') {
        // Tahun Berjalan (1 Jan s/d hari ini)
        startDate.value = `${currentYear}-01-01`;
        endDate.value = `${currentYear}-${padZero(currentMonth + 1)}-${padZero(now.getDate())}`;
    }
};

// Sinkronisasi saat modal dibuka
watch(() => props.show, async (newVal) => {
    if (newVal) {
        format.value = props.initialFormat || 'excel';
        status.value = props.currentStatus || '';
        applyPreset('this_month');
        await nextTick();
        closeButtonRef.value?.focus();
    }
});

const handleGlobalKeydown = (e) => {
    if (e.key === 'Escape' && props.show) {
        emit('close');
    }
};

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('keydown', handleGlobalKeydown);
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleGlobalKeydown);
    }
});

watch(() => props.initialFormat, (val) => {
    if (val) format.value = val;
});

// Deteksi jika user mengubah tanggal secara manual
const onDateInputChange = () => {
    activePreset.value = 'custom';
};

// Urutan tanggal efektif (auto-swap jika tanggal mulai > tanggal selesai)
const effectiveRange = computed(() => {
    const s = startDate.value;
    const e = endDate.value;
    if (s && e && s > e) {
        return { start: e, end: s, isInverted: true };
    }
    return { start: s, end: e, isInverted: false };
});

const totalDays = computed(() => {
    if (!startDate.value || !endDate.value) return 0;
    const d1 = new Date(effectiveRange.value.start);
    const d2 = new Date(effectiveRange.value.end);
    const diffTime = Math.abs(d2.getTime() - d1.getTime());
    return Math.round(diffTime / (1000 * 60 * 60 * 24)) + 1;
});

const previewFilename = computed(() => {
    const ext = format.value === 'excel' ? 'xlsx' : 'pdf';
    const range = effectiveRange.value;
    if (range.start && range.end) {
        return `Rekap_Aktivitas_${range.start}_${range.end}.${ext}`;
    }
    return `Rekap_Aktivitas_${props.defaultMonth || 'Semua'}.${ext}`;
});

const submitExport = () => {
    isSubmitting.value = true;

    try {
        const range = effectiveRange.value;
        const params = new URLSearchParams();

        if (range.start && range.end) {
            params.append('start_date', range.start);
            params.append('end_date', range.end);
        } else if (props.defaultMonth) {
            params.append('bulan', props.defaultMonth);
        }

        if (status.value && status.value !== 'all') {
            params.append('status', status.value);
        }
        if (props.search) {
            params.append('search', props.search);
        }
        if (props.seksi && props.seksi !== 'all') {
            params.append('seksi_id', props.seksi);
        }
        if (props.userId && props.userId !== 'all') {
            params.append('user_id', String(props.userId));
        }

        const routeName = format.value === 'excel' ? 'activity.export.excel' : 'activity.export.pdf';
        const url = route(routeName) + '?' + params.toString();

        window.open(url, '_blank');

        emit('exported', {
            format: format.value,
            startDate: range.start,
            endDate: range.end,
            status: status.value,
        });

        emit('close');
    } finally {
        setTimeout(() => {
            isSubmitting.value = false;
        }, 500);
    }
};

const handleBackdropClick = () => {
    emit('close');
};
</script>

<template>
    <div v-if="show"
        role="dialog"
        aria-modal="true"
        aria-labelledby="activity-export-modal-title"
        class="fixed inset-0 z-[90] flex items-center justify-center p-3 sm:p-5 bg-slate-900/60 backdrop-blur-sm animate-in fade-in duration-200"
        @click.self="handleBackdropClick"
        @keydown.esc="emit('close')">
        
        <div class="max-w-xl w-full bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 flex flex-col overflow-hidden animate-in zoom-in-95 duration-200">
            
            <!-- Modal Header -->
            <div class="px-6 py-5 border-b border-slate-100 dark:border-slate-800 flex items-start justify-between bg-slate-50/70 dark:bg-slate-800/40">
                <div class="flex items-center gap-3.5">
                    <div class="w-12 h-12 rounded-2xl flex items-center justify-center text-white shadow-sm transition-colors duration-200"
                        :class="format === 'excel' ? 'bg-gradient-to-br from-emerald-500 to-teal-700' : 'bg-gradient-to-br from-rose-500 to-red-700'">
                        <!-- Icon Excel -->
                        <svg v-if="format === 'excel'" class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zM6 20V4h7v5h5v11H6zm10.7-5.5l-1.8 2.7 1.9 2.8h-1.5l-1.2-1.8-1.2 1.8h-1.5l1.9-2.8-1.8-2.7h1.5l1.1 1.7 1.1-1.7h1.6z"/>
                        </svg>
                        <!-- Icon PDF -->
                        <svg v-else class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-6 4h4"/>
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 id="activity-export-modal-title" class="text-base sm:text-lg font-black text-slate-900 dark:text-slate-100">
                                Tarik Data Rekap Aktivitas
                            </h3>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider"
                                :class="format === 'excel' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/80 dark:text-emerald-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-950/80 dark:text-rose-300'">
                                {{ format === 'excel' ? 'Excel (.xlsx)' : 'PDF (.pdf)' }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Pilih format pengunduhan serta rentang tanggal untuk menarik data aktivitas pegawai.
                        </p>
                    </div>
                </div>

                <button ref="closeButtonRef" @click="emit('close')" type="button"
                    aria-label="Tutup dialog"
                    class="p-2 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-slate-400 transition cursor-pointer"
                    title="Tutup dialog">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Modal Body -->
            <div class="p-6 space-y-5 overflow-y-auto max-h-[calc(90vh-140px)]">
                
                <!-- 1. Pilihan Format Dokumen (Tab Switcher) -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">
                        Format Dokumen
                    </label>
                    <div class="grid grid-cols-2 gap-3">
                        <button type="button" @click="format = 'excel'"
                            class="flex items-center justify-center gap-2.5 p-3 rounded-2xl border-2 transition cursor-pointer"
                            :class="format === 'excel'
                                ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-200 font-bold shadow-xs'
                                : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700 text-slate-600 dark:text-slate-400 font-medium'">
                            <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8l-6-6zM6 20V4h7v5h5v11H6zm10.7-5.5l-1.8 2.7 1.9 2.8h-1.5l-1.2-1.8-1.2 1.8h-1.5l1.9-2.8-1.8-2.7h1.5l1.1 1.7 1.1-1.7h1.6z"/>
                            </svg>
                            <div class="text-left">
                                <div class="text-xs">Spreadsheet Excel</div>
                                <div class="text-[10px] text-slate-400">Format .xlsx (Link lampiran aktif)</div>
                            </div>
                        </button>

                        <button type="button" @click="format = 'pdf'"
                            class="flex items-center justify-center gap-2.5 p-3 rounded-2xl border-2 transition cursor-pointer"
                            :class="format === 'pdf'
                                ? 'border-rose-500 bg-rose-50/70 dark:bg-rose-950/40 text-rose-800 dark:text-rose-200 font-bold shadow-xs'
                                : 'border-slate-200 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700 text-slate-600 dark:text-slate-400 font-medium'">
                            <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-6 4h4"/>
                            </svg>
                            <div class="text-left">
                                <div class="text-xs">Dokumen Cetak PDF</div>
                                <div class="text-[10px] text-slate-400">Format .pdf (Siap cetak & tanda tangan)</div>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- 2. Preset Cepat Rentang Tanggal -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">
                        Pilihan Rentang Cepat
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" @click="applyPreset('this_month')"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="activePreset === 'this_month'
                                ? 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 shadow-xs'
                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'">
                            Bulan Berjalan
                        </button>
                        <button type="button" @click="applyPreset('last_month')"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="activePreset === 'last_month'
                                ? 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 shadow-xs'
                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'">
                            Bulan Lalu
                        </button>
                        <button type="button" @click="applyPreset('quarter')"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="activePreset === 'quarter'
                                ? 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 shadow-xs'
                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'">
                            Triwulan (3 Bulan)
                        </button>
                        <button type="button" @click="applyPreset('ytd')"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer"
                            :class="activePreset === 'ytd'
                                ? 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 shadow-xs'
                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'">
                            Tahun Berjalan (YTD)
                        </button>
                        <span v-if="activePreset === 'custom'"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-800/80">
                            Rentang Kustom ✎
                        </span>
                    </div>
                </div>

                <!-- 3. Input Pemilihan Tanggal Mulai dan Tanggal Selesai -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-1">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">
                            Dari Tanggal (Mulai) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input type="date" v-model="startDate" @change="onDateInputChange"
                                class="w-full text-xs font-medium px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition" />
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">
                            {{ formatIndoDate(startDate) }}
                        </p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1.5">
                            Sampai Tanggal (Selesai) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input type="date" v-model="endDate" @change="onDateInputChange"
                                class="w-full text-xs font-medium px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-900 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500 transition" />
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">
                            {{ formatIndoDate(endDate) }}
                        </p>
                    </div>
                </div>

                <!-- Warning jika tanggal terbalik -->
                <div v-if="effectiveRange.isInverted"
                    class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/80 text-amber-900 dark:text-amber-200 text-xs flex items-start gap-2.5">
                    <span class="text-base leading-none">⚠️</span>
                    <div>
                        <div class="font-bold">Urutan Tanggal Terbalik</div>
                        <div class="text-[11px] text-amber-800 dark:text-amber-300 mt-0.5">
                            Tanggal mulai lebih besar dari tanggal selesai. Sistem otomatis menyesuaikan menjadi 
                            <strong>{{ formatIndoDate(effectiveRange.start) }}</strong> s/d <strong>{{ formatIndoDate(effectiveRange.end) }}</strong> saat mengunduh.
                        </div>
                    </div>
                </div>

                <!-- 4. Filter Status Validasi (Opsional) -->
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">
                        Status Validasi
                    </label>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                        <button type="button" @click="status = ''"
                            class="px-3 py-2 rounded-xl text-xs font-bold transition cursor-pointer text-center"
                            :class="!status
                                ? 'bg-slate-900 text-white dark:bg-slate-100 dark:text-slate-900 shadow-xs'
                                : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'">
                            Semua Status
                        </button>
                        <button type="button" @click="status = 'Diterima'"
                            class="px-3 py-2 rounded-xl text-xs font-bold transition cursor-pointer text-center"
                            :class="status === 'Diterima'
                                ? 'bg-emerald-600 text-white shadow-xs'
                                : 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100'">
                            Diterima
                        </button>
                        <button type="button" @click="status = 'Menunggu'"
                            class="px-3 py-2 rounded-xl text-xs font-bold transition cursor-pointer text-center"
                            :class="status === 'Menunggu'
                                ? 'bg-amber-500 text-white shadow-xs'
                                : 'bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 hover:bg-amber-100'">
                            Menunggu
                        </button>
                        <button type="button" @click="status = 'Ditolak'"
                            class="px-3 py-2 rounded-xl text-xs font-bold transition cursor-pointer text-center"
                            :class="status === 'Ditolak'
                                ? 'bg-rose-600 text-white shadow-xs'
                                : 'bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 hover:bg-rose-100'">
                            Ditolak
                        </button>
                    </div>
                </div>

                <!-- 5. Live Summary Preview Card -->
                <div class="p-4 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-800 space-y-2 text-xs">
                    <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-semibold text-[11px] uppercase tracking-wider">
                        <span>Ringkasan Ekspor</span>
                        <span class="text-emerald-600 dark:text-emerald-400 font-bold">
                            {{ totalDays > 0 ? `${totalDays} Hari Terpilih` : '-' }}
                        </span>
                    </div>

                    <div class="text-sm font-black text-slate-900 dark:text-slate-100">
                        {{ formatIndoDate(effectiveRange.start) }} <span class="text-slate-400 font-normal">sampai</span> {{ formatIndoDate(effectiveRange.end) }}
                    </div>

                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-slate-500 dark:text-slate-400 pt-1 border-t border-slate-200/60 dark:border-slate-700">
                        <div>
                            Status: <strong class="text-slate-700 dark:text-slate-200">{{ status || 'Semua Status' }}</strong>
                        </div>
                        <div class="truncate max-w-full">
                            File: <code class="font-mono text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-900 px-1.5 py-0.5 rounded border border-slate-200 dark:border-slate-700">{{ previewFilename }}</code>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Action Buttons -->
            <div class="px-6 py-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/70 dark:bg-slate-800/40">
                <button @click="emit('close')" type="button"
                    class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-400 hover:bg-slate-200/70 dark:hover:bg-slate-800 transition cursor-pointer">
                    Batal
                </button>

                <button @click="submitExport" type="button" :disabled="!startDate || !endDate || isSubmitting"
                    class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl text-xs font-bold text-white shadow-md transition cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    :class="format === 'excel'
                        ? 'bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 shadow-emerald-600/20'
                        : 'bg-rose-600 hover:bg-rose-700 active:bg-rose-800 shadow-rose-600/20'">
                    <!-- Spinner jika submitting -->
                    <svg v-if="isSubmitting" class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                    </svg>
                    <!-- Download Icon -->
                    <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    <span>
                        {{ format === 'excel' ? 'Unduh Rekap Excel (.xlsx)' : 'Unduh Rekap PDF (.pdf)' }}
                    </span>
                </button>
            </div>
        </div>
    </div>
</template>
