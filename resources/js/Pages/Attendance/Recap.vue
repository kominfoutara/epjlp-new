<script setup>
import { ref, computed } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, Link } from '@inertiajs/vue3';
import {
    Printer,
    FileSpreadsheet,
    FileText,
    ArrowLeft,
    Calendar,
    Building2,
    CheckCircle2,
    AlertCircle,
    UserCheck,
    Clock,
    Filter,
    Wifi,
    RefreshCw,
    Radio,
    X,
    Timer,
    Scale,
    Target,
    Info,
    Users,
    BriefcaseBusiness,
    Stethoscope,
    UserX
} from 'lucide-vue-next';

const props = defineProps({
    recap: Array,
    calculations: Object,
    people: Array,
    holidayCalendar: Object,
    manualJointLeave: Array,
    canManageHolidays: Boolean,
    filters: Object,
    seksiList: Array,
    isPjlp: Boolean,
    defaultFingerprintIp: String,
});

const filterPeriode = ref(props.filters.periode || new Date().toISOString().slice(0, 7));
const filterSeksi = ref(props.filters.seksi_id || '');
const selectedSeksiName = computed(() => props.seksiList?.find(s => String(s.id) === String(filterSeksi.value))?.nama || '');
const filterUser = ref(props.filters.user_id || '');
const pullingHolidays = ref(false);
const leaveDate = ref('');
const leaveName = ref('');
const saveJointLeave = () => {
    router.post(route('attendance.recap.holidays.joint-leave.store'), { tanggal: leaveDate.value, nama: leaveName.value }, {
        preserveScroll: true,
        onSuccess: () => { leaveDate.value = ''; leaveName.value = ''; },
    });
};
const removeJointLeave = (id) => {
    if (confirm('Hapus input cuti bersama admin ini?')) router.delete(route('attendance.recap.holidays.joint-leave.destroy', id), { preserveScroll: true });
};
const pullHolidays = () => {
    pullingHolidays.value = true;
    router.post(route('attendance.recap.holidays.pull'), { year: Number(recapYear.value) }, {
        preserveScroll: true,
        onFinish: () => { pullingHolidays.value = false; },
    });
};

// Sync & Connection Test State
const isSyncing = ref(false);
const isTesting = ref(false);
const showSyncModal = ref(false);
const machineIp = ref(props.defaultFingerprintIp || '');
const connectionStatus = ref(null);

// Inisialisasi bulan dan tahun dari filter periode aktif
const parsePeriodeMonth = () => {
    if (filterPeriode.value && filterPeriode.value.includes('-')) {
        return filterPeriode.value.split('-')[1];
    }
    return String(new Date().getMonth() + 1).padStart(2, '0');
};
const parsePeriodeYear = () => {
    if (filterPeriode.value && filterPeriode.value.includes('-')) {
        return filterPeriode.value.split('-')[0];
    }
    return String(new Date().getFullYear());
};

const syncMonth = ref(parsePeriodeMonth());
const syncYear = ref(parsePeriodeYear());
const recapMonth = ref(parsePeriodeMonth());
const recapYear = ref(parsePeriodeYear());

const updateRecapPeriod = () => {
    filterPeriode.value = `${recapYear.value}-${recapMonth.value}`;
    applyFilter();
};
const availableYears = ref([2024, 2025, 2026, 2027]);

const monthList = [
    { value: 'all', label: 'Semua Bulan' },
    { value: '01', label: 'Januari' },
    { value: '02', label: 'Februari' },
    { value: '03', label: 'Maret' },
    { value: '04', label: 'April' },
    { value: '05', label: 'Mei' },
    { value: '06', label: 'Juni' },
    { value: '07', label: 'Juli' },
    { value: '08', label: 'Agustus' },
    { value: '09', label: 'September' },
    { value: '10', label: 'Oktober' },
    { value: '11', label: 'November' },
    { value: '12', label: 'Desember' },
];

const getSelectedPeriodLabel = () => {
    if (syncMonth.value === 'all' && syncYear.value === 'all') {
        return 'Semua Periode';
    }
    const m = monthList.find(x => x.value === syncMonth.value);
    const mLabel = m ? m.label : syncMonth.value;
    if (syncMonth.value === 'all') {
        return `Semua Bulan (${syncYear.value})`;
    }
    if (syncYear.value === 'all') {
        return `${mLabel} (Semua Tahun)`;
    }
    return `${mLabel} ${syncYear.value}`;
};

const openSyncModal = () => {
    // Sesuaikan pilihan bulan & tahun dengan filter yang sedang dilihat user
    syncMonth.value = parsePeriodeMonth();
    syncYear.value = parsePeriodeYear();
    connectionStatus.value = null;
    showSyncModal.value = true;
};

const triggerSync = () => {
    isSyncing.value = true;
    router.post(route('attendance.sync', undefined, false), {
        ip: machineIp.value || undefined,
        bulan: syncMonth.value,
        tahun: syncYear.value,
    }, {
        preserveState: false,
        onSuccess: (page) => {
            if (page.props.filters?.periode) {
                filterPeriode.value = page.props.filters.periode;
            }
        },
        onFinish: () => {
            isSyncing.value = false;
            showSyncModal.value = false;
        }
    });
};

const testConnection = async () => {
    isTesting.value = true;
    connectionStatus.value = null;
    try {
        const response = await axios.post('/absensi/test-connection', {
            ip: machineIp.value || undefined,
        });
        connectionStatus.value = response.data;
    } catch (e) {
        const errMsg = e.response?.data?.message || e.message || 'Terjadi kesalahan jaringan saat menguji koneksi.';
        connectionStatus.value = {
            success: false,
            message: errMsg,
        };
    } finally {
        isTesting.value = false;
    }
};

const applyFilter = () => {
    router.get(route('attendance.recap'), {
        periode: filterPeriode.value,
        seksi_id: filterSeksi.value || undefined,
        user_id: filterUser.value || undefined,
    }, { preserveState: true, replace: true });
};

const printPage = () => {
    window.print();
};

const exportRecapExcel = () => {
    const params = new URLSearchParams({
        periode: filterPeriode.value,
        seksi_id: filterSeksi.value || '',
        user_id: filterUser.value || '',
    });
    window.location.href = `${route('attendance.rekap.export.excel')}?${params.toString()}`;
};

const exportRecapPdf = () => {
    const params = new URLSearchParams({
        periode: filterPeriode.value,
        seksi_id: filterSeksi.value || '',
        user_id: filterUser.value || '',
    });
    window.open(`${route('attendance.rekap.export.pdf')}?${params.toString()}`, '_blank');
};

const currentDateFormatted = computed(() => {
    const d = new Date();
    const months = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    return `${d.getDate()} ${months[d.getMonth()]} ${d.getFullYear()}`;
});

const periodeFormatted = computed(() => {
    if (!filterPeriode.value) return '-';
    const parts = filterPeriode.value.split('-');
    if (parts.length < 2) return filterPeriode.value;
    const months = [
        'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    const monthIdx = parseInt(parts[1], 10) - 1;
    return `${months[monthIdx] || parts[1]} ${parts[0]}`;
});

// Summary Stats
const totalEmployees = computed(() => props.recap?.length || 0);
const totalHadirWfo = computed(() => props.recap?.reduce((acc, curr) => acc + (Number(curr.total_hadir) || 0), 0) || 0);
const totalDinasLuar = computed(() => props.recap?.reduce((acc, curr) => acc + (Number(curr.total_dl) || 0), 0) || 0);
const totalIzinCuti = computed(() => props.recap?.reduce((acc, curr) => acc + (Number(curr.total_cuti) || 0) + (Number(curr.total_izin) || 0) + (Number(curr.total_sakit) || 0), 0) || 0);
const totalAlpa = computed(() => props.recap?.reduce((acc, curr) => acc + (Number(curr.total_alpa) || 0), 0) || 0);
const selectedCalculation = computed(() => props.calculations?.[filterUser.value || (props.isPjlp ? props.recap?.[0]?.user_id : '')] || null);
const selectedPerson = computed(() => props.recap?.find((person) => String(person.user_id) === String(filterUser.value || (props.isPjlp ? props.recap?.[0]?.user_id : ''))) || null);
const totalDeduction = computed(() => Object.values(props.calculations || {}).reduce((sum, item) => sum + item.totals.total_deduction, 0));
const formatSeconds = (seconds) => {
    const value = Number(seconds) || 0;
    return `${String(Math.floor(value / 3600)).padStart(2, '0')}:${String(Math.floor(value % 3600 / 60)).padStart(2, '0')}:${String(value % 60).padStart(2, '0')}`;
};
const formatMinutes = (seconds) => (Math.max(0, Number(seconds) || 0) / 60).toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const compensationView = computed(() => {
    const totals = selectedCalculation.value?.totals;
    if (!totals) return null;
    const overtime = Math.max(0, Number(totals.compensation) || 0);
    const late = Math.max(0, Number(totals.late) || 0);
    const used = Math.max(0, Number(totals.compensation_used) || 0);
    const uncovered = Math.max(0, late - used);
    const scale = Math.max(overtime, late, 1);
    return {
        overtime, late, used, uncovered,
        balance: Math.max(0, Number(totals.compensation_balance) || 0),
        difference: overtime - late,
        overtimeWidth: `${Math.round(overtime / scale * 100)}%`,
        lateWidth: `${Math.round(late / scale * 100)}%`,
        coverage: late > 0 ? Math.min(100, Math.round(used / late * 100)) : 100,
    };
});

const recapReloadPending = ref(false);
const recapRefreshError = ref('');

const refreshRecap = () => {
    if (showSyncModal.value || isSyncing.value || isTesting.value || recapReloadPending.value) return;
    recapReloadPending.value = true;
    recapRefreshError.value = '';
    router.reload({
        only: ['recap', 'calculations'],
        preserveScroll: true,
        preserveState: true,
        onError: () => { recapRefreshError.value = 'Gagal memperbarui rekap. Coba lagi.'; },
        onFinish: () => { recapReloadPending.value = false; },
    });
};
</script>

<template>
    <Head title="Rekapitulasi Absensi Bulanan PJLP" />

    <AuthenticatedLayout>
        <!-- Header Layar Normal -->
        <template #header>
            <div class="print:hidden flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300">
                            Dokumen Resmi Presensi
                        </span>
                        <span class="text-xs text-slate-400">• Periode: {{ periodeFormatted }}</span>
                    </div>
                    <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-slate-100">
                        Rekapitulasi Presensi Bulanan
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Akumulasi hari kerja, dinas luar, cuti, sakit, dan izin pegawai PJLP sesuai standar Pergub DKI No. 125/2019
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <span v-if="recapRefreshError" class="self-center text-xs text-rose-700" role="alert">{{ recapRefreshError }}</span>
                    <button
                        type="button"
                        @click="exportRecapExcel"
                        class="inline-flex items-center gap-2 px-3.5 py-2 text-xs font-bold rounded-xl border border-emerald-300 bg-white hover:bg-emerald-50 text-emerald-700 shadow-xs transition"
                        title="Unduh Rekapitulasi Presensi Bulanan dalam format Excel"
                    >
                        <FileSpreadsheet class="w-4 h-4 text-emerald-600" />
                        <span>Unduh Excel</span>
                    </button>

                    <button
                        type="button"
                        @click="exportRecapPdf"
                        class="inline-flex items-center gap-2 px-3.5 py-2 text-xs font-bold rounded-xl border border-rose-300 bg-white hover:bg-rose-50 text-rose-700 shadow-xs transition"
                        title="Unduh Rekapitulasi Presensi Bulanan dalam format PDF"
                    >
                        <FileText class="w-4 h-4 text-rose-600" />
                        <span>Unduh PDF</span>
                    </button>

                    <!-- Tombol Tarik Mesin (Khusus Admin/Kasi/Kasudin) -->
                    <button
                        v-if="!isPjlp"
                        type="button"
                        @click="openSyncModal"
                        class="inline-flex items-center gap-2 px-3.5 py-2 text-xs font-bold rounded-xl bg-blue-600 hover:bg-blue-700 text-white shadow-xs transition"
                        title="Tarik data presensi dari mesin fingerprint untuk bulan ini"
                    >
                        <Wifi class="w-4 h-4" />
                        <span>Tarik Mesin</span>
                    </button>

                    <button
                        type="button"
                        @click="printPage"
                        class="inline-flex items-center gap-2 px-4 py-2 text-xs font-bold rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700 shadow-xs transition"
                    >
                        <Printer class="w-4 h-4 text-blue-600" />
                        <span>Cetak Naskah Dinas</span>
                    </button>
                    <Link
                        :href="route('attendance.index')"
                        class="inline-flex items-center gap-2 px-4 py-2 text-xs font-bold rounded-xl bg-blue-600 text-white shadow-xs hover:bg-blue-500 transition"
                    >
                        <span>Presensi Harian</span>
                        <ArrowLeft class="w-4 h-4 rotate-180" />
                    </Link>
                </div>
            </div>
        </template>

        <div class="mx-auto max-w-[1600px] space-y-6 print:m-0 print:w-full print:max-w-none print:space-y-4 print:p-0">
            <!-- ============================================================ -->
            <!-- KOP SURAT RESMI PEMPROV DKI (HANYA MUNCUL SAAT DICETAK)       -->
            <!-- ============================================================ -->
            <div class="hidden print:block mb-6 text-black print:w-full">
                <div class="flex items-center justify-between pb-3 border-b-4 border-double border-black">
                    <div class="w-20 h-20 flex-shrink-0 flex items-center justify-center">
                        <img
                            src="/images/logo-jakarta-utara.png"
                            alt="Lambang Jakarta Utara"
                            class="w-16 h-16 object-contain"
                        />
                    </div>
                    <div class="text-center flex-1 px-4 leading-tight">
                        <div class="text-sm font-bold tracking-wider uppercase">Pemerintah Provinsi Daerah Khusus Ibukota Jakarta</div>
                        <div class="text-base font-extrabold uppercase">Suku Dinas Komunikasi, Informatika dan Statistik</div>
                        <div class="text-lg font-black tracking-wide uppercase">Kota Administrasi Jakarta Utara</div>
                        <div class="text-[10px] mt-1">
                            Jl. Laksamana Yos Sudarso No. 27-29, Kebon Bawang, Tanjung Priok, Jakarta Utara 14320<br />
                            Telepon: (021) 4301234 • Faksimile: (021) 4301235 • Laman: utara.jakarta.go.id
                        </div>
                    </div>
                    <div class="w-20 h-20 flex-shrink-0"></div>
                </div>

                <div class="text-center mt-5 mb-4">
                    <h2 class="text-sm font-black uppercase underline tracking-wide">
                        DAFTAR REKAPITULASI PRESENSI & KINERJA BULANAN PJLP
                    </h2>
                    <div class="text-xs font-semibold mt-1">
                        PERIODE: {{ periodeFormatted.toUpperCase() }}
                        <span v-if="filterSeksi"> • SEKSI: {{ selectedSeksiName.toUpperCase() }}</span>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- RINGKASAN METRIK (PRINT HIDDEN)                              -->
            <!-- ============================================================ -->
            <div class="print:hidden grid grid-cols-2 gap-3 lg:grid-cols-5">
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"><div class="rounded-full bg-sky-50 p-2.5 text-sky-600 dark:bg-sky-950"><Users class="h-6 w-6" /></div><div><p class="text-[10px] font-bold uppercase text-slate-500">Total Pegawai</p><p class="text-2xl font-black">{{ totalEmployees }}</p><p class="text-[10px] text-slate-400">Pegawai PJLP</p></div></div>
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"><div class="rounded-full bg-emerald-50 p-2.5 text-emerald-600 dark:bg-emerald-950"><UserCheck class="h-6 w-6" /></div><div><p class="text-[10px] font-bold uppercase text-emerald-700">Total Hadir (WFO)</p><p class="text-2xl font-black text-emerald-700 dark:text-emerald-300">{{ totalHadirWfo }}</p><p class="text-[10px] text-slate-400">Hari Kehadiran Fisik</p></div></div>
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"><div class="rounded-full bg-blue-50 p-2.5 text-blue-600 dark:bg-blue-950"><BriefcaseBusiness class="h-6 w-6" /></div><div><p class="text-[10px] font-bold uppercase text-blue-700">Dinas Luar (DL)</p><p class="text-2xl font-black text-blue-700 dark:text-blue-300">{{ totalDinasLuar }}</p><p class="text-[10px] text-slate-400">Penugasan Lapangan</p></div></div>
                <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900"><div class="rounded-full bg-amber-50 p-2.5 text-amber-600 dark:bg-amber-950"><Stethoscope class="h-6 w-6" /></div><div><p class="text-[10px] font-bold uppercase text-amber-700">Izin / Cuti / Sakit</p><p class="text-2xl font-black text-amber-700 dark:text-amber-300">{{ totalIzinCuti }}</p><p class="text-[10px] text-slate-400">Keterangan Resmi</p></div></div>
                <div class="col-span-2 flex items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 lg:col-span-1"><div class="rounded-full bg-rose-50 p-2.5 text-rose-600 dark:bg-rose-950"><UserX class="h-6 w-6" /></div><div><p class="text-[10px] font-bold uppercase text-rose-700">Tanpa Keterangan (Alpa)</p><p class="text-2xl font-black text-rose-700 dark:text-rose-300">{{ totalAlpa }}</p><p class="text-[10px] text-slate-400">Ketidakhadiran</p></div></div>
            </div>

            <!-- ============================================================ -->
            <!-- FILTER TOOLBAR (PRINT HIDDEN)                                -->
            <!-- ============================================================ -->
            <div class="print:hidden bg-white dark:bg-slate-900 p-4 rounded-xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-2">
                        <label class="flex items-center gap-1.5 select-none">
                            <Calendar class="w-4 h-4 text-slate-400" />
                            <span class="text-xs font-bold text-slate-600 dark:text-slate-300">Periode:</span>
                        </label>
                        <select
                            v-model="recapMonth"
                            @change="updateRecapPeriod"
                            class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold text-slate-800 dark:text-slate-200 shadow-xs focus:ring-blue-500 focus:border-blue-500 py-1.5 px-3 cursor-pointer"
                        >
                            <option v-for="m in monthList.filter(x => x.value !== 'all')" :key="m.value" :value="m.value">
                                {{ m.label }}
                            </option>
                        </select>
                        <select
                            v-model="recapYear"
                            @change="updateRecapPeriod"
                            class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold text-slate-800 dark:text-slate-200 shadow-xs focus:ring-blue-500 focus:border-blue-500 py-1.5 px-3 cursor-pointer"
                        >
                            <option v-for="y in availableYears" :key="y" :value="String(y)">
                                {{ y }}
                            </option>
                        </select>
                    </div>

                    <div v-if="!isPjlp" class="flex items-center gap-2">
                        <Building2 class="w-4 h-4 text-slate-400" />
                        <label class="text-xs font-bold text-slate-600 dark:text-slate-300">Seksi SKPD:</label>
                        <select
                            v-model="filterSeksi"
                            @change="applyFilter"
                            class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 py-1.5 px-3"
                        >
                            <option value="">Seluruh Seksi Kominfotik</option>
                            <option v-for="s in seksiList" :key="s.id" :value="s.id">{{ s.nama }}</option>
                        </select>
                    </div>
                    <div v-if="!isPjlp" class="flex items-center gap-2">
                        <label for="recap-user" class="text-xs font-bold text-slate-600 dark:text-slate-300">PJLP:</label>
                        <select id="recap-user" v-model="filterUser" @change="applyFilter" class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs shadow-xs">
                            <option value="">Seluruh PJLP</option>
                            <option v-for="person in people" :key="person.id" :value="person.id">{{ person.nama_lengkap }} ({{ person.pin || '-' }})</option>
                        </select>
                    </div>
                </div>

                <div class="text-xs text-slate-500 font-medium">
                    Menampilkan <span class="font-bold text-slate-900 dark:text-slate-100">{{ recap?.length || 0 }}</span> pegawai
                </div>
            </div>

            <section v-if="compensationView" class="overflow-hidden rounded-2xl border border-blue-200 bg-white shadow-sm dark:border-blue-900 dark:bg-slate-900 print:hidden">
                <div class="flex items-center gap-3 bg-gradient-to-r from-blue-900 via-blue-700 to-sky-500 px-5 py-4 text-white print:bg-blue-900">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/15"><Scale class="h-6 w-6" /></div>
                    <div>
                        <h2 class="text-base font-bold sm:text-lg">Kompensasi Lembur vs Keterlambatan</h2>
                        <p class="text-xs text-blue-100">{{ selectedPerson?.nama_lengkap || 'PJLP' }} · {{ periodeFormatted }} · Perbandingan akumulasi pada periode terpilih</p>
                    </div>
                </div>
                <div class="space-y-4 p-4 sm:p-5">
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="flex items-center gap-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4 dark:border-emerald-900 dark:bg-emerald-950/30">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900"><Timer class="h-6 w-6" /></div>
                            <div><p class="text-xs font-semibold text-slate-700 dark:text-slate-200">Akumulasi lembur</p><p class="font-mono text-2xl font-black text-emerald-700 dark:text-emerald-300">{{ formatSeconds(compensationView.overtime) }}</p><p class="text-[11px] text-slate-500">{{ formatMinutes(compensationView.overtime) }} menit</p></div>
                        </div>
                        <div class="flex items-center gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 dark:border-rose-900 dark:bg-rose-950/30">
                            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-rose-100 text-rose-700 dark:bg-rose-900"><Clock class="h-6 w-6" /></div>
                            <div><p class="text-xs font-semibold text-slate-700 dark:text-slate-200">Akumulasi keterlambatan</p><p class="font-mono text-2xl font-black text-rose-700 dark:text-rose-300">{{ formatSeconds(compensationView.late) }}</p><p class="text-[11px] text-slate-500">{{ formatMinutes(compensationView.late) }} menit</p></div>
                        </div>
                        <div class="flex flex-col justify-center rounded-xl border border-slate-200 bg-slate-50 p-4 text-center dark:border-slate-700 dark:bg-slate-800/60">
                            <p class="text-xs font-semibold text-slate-600 dark:text-slate-300">Selisih akumulasi (lembur − terlambat)</p>
                            <p class="font-mono text-2xl font-black" :class="compensationView.difference >= 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'">{{ compensationView.difference >= 0 ? '+' : '−' }}{{ formatSeconds(Math.abs(compensationView.difference)) }}</p>
                            <p class="text-[11px] text-slate-500">Selisih akhir periode sebelum pulang cepat dan alpa</p>
                        </div>
                        <div class="flex items-center gap-3 rounded-xl border p-4" :class="compensationView.uncovered === 0 ? 'border-emerald-200 bg-emerald-50 dark:border-emerald-900 dark:bg-emerald-950/30' : 'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/30'">
                            <CheckCircle2 v-if="compensationView.uncovered === 0" class="h-10 w-10 shrink-0 text-emerald-700" />
                            <AlertCircle v-else class="h-10 w-10 shrink-0 text-amber-700" />
                            <div><p class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ compensationView.late === 0 ? 'Tidak ada keterlambatan' : (compensationView.uncovered === 0 ? 'Keterlambatan tertutup saldo' : 'Masih ada keterlambatan') }}</p><p class="text-xs text-slate-600 dark:text-slate-300">{{ compensationView.uncovered === 0 ? `Saldo akhir ${formatSeconds(compensationView.balance)}` : `${formatSeconds(compensationView.uncovered)} belum tertutup saldo` }}</p></div>
                        </div>
                    </div>
                    <div class="grid gap-4 rounded-xl border border-blue-100 bg-blue-50/40 p-4 dark:border-blue-900 dark:bg-blue-950/20 lg:grid-cols-[minmax(0,1fr)_220px]">
                        <div class="space-y-2.5">
                            <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Perbandingan durasi</h3>
                            <div class="grid grid-cols-[75px_minmax(0,1fr)_125px] items-center gap-2 text-xs"><span class="font-semibold">Lembur</span><div class="h-3 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"><div class="h-full rounded-full bg-emerald-500" :style="{ width: compensationView.overtimeWidth }"></div></div><span class="text-right font-mono">{{ formatSeconds(compensationView.overtime) }}</span></div>
                            <div class="grid grid-cols-[75px_minmax(0,1fr)_125px] items-center gap-2 text-xs"><span class="font-semibold">Terlambat</span><div class="h-3 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700"><div class="h-full rounded-full bg-rose-500" :style="{ width: compensationView.lateWidth }"></div></div><span class="text-right font-mono">{{ formatSeconds(compensationView.late) }}</span></div>
                        </div>
                        <div class="flex items-center gap-3 border-t border-blue-100 pt-3 dark:border-blue-900 lg:border-l lg:border-t-0 lg:pl-4 lg:pt-0"><Target class="h-9 w-9 shrink-0 text-blue-600" /><div><p class="text-xs font-semibold">Keterlambatan terkompensasi</p><p class="text-3xl font-black text-emerald-700 dark:text-emerald-300">{{ compensationView.coverage }}%</p><p class="text-[11px] text-slate-500">{{ formatSeconds(compensationView.used) }} saldo dipakai</p></div></div>
                    </div>
                    <p class="text-[11px] leading-relaxed text-slate-500"><Info class="mr-1 inline h-3.5 w-3.5" />Seluruh lembur periode terpilih dapat menutup keterlambatan pada periode yang sama, termasuk tanggal sebelum lembur. Pulang cepat dan alpa tetap dihitung terpisah.</p>
                </div>
            </section>

            <div class="print:hidden bg-white dark:bg-slate-900 p-4 rounded-xl border border-slate-200 dark:border-slate-800">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-sm">Libur Nasional & Cuti Bersama {{ recapYear }}</h2>
                        <p class="text-xs text-slate-500">{{ holidayCalendar ? `${Object.keys(holidayCalendar.dates).length} tanggal ditarik ${holidayCalendar.pulled_at}${holidayCalendar.types ? '' : ' (kalender lama: hanya libur nasional; tarik ulang untuk cuti bersama)'}` : 'Kalender SKB belum tersedia untuk tahun ini.' }}</p>
                    </div>
                    <button v-if="!isPjlp" type="button" @click="pullHolidays" :disabled="pullingHolidays" class="px-3 py-2 rounded-lg bg-blue-600 text-white text-xs font-bold disabled:opacity-50">{{ pullingHolidays ? 'Menarik...' : 'Tarik Kalender SKB dari API' }}</button>
                </div>
                <div v-if="holidayCalendar" class="mt-3 grid sm:grid-cols-2 lg:grid-cols-3 gap-1 text-xs max-h-36 overflow-y-auto">
                    <div v-for="(name, date) in holidayCalendar.dates" :key="date"><strong>{{ date }}</strong> — {{ name }}</div>
                </div>
                <div v-if="canManageHolidays" class="mt-4 border-t border-slate-200 pt-3">
                    <p class="text-xs font-bold mb-2">Tambah Cuti Bersama (Admin)</p>
                    <form @submit.prevent="saveJointLeave" class="flex flex-wrap gap-2">
                        <input v-model="leaveDate" type="date" required class="rounded-lg border-slate-300 text-xs" />
                        <input v-model="leaveName" type="text" required maxlength="255" placeholder="Nama cuti bersama" class="rounded-lg border-slate-300 text-xs" />
                        <button type="submit" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white">Simpan</button>
                    </form>
                    <div v-for="entry in manualJointLeave" :key="entry.id" class="mt-2 flex items-center gap-2 text-xs">
                        <span>{{ entry.tanggal }} — {{ entry.nama }} (Admin)</span>
                        <button type="button" @click="removeJointLeave(entry.id)" class="text-rose-600">Hapus</button>
                    </div>
                </div>
            </div>

            <div v-if="!filterUser && !isPjlp" class="bg-white dark:bg-slate-900 p-4 rounded-xl border border-slate-200 dark:border-slate-800 overflow-x-auto">
                <h2 class="font-bold text-lg">Ringkasan Absensi dan Pengurangan Seluruh PJLP</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mb-3">Terlambat adalah durasi sebelum saldo lembur dipakai; alpa dihitung dalam hari; saldo lembur adalah sisa akhir bulan. Total pengurangan sudah memperhitungkan saldo yang dipakai, pulang cepat, dan jam kerja pada hari alpa. Durasi ditampilkan dalam jam:menit:detik.</p>
                <table class="w-full text-xs"><thead><tr class="bg-slate-100 dark:bg-slate-800"><th class="p-2 text-left">Nama</th><th class="p-2">Total terlambat</th><th class="p-2">Total alpa (hari)</th><th class="p-2">Sisa saldo lembur</th><th class="p-2">Total pengurangan</th></tr></thead>
                    <tbody><tr v-for="item in recap" :key="item.user_id" class="border-t border-slate-200 dark:border-slate-700"><td class="p-2">{{ item.nama_lengkap }}</td><td class="p-2 text-center font-mono">{{ formatSeconds(calculations?.[item.user_id]?.totals.late) }}</td><td class="p-2 text-center">{{ calculations?.[item.user_id]?.totals.missing }}</td><td class="p-2 text-center font-mono">{{ formatSeconds(calculations?.[item.user_id]?.totals.compensation_balance) }}</td><td class="p-2 text-center font-mono">{{ formatSeconds(calculations?.[item.user_id]?.totals.total_deduction) }}</td></tr></tbody>
                </table>
                <p class="text-sm font-bold mt-3">Total pengurangan seluruh PJLP: {{ formatSeconds(totalDeduction) }}</p>
            </div>

            <section v-if="selectedCalculation" class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5 print:break-inside-avoid">
                <h2 class="text-base font-bold text-slate-900 dark:text-slate-100 sm:text-lg">Rincian Perhitungan Pengurangan — {{ selectedPerson?.nama_lengkap || 'PJLP' }}</h2>
                <div class="grid grid-cols-2 gap-2 text-xs text-slate-600 dark:text-slate-300 md:grid-cols-5">
                    <div>Hari kerja: <strong class="text-slate-900 dark:text-white">{{ selectedCalculation.totals.work_days }}</strong></div>
                    <div>Hadir lengkap: <strong class="text-slate-900 dark:text-white">{{ selectedCalculation.totals.complete }}</strong></div>
                    <div>Hadir tidak lengkap: <strong class="text-slate-900 dark:text-white">{{ selectedCalculation.totals.incomplete }}</strong></div>
                    <div>Tanpa data/alpa: <strong class="text-slate-900 dark:text-white">{{ selectedCalculation.totals.missing }}</strong></div>
                    <div>Hari libur: <strong class="text-slate-900 dark:text-white">{{ selectedCalculation.totals.holidays }}</strong></div>
                </div>
                <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
                    <table class="w-full min-w-[620px] border-collapse text-xs">
                        <thead><tr class="bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><th class="p-2.5 text-left">Komponen</th><th class="p-2.5 text-right">Total (HH:MM:SS)</th><th class="p-2.5 text-right">Menit</th></tr></thead>
                        <tbody>
                            <tr v-for="row in [['Terlambat', 'late'], ['Pulang cepat', 'early'], ['Lembur masuk saldo (hari kerja maks. 90 menit; libur SKB maks. 8 jam)', 'compensation'], ['Saldo dipakai untuk terlambat', 'compensation_used'], ['Sisa saldo akhir bulan', 'compensation_balance'], ['Pengurangan waktu (terlambat setelah saldo + pulang cepat)', 'time_deduction'], ['Potongan absen (ketidakhadiran/tanpa data)', 'absence_deduction'], ['Total pengurangan', 'total_deduction']]" :key="row[1]" class="border-t border-slate-200 dark:border-slate-700" :class="row[1] === 'time_deduction' ? 'bg-emerald-50 dark:bg-emerald-950/20' : row[1] === 'absence_deduction' ? 'bg-rose-50 dark:bg-rose-950/20' : row[1] === 'total_deduction' ? 'font-bold bg-slate-50 dark:bg-slate-800/60' : ''">
                                <td class="p-2.5">{{ row[0] }}</td><td class="p-2.5 text-right font-mono">{{ formatSeconds(selectedCalculation.totals[row[1]]) }}</td><td class="p-2.5 text-right">{{ formatMinutes(selectedCalculation.totals[row[1]]) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                    <div class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800/50"><Calendar class="h-8 w-8 shrink-0 text-blue-600" /><div><p class="text-xs font-semibold">Ekuivalen Hari Pengurangan</p><p class="text-xl font-black text-emerald-700 dark:text-emerald-300">{{ selectedCalculation.totals.day_equivalent.toFixed(4) }} hari</p><p class="text-[11px] text-slate-500">Total pengurangan / total jam kerja</p></div></div>
                    <div class="flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50 p-3 dark:border-blue-900 dark:bg-blue-950/20"><Info class="h-6 w-6 shrink-0 text-blue-600" /><div class="text-xs"><p class="font-bold">Catatan perhitungan</p><p>Pengurangan waktu: {{ formatSeconds(selectedCalculation.totals.time_deduction) }} setelah saldo dipakai.</p><p>Potongan absen: {{ formatSeconds(selectedCalculation.totals.absence_deduction) }} dari {{ selectedCalculation.totals.missing }} hari alpa.</p></div></div>
                </div>
            </section>

            <section v-if="selectedCalculation" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-5">
                <h2 class="mb-3 text-base font-bold text-slate-900 dark:text-slate-100 sm:text-lg">Rincian Harian</h2>
                <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700"><table class="w-full min-w-[1120px] border-collapse text-xs">
                    <thead><tr class="bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200"><th v-for="title in ['Tanggal', 'Jadwal', 'Scan masuk', 'Scan pulang', 'Terlambat', 'Pulang cepat', 'Lembur', 'Saldo dialokasikan', 'Sisa alokasi bulan', 'Pengurangan', 'Potong absen', 'Keterangan']" :key="title" class="p-2 text-left whitespace-nowrap">{{ title }}</th></tr></thead>
                    <tbody><tr v-for="day in selectedCalculation.days" :key="day.date" class="border-t border-slate-200 dark:border-slate-700" :class="{'bg-rose-50 dark:bg-rose-950/20': day.absence_deduction !== '00:00:00'}"><td v-for="field in ['date', 'schedule', 'scan_in', 'scan_out', 'late', 'early', 'compensation', 'compensation_used', 'compensation_balance', 'time_deduction', 'absence_deduction', 'status']" :key="field" class="p-2 whitespace-nowrap">{{ day[field] || '-' }}</td></tr></tbody>
                </table></div>
            </section>

            <!-- ============================================================ -->
            <!-- TABEL REKAPITULASI RESMI                                     -->
            <!-- ============================================================ -->
            <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden print:border print:border-black print:shadow-none print:rounded-none print:overflow-visible print:w-full">
                <div class="hidden md:block overflow-x-auto print:block print:overflow-visible">
                    <table class="w-full text-left border-collapse text-xs print:text-[10px] print:w-full">
                        <thead class="print:table-header-group">
                            <tr class="bg-slate-100 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 font-bold uppercase tracking-wider print:bg-slate-200 print:text-black print:border-b print:border-black">
                                <th class="py-3 px-3 w-10 text-center border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black">No</th>
                                <th class="py-3 px-4 border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black">Nama Lengkap & NIK / Posisi</th>
                                <th class="py-3 px-3 text-center border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black">PIN Mesin</th>
                                <th class="py-3 px-3 border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black">Seksi Penempatan</th>
                                <th class="py-3 px-3 text-center font-bold text-emerald-700 dark:text-emerald-400 bg-emerald-50/50 dark:bg-emerald-950/20 border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black print:text-black">
                                    Hadir WFO
                                </th>
                                <th class="py-3 px-3 text-center font-bold text-blue-700 dark:text-blue-400 bg-blue-50/50 dark:bg-blue-950/20 border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black print:text-black">
                                    Dinas Luar
                                </th>
                                <th class="py-3 px-3 text-center font-bold text-sky-700 dark:text-sky-400 border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black print:text-black">
                                    Sakit
                                </th>
                                <th class="py-3 px-3 text-center font-bold text-amber-700 dark:text-amber-400 border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black print:text-black">
                                    Cuti
                                </th>
                                <th class="py-3 px-3 text-center font-bold text-purple-700 dark:text-purple-400 border-r border-slate-200 dark:border-slate-700 print:border-r print:border-black print:text-black">
                                    Izin
                                </th>
                                <th class="py-3 px-3 text-center font-bold text-rose-700 dark:text-rose-400 bg-rose-50/50 dark:bg-rose-950/20 print:text-black">
                                    Alpa
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 print:divide-black">
                            <tr v-if="!recap || recap.length === 0">
                                <td colspan="10" class="py-12 text-center text-slate-400 print:text-black print:border-b print:border-black">
                                    Belum ada catatan rekapitulasi pada periode {{ periodeFormatted }}.
                                </td>
                            </tr>
                            <tr
                                v-for="(item, idx) in recap"
                                :key="item.user_id"
                                class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 print:hover:bg-transparent print:break-inside-avoid"
                            >
                                <td class="py-2.5 px-3 text-center text-slate-500 font-mono border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ idx + 1 }}
                                </td>
                                <td class="py-2.5 px-4 font-semibold text-slate-900 dark:text-slate-100 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.nama_lengkap }}
                                    <div class="text-[10px] font-normal text-slate-500 dark:text-slate-400 print:text-black">
                                        {{ item.posisi || 'Tenaga Pendukung PJLP' }}
                                    </div>
                                </td>
                                <td class="py-2.5 px-3 text-center font-mono text-slate-600 dark:text-slate-300 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.pin || '-' }}
                                </td>
                                <td class="py-2.5 px-3 text-slate-700 dark:text-slate-300 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.seksi || 'Sudin Kominfotik' }}
                                </td>
                                <td class="py-2.5 px-3 text-center font-bold text-emerald-700 dark:text-emerald-400 bg-emerald-50/30 dark:bg-emerald-950/10 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.total_hadir || 0 }}
                                </td>
                                <td class="py-2.5 px-3 text-center font-bold text-blue-700 dark:text-blue-400 bg-blue-50/30 dark:bg-blue-950/10 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.total_dl || 0 }}
                                </td>
                                <td class="py-2.5 px-3 text-center font-semibold text-slate-700 dark:text-slate-300 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.total_sakit || 0 }}
                                </td>
                                <td class="py-2.5 px-3 text-center font-semibold text-slate-700 dark:text-slate-300 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.total_cuti || 0 }}
                                </td>
                                <td class="py-2.5 px-3 text-center font-semibold text-slate-700 dark:text-slate-300 border-r border-slate-100 dark:border-slate-800 print:border-r print:border-b print:border-black print:text-black">
                                    {{ item.total_izin || 0 }}
                                </td>
                                <td class="py-2.5 px-3 text-center font-bold text-rose-700 dark:text-rose-400 bg-rose-50/30 dark:bg-rose-950/10 print:border-b print:border-black print:text-black">
                                    {{ item.total_alpa || 0 }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Adaptive Cards for Attendance Recap -->
                <div class="block md:hidden print:hidden p-3.5 space-y-3 bg-slate-50/50 dark:bg-slate-950/20">
                    <div v-if="!recap || recap.length === 0" class="py-10 text-center text-slate-400 bg-white dark:bg-slate-900 rounded-2xl border border-dashed border-slate-200 dark:border-slate-800 p-6">
                        <div class="text-xs">Belum ada catatan rekapitulasi pada periode {{ periodeFormatted }}.</div>
                    </div>

                    <div v-for="(item, idx) in recap" :key="'mob-recap-' + item.user_id"
                        class="p-4 rounded-2xl border border-slate-200/90 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-2xs space-y-3 transition">
                        <!-- Top Header: Nama & Seksi -->
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <div class="font-bold text-xs text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                                    <span class="font-mono text-slate-400 text-[11px]">#{{ idx + 1 }}</span>
                                    <span class="truncate">{{ item.nama_lengkap }}</span>
                                </div>
                                <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                    {{ item.posisi || 'Tenaga Pendukung PJLP' }}
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-md font-mono text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 flex-shrink-0">
                                PIN: {{ item.pin || '-' }}
                            </span>
                        </div>

                        <!-- Seksi tag -->
                        <div class="text-[11px] text-slate-500 dark:text-slate-400">
                            🏢 {{ item.seksi || 'Sudin Kominfotik' }}
                        </div>

                        <!-- 6-Metric Mini Grid -->
                        <div class="grid grid-cols-3 gap-2 pt-1 text-center text-xs">
                            <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200/80 dark:border-emerald-800">
                                <div class="text-[10px] font-bold text-emerald-700 dark:text-emerald-300">WFO</div>
                                <div class="font-mono font-black text-sm text-emerald-800 dark:text-emerald-200 mt-0.5">{{ item.total_hadir || 0 }}</div>
                            </div>
                            <div class="p-2 rounded-xl bg-blue-50 dark:bg-blue-950/40 border border-blue-200/80 dark:border-blue-800">
                                <div class="text-[10px] font-bold text-blue-700 dark:text-blue-300">DL</div>
                                <div class="font-mono font-black text-sm text-blue-800 dark:text-blue-200 mt-0.5">{{ item.total_dl || 0 }}</div>
                            </div>
                            <div class="p-2 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200/80 dark:border-sky-800">
                                <div class="text-[10px] font-bold text-sky-700 dark:text-sky-300">Sakit</div>
                                <div class="font-mono font-black text-sm text-sky-800 dark:text-sky-200 mt-0.5">{{ item.total_sakit || 0 }}</div>
                            </div>
                            <div class="p-2 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800">
                                <div class="text-[10px] font-bold text-amber-700 dark:text-amber-300">Cuti</div>
                                <div class="font-mono font-black text-sm text-amber-800 dark:text-amber-200 mt-0.5">{{ item.total_cuti || 0 }}</div>
                            </div>
                            <div class="p-2 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-200/80 dark:border-purple-800">
                                <div class="text-[10px] font-bold text-purple-700 dark:text-purple-300">Izin</div>
                                <div class="font-mono font-black text-sm text-purple-800 dark:text-purple-200 mt-0.5">{{ item.total_izin || 0 }}</div>
                            </div>
                            <div class="p-2 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200/80 dark:border-rose-800">
                                <div class="text-[10px] font-bold text-rose-700 dark:text-rose-300">Alpa</div>
                                <div class="font-mono font-black text-sm text-rose-800 dark:text-rose-200 mt-0.5">{{ item.total_alpa || 0 }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- KOLOM TANDA TANGAN NASKAH DINAS (PRINT ONLY)                 -->
            <!-- ============================================================ -->
            <div class="hidden print:block mt-8 text-black text-xs leading-normal print:break-inside-avoid break-inside-avoid">
                <div class="flex justify-between items-start px-8">
                    <div class="text-center w-64">
                        <p>Mengetahui,</p>
                        <p class="font-bold">Kepala Suku Dinas Kominfotik</p>
                        <p class="text-[10px]">Kota Administrasi Jakarta Utara</p>
                        <div class="h-20"></div>
                        <p class="font-bold underline uppercase">( .................................................... )</p>
                        <p class="text-[10px]">NIP. ....................................................</p>
                    </div>

                    <div class="text-center w-64">
                        <p>Jakarta Utara, {{ currentDateFormatted }}</p>
                        <p class="font-bold">Kepala Seksi / Verifikator Kinerja</p>
                        <p class="text-[10px]">Suku Dinas Kominfotik Jakarta Utara</p>
                        <div class="h-20"></div>
                        <p class="font-bold underline uppercase">( .................................................... )</p>
                        <p class="text-[10px]">NIP. ....................................................</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================ -->
        <!-- MODAL TARIK LOG MESIN FINGERPRINT DENGAN FILTER BULAN & TAHUN -->
        <!-- ============================================================ -->
        <div
            v-if="showSyncModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs"
        >
            <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-lg bg-blue-50 text-blue-600">
                            <Radio class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900">
                                Sinkronisasi Mesin Absen
                            </h3>
                            <p class="text-[11px] text-slate-500">
                                Protokol SOAP / XML Service Mesin Fingerprint
                            </p>
                        </div>
                    </div>
                    <button @click="showSyncModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-600">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <p class="text-xs text-slate-600 leading-relaxed">
                    Sistem akan mengambil log presensi dari mesin fingerprint kantor Sudin Kominfotik dan menyaringnya sesuai bulan dan tahun yang Anda pilih.
                </p>

                <!-- Filter Bulan & Tahun Penarikan Mesin -->
                <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-3">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                            <Calendar class="w-4 h-4 text-blue-600" />
                            <span>Filter Bulan & Tahun</span>
                        </label>
                        <span class="text-[11px] font-bold text-blue-700 bg-blue-100/70 px-2 py-0.5 rounded-md border border-blue-200">
                            {{ getSelectedPeriodLabel() }}
                        </span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">
                                Pilih Bulan
                            </label>
                            <select
                                v-model="syncMonth"
                                class="w-full rounded-lg border-slate-300 bg-white text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 py-2 px-2.5 font-medium text-slate-800"
                            >
                                <option v-for="m in monthList" :key="m.value" :value="m.value">
                                    {{ m.label }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 mb-1">
                                Pilih Tahun
                            </label>
                            <select
                                v-model="syncYear"
                                class="w-full rounded-lg border-slate-300 bg-white text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 py-2 px-2.5 font-medium text-slate-800"
                            >
                                <option value="all">Semua Tahun</option>
                                <option v-for="yr in availableYears" :key="yr" :value="String(yr)">
                                    {{ yr }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-500 leading-snug">
                        Sistem hanya akan menarik dan memproses data kehadiran pada <strong>{{ getSelectedPeriodLabel() }}</strong>.
                    </p>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                        IP Address Mesin Fingerprint
                    </label>
                    <input
                        type="text"
                        v-model="machineIp"
                        :placeholder="defaultFingerprintIp ? `Default server: ${defaultFingerprintIp}` : 'Contoh: 10.130.56.7'"
                        class="w-full rounded-lg border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 p-2.5 font-mono text-slate-900 dark:text-slate-100"
                    />
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                        Konfigurasi aktif: <span class="font-mono font-semibold text-blue-600 dark:text-blue-400">{{ machineIp || defaultFingerprintIp || '10.130.56.7' }}</span> (Port: 80, Comm Key: 101).
                    </p>
                </div>

                <!-- Status Hasil Uji Koneksi -->
                <div
                    v-if="connectionStatus"
                    class="p-3 rounded-xl text-xs flex items-start gap-2"
                    :class="connectionStatus.success ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200'"
                >
                    <CheckCircle2 v-if="connectionStatus.success" class="w-4 h-4 text-emerald-600 flex-shrink-0 mt-0.5" />
                    <AlertCircle v-else class="w-4 h-4 text-rose-600 flex-shrink-0 mt-0.5" />
                    <div>
                        <span class="font-bold">{{ connectionStatus.success ? 'Koneksi Berhasil: ' : 'Koneksi Gagal: ' }}</span>
                        <span>{{ connectionStatus.message }}</span>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-3 border-t border-slate-100">
                    <button
                        type="button"
                        @click="testConnection"
                        :disabled="isTesting"
                        class="text-xs font-bold text-blue-600 hover:text-blue-500 underline disabled:opacity-50 inline-flex items-center gap-1"
                    >
                        <Wifi class="w-3.5 h-3.5" />
                        <span>{{ isTesting ? 'Menguji koneksi...' : 'Uji Koneksi SOAP' }}</span>
                    </button>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="showSyncModal = false"
                            class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 rounded-lg"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="triggerSync"
                            :disabled="isSyncing"
                            class="px-4 py-2 text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white rounded-lg shadow-xs disabled:opacity-50 inline-flex items-center gap-1.5"
                        >
                            <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': isSyncing }" />
                            <span>{{ isSyncing ? 'Menarik data...' : 'Tarik Sekarang' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
