<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ref, computed, watch } from 'vue';

const props = defineProps({
    role: String,
    userSeksi: String,
    currentMonthLabel: String,
    // PJLP Props (fallback for PJLP role)
    todayAttendance: Object,
    attendanceStats: Object,
    activityStats: Object,
    pjlpMonthlyStats: Array,
    availableYears: Array,
    recentActivities: Array,
    recentDinasLuar: Array,
    // Kasi & Admin Props
    totalPjlp: Number,
    filters: Object,
    kpiStats: Object,
    seksiActivityStats: Array,
    seksiCategoryTrends: Array,
    categoryDistribution: Array,
    topCategories: Array,
    validationStats: Object,
    topSeksi: Array,
    seksiList: Array,
    monthlyStats: Array,
    todayStats: Object,
    activities: Object,
    pjlpList: Array,
    categories: Array,
    pendingDinasLuar: Array,
    pendingDinasLuarCount: Number,
    systemStatus: Object,
    superadminData: Object,
    isKasudin: Boolean,
    canValidate: Boolean,
});

const page = usePage();
const isSuperadmin = computed(() => props.role === 'Superadmin');
const isPjlp = computed(() => props.role === 'PJLP');
const isKasudin = computed(() => props.role === 'Kasudin' || page.props.auth?.user?.role === 'Kasudin');
const canValidateActivities = computed(() => !isKasudin.value && !isSuperadmin.value && !isPjlp.value);

// ==========================================
// STATE & REACTIVE FILTERS
// ==========================================
const selectedYear = ref(props.filters?.tahun || new Date().getFullYear());
const selectedMonth = ref(props.filters?.bulan !== undefined ? String(props.filters.bulan) : 'all');
const dashboardYears = computed(() => {
    const currentYear = new Date().getFullYear();
    const years = Array.from({ length: 6 }, (_, index) => currentYear - 4 + index);
    return [...new Set([...years, Number(selectedYear.value)])].sort((a, b) => b - a);
});
const selectedStatus = ref(props.filters?.status || 'all');
const selectedSeksi = ref(props.filters?.seksi || 'all');
const selectedSeksiId = computed(() => props.seksiList?.find(s => s.nama === selectedSeksi.value)?.id);
const selectedUserId = ref(props.filters?.user_id || '');
const selectedCategory = ref(props.filters?.kategori || 'all');
const searchQuery = ref(props.filters?.search || '');

// Sync filters when props update
watch(
    () => props.filters,
    (newFilters) => {
        if (newFilters) {
            if (newFilters.tahun !== undefined) selectedYear.value = newFilters.tahun;
            if (newFilters.bulan !== undefined) selectedMonth.value = String(newFilters.bulan);
            if (newFilters.status !== undefined) selectedStatus.value = newFilters.status;
            if (newFilters.seksi !== undefined) selectedSeksi.value = newFilters.seksi;
        }
    },
    { deep: true }
);

// Realtime & Sync State
const isRefreshing = ref(false);

// UI Modals & Drawers
const showPresensiDrawer = ref(false);
const presensiFilterSeksi = ref('all');
const presensiFilterStatus = ref('all');

const openDrawerForSeksi = (seksiNama) => {
    presensiFilterSeksi.value = seksiNama;
    showPresensiDrawer.value = true;
};

const togglePresensiDrawer = () => {
    showPresensiDrawer.value = !showPresensiDrawer.value;
    if (!showPresensiDrawer.value) {
        presensiFilterStatus.value = 'all';
    }
};

const openPresensiByStatus = (statusKey) => {
    if (showPresensiDrawer.value && presensiFilterStatus.value === statusKey) {
        showPresensiDrawer.value = false;
        presensiFilterStatus.value = 'all';
    } else {
        presensiFilterStatus.value = statusKey;
        showPresensiDrawer.value = true;
    }
};

const presensiMetrics = computed(() => {
    const s = props.todayStats || {};
    const items = [
        {
            key: 'WFO',
            label: 'WFO',
            count: Number(s.total_hadir || 0),
            dotClass: 'bg-emerald-500',
            barClass: 'bg-emerald-500',
            activeClass: 'bg-emerald-50/80 dark:bg-emerald-950/40 border-emerald-300 dark:border-emerald-700 ring-1 ring-emerald-500/20',
            countClass: 'text-emerald-700 dark:text-emerald-300',
        },
        {
            key: 'DL',
            label: 'Dinas Luar',
            count: Number(s.total_dl || 0),
            dotClass: 'bg-indigo-500',
            barClass: 'bg-indigo-500',
            activeClass: 'bg-indigo-50/80 dark:bg-indigo-950/40 border-indigo-300 dark:border-indigo-700 ring-1 ring-indigo-500/20',
            countClass: 'text-indigo-700 dark:text-indigo-300',
        },
        {
            key: 'SAKIT',
            label: 'Sakit',
            count: Number(s.total_sakit || 0),
            dotClass: 'bg-amber-500',
            barClass: 'bg-amber-500',
            activeClass: 'bg-amber-50/80 dark:bg-amber-950/40 border-amber-300 dark:border-amber-700 ring-1 ring-amber-500/20',
            countClass: 'text-amber-700 dark:text-amber-300',
        },
        {
            key: 'IZIN',
            label: 'Izin',
            count: Number(s.total_izin || 0),
            dotClass: 'bg-sky-500',
            barClass: 'bg-sky-500',
            activeClass: 'bg-sky-50/80 dark:bg-sky-950/40 border-sky-300 dark:border-sky-700 ring-1 ring-sky-500/20',
            countClass: 'text-sky-700 dark:text-sky-300',
        },
    ];

    if (Number(s.total_cuti || 0) > 0) {
        items.push({
            key: 'CUTI_SAKIT',
            label: 'Cuti',
            count: Number(s.total_cuti || 0),
            dotClass: 'bg-purple-500',
            barClass: 'bg-purple-500',
            activeClass: 'bg-purple-50/80 dark:bg-purple-950/40 border-purple-300 dark:border-purple-700 ring-1 ring-purple-500/20',
            countClass: 'text-purple-700 dark:text-purple-300',
        });
    }

    items.push({
        key: 'BELUM_HADIR',
        label: 'Belum Hadir',
        count: Number(s.total_belum_hadir || 0),
        dotClass: 'bg-rose-500',
        barClass: 'bg-rose-400/80 dark:bg-rose-500/70',
        activeClass: 'bg-rose-50/80 dark:bg-rose-950/40 border-rose-300 dark:border-rose-700 ring-1 ring-rose-500/20',
        countClass: 'text-rose-700 dark:text-rose-300',
    });

    return items;
});

const presensiBarTotal = computed(() => {
    return presensiMetrics.value.reduce((acc, m) => acc + m.count, 0);
});

const presensiDailySummary = computed(() => {
    const list = props.todayStats?.list || [];
    const total = props.todayStats?.total_pjlp || list.length;
    const recorded = list.filter((p) => p.status && p.status !== 'BELUM HADIR' && p.status !== 'ALPA').length;
    return {
        recorded,
        total,
        percent: total > 0 ? Math.round((recorded / total) * 100) : 0,
    };
});

const filteredPresensiList = computed(() => {
    let list = props.todayStats?.list || [];
    if (presensiFilterSeksi.value !== 'all') {
        const clean = presensiFilterSeksi.value.toLowerCase().replace(/^(seksi|subbagian)\s+/i, '').trim();
        list = list.filter(p => (p.seksi || '').toLowerCase().includes(clean));
    }
    if (presensiFilterStatus.value !== 'all') {
        if (presensiFilterStatus.value === 'WFO') {
            list = list.filter(p => p.status === 'WFO');
        } else if (presensiFilterStatus.value === 'DL') {
            list = list.filter(p => (p.status || '').startsWith('DL'));
        } else if (presensiFilterStatus.value === 'SAKIT') {
            list = list.filter(p => (p.status || '').includes('SAKIT'));
        } else if (presensiFilterStatus.value === 'IZIN') {
            list = list.filter(p => (p.status || '').includes('IZIN'));
        } else if (presensiFilterStatus.value === 'CUTI_SAKIT') {
            list = list.filter(p => ['SAKIT', 'CUTI'].some(k => (p.status || '').includes(k)) || (p.status || '').includes('IZIN'));
        } else if (presensiFilterStatus.value === 'BELUM_HADIR') {
            list = list.filter(p => p.status === 'BELUM HADIR' || p.status === 'ALPA');
        }
    }
    return list;
});
const showDetailModal = ref(false);
const showRejectModal = ref(false);
const selectedActivity = ref(null);
const rejectionNote = ref('');
const rejectReasonPreset = ref('');
const previewPhotoUrl = ref(null);

const formatPhotoUrl = (path) => {
    if (!path) return '';
    if (path.startsWith('http://') || path.startsWith('https://') || path.startsWith('data:')) {
        return path;
    }
    const cleanPath = path.replace(/^\/?storage\//, '').replace(/^\//, '');
    return '/storage/' + cleanPath;
};

// Batch Selection
const selectedIds = ref([]);
const isBatchProcessing = ref(false);

// Toast Notification
const toastMessage = ref('');
const toastType = ref('success');
const showToast = ref(false);

const triggerToast = (msg, type = 'success') => {
    toastMessage.value = msg;
    toastType.value = type;
    showToast.value = true;
    setTimeout(() => {
        showToast.value = false;
    }, 4000);
};

// ==========================================
// REFRESH & INERTIA FILTER APPLICATION
// ==========================================
const applyFilters = () => {
    isRefreshing.value = true;
    router.get(
        route('dashboard'),
        {
            tahun: selectedYear.value,
            bulan: selectedMonth.value,
            status: selectedStatus.value,
            seksi_id: selectedSeksi.value !== 'all' ? selectedSeksiId.value : undefined,
            user_id: selectedUserId.value || undefined,
            kategori: selectedCategory.value !== 'all' ? selectedCategory.value : undefined,
            search: searchQuery.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: isSuperadmin.value
                ? ['superadminData', 'systemStatus']
                : (isPjlp.value
                    ? ['activityStats', 'pjlpMonthlyStats', 'attendanceStats', 'filters', 'currentMonthLabel', 'availableYears']
                    : ['kpiStats', 'seksiActivityStats', 'monthlyStats', 'todayStats', 'activities', 'filters', 'seksiCategoryTrends', 'categoryDistribution', 'topCategories', 'validationStats', 'topSeksi']),
            onFinish: () => {
                isRefreshing.value = false;
            },
        }
    );
};

// Quick status filter by clicking cards
const filterByStatus = (status) => {
    if (selectedStatus.value === status) {
        selectedStatus.value = 'all'; // toggle back to all
    } else {
        selectedStatus.value = status;
    }
    applyFilters();
};

// Quick filter by Seksi
const filterBySeksi = (seksiName) => {
    if (selectedSeksi.value === seksiName) {
        selectedSeksi.value = 'all';
    } else {
        selectedSeksi.value = seksiName;
    }
    applyFilters();
};

// Quick filter by Seksi & Status simultaneously
const filterBySeksiAndStatus = (seksiName, status) => {
    selectedSeksi.value = seksiName;
    selectedStatus.value = status;
    applyFilters();
};

// Quick month filter by clicking bar chart
const filterByMonth = (monthIndex) => {
    if (selectedMonth.value === String(monthIndex)) {
        selectedMonth.value = 'all';
    } else {
        selectedMonth.value = String(monthIndex);
    }
    applyFilters();
};

// Quick filter by Category & optional Seksi
const filterByCategory = (categoryName, seksiName = null) => {
    if (selectedCategory.value === categoryName) {
        selectedCategory.value = 'all';
    } else {
        selectedCategory.value = categoryName;
    }
    if (seksiName && isKasudin.value) {
        selectedSeksi.value = seksiName;
    }
    applyFilters();
    const tableEl = document.getElementById('work-queue-table');
    if (tableEl) {
        tableEl.scrollIntoView({ behavior: 'smooth' });
    }
};

// Reset all filters
const resetAllFilters = () => {
    selectedYear.value = new Date().getFullYear();
    selectedMonth.value = 'all';
    selectedStatus.value = 'all';
    selectedSeksi.value = 'all';
    selectedUserId.value = '';
    selectedCategory.value = 'all';
    searchQuery.value = '';
    applyFilters();
};

// PJLP Diagram Batang scaling by Percentage (0 - 100%)
const persenDisetujui = computed(() => {
    const total = props.activityStats?.total || 0;
    if (total === 0) return 0;
    return Math.round(((props.activityStats?.disetujui || 0) / total) * 100);
});

const persenMenunggu = computed(() => {
    const total = props.activityStats?.total || 0;
    if (total === 0) return 0;
    return Math.round(((props.activityStats?.menunggu || 0) / total) * 100);
});

const persenDitolak = computed(() => {
    const total = props.activityStats?.total || 0;
    if (total === 0) return 0;
    return Math.round(((props.activityStats?.ditolak || 0) / total) * 100);
});

const maxPjlpMonthlyVolume = computed(() => {
    if (!props.pjlpMonthlyStats || props.pjlpMonthlyStats.length === 0) return 20;
    const maxVal = Math.max(...props.pjlpMonthlyStats.map((m) => Math.max(m.disetujui || 0, m.menunggu || 0, m.ditolak || 0)));
    return maxVal > 0 ? maxVal : 20;
});

// ==========================================
// QUICK VALIDATION ACTIONS (REALTIME)
// ==========================================
const quickValidateSingle = (activity, status, note = null) => {
    // Optimistic UI update
    const oldStatus = activity.status_validasi;
    activity.status_validasi = status;

    if (props.kpiStats) {
        if (oldStatus === 'Menunggu' && status === 'Diterima') {
            props.kpiStats.menunggu = Math.max(0, props.kpiStats.menunggu - 1);
            props.kpiStats.diterima += 1;
        } else if (oldStatus === 'Menunggu' && status === 'Ditolak') {
            props.kpiStats.menunggu = Math.max(0, props.kpiStats.menunggu - 1);
            props.kpiStats.ditolak += 1;
        }
    }

    router.post(
        route('activity.quick-validate', activity.id),
        { status, catatan: note },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                triggerToast(`Aktivitas berhasil diubah menjadi ${status}.`, 'success');
                if (showDetailModal.value) showDetailModal.value = false;
                if (showRejectModal.value) showRejectModal.value = false;
            },
            onError: () => {
                activity.status_validasi = oldStatus;
                triggerToast('Gagal memproses validasi aktivitas.', 'error');
            },
        }
    );
};

// Batch Validate Selected
const handleBatchValidate = (status) => {
    if (selectedIds.value.length === 0) return;

    isBatchProcessing.value = true;
    router.post(
        route('activity.validate-checkbox'),
        {
            activity_ids: selectedIds.value,
            status: status,
            catatan: status === 'Diterima' ? 'Validasi massal via Dashboard Kasi' : 'Ditolak via Dashboard Kasi',
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                triggerToast(`${selectedIds.value.length} aktivitas berhasil divalidasi (${status}).`, 'success');
                selectedIds.value = [];
                isBatchProcessing.value = false;
            },
            onError: () => {
                triggerToast('Gagal memproses validasi massal.', 'error');
                isBatchProcessing.value = false;
            },
        }
    );
};

// Select All Checkbox Handler (Hanya pilih aktivitas berstatus Menunggu)
const pendingActivities = computed(() => {
    return (props.activities?.data || []).filter((item) => (item.status_validasi || '').toLowerCase() === 'menunggu');
});

const isAllSelected = computed(() => {
    if (pendingActivities.value.length === 0) return false;
    return pendingActivities.value.every((item) => selectedIds.value.includes(item.id));
});

const isSelectAllIndeterminate = computed(() => {
    const selectedPendingCount = pendingActivities.value.filter((item) => selectedIds.value.includes(item.id)).length;
    return selectedPendingCount > 0 && selectedPendingCount < pendingActivities.value.length;
});

const selectAllActivitiesCheckboxRef = ref(null);
watch([isSelectAllIndeterminate, selectAllActivitiesCheckboxRef], ([val, el]) => {
    if (el) {
        el.indeterminate = Boolean(val);
    }
});

const toggleSelectAll = () => {
    if (isAllSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = pendingActivities.value.map((item) => item.id);
    }
};

// Open Modals
const openDetail = (act) => {
    selectedActivity.value = act;
    showDetailModal.value = true;
};

const openRejectPrompt = (act) => {
    selectedActivity.value = act;
    rejectionNote.value = '';
    rejectReasonPreset.value = '';
    showRejectModal.value = true;
};

const submitRejectWithReason = () => {
    if (!selectedActivity.value) return;
    const finalNote = rejectionNote.value || rejectReasonPreset.value || 'Catatan perbaikan verifikator';
    quickValidateSingle(selectedActivity.value, 'Ditolak', finalNote);
};

// Formatting helpers
const formatNumber = (num) => {
    if (num === null || num === undefined) return '0';
    return Number(num).toLocaleString('id-ID');
};

const formatDateIndo = (dateStr) => {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch {
        return dateStr;
    }
};

// Pagination helpers (<, 1, 2, 3, 4, ..., >)
const isPrevPaginationLink = (link, idx) => {
    return idx === 0 || String(link.label).includes('Previous') || String(link.label).includes('&laquo;');
};

const isNextPaginationLink = (link, idx, totalLinks) => {
    return idx === totalLinks - 1 || String(link.label).includes('Next') || String(link.label).includes('&raquo;');
};

const isEllipsisPaginationLink = (link) => {
    return String(link.label).trim() === '...' || String(link.label).includes('...');
};

// Realtime dynamic pagination navigation
const changePage = (pageNumber) => {
    if (!pageNumber || pageNumber < 1) return;
    if (props.activities && pageNumber > (props.activities.last_page || 1)) return;
    if (props.activities && pageNumber === props.activities.current_page) return;

    isRefreshing.value = true;
    router.get(
        route('dashboard'),
        {
            tahun: selectedYear.value,
            bulan: selectedMonth.value,
            status: selectedStatus.value,
            seksi_id: selectedSeksi.value !== 'all' ? selectedSeksiId.value : undefined,
            user_id: selectedUserId.value || undefined,
            kategori: selectedCategory.value !== 'all' ? selectedCategory.value : undefined,
            search: searchQuery.value || undefined,
            page: pageNumber,
        },
        {
            preserveState: true,
            preserveScroll: true,
            only: isSuperadmin.value
                ? ['superadminData', 'systemStatus']
                : (isPjlp.value
                    ? ['activityStats', 'pjlpMonthlyStats', 'attendanceStats', 'filters', 'currentMonthLabel', 'availableYears']
                    : ['activities', 'filters']),
            onFinish: () => {
                isRefreshing.value = false;
            },
        }
    );
};

const getInitials = (name) => {
    if (!name) return 'PJ';
    const parts = name.trim().split(' ').filter(Boolean);
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[1][0]).toUpperCase();
};

// Maximum bar volume for monthly chart height scaling
const maxMonthlyVolume = computed(() => {
    if (!props.monthlyStats || props.monthlyStats.length === 0) return 1000;
    const maxVal = Math.max(...props.monthlyStats.map((m) => m.total || 0));
    return maxVal > 0 ? maxVal : 1000;
});

// Month Names map
const monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

// Seksi Theme colors & styling for Category Trends
const getSeksiTheme = (seksiName) => {
    const s = (seksiName || '').toLowerCase();
    if (s.includes('astik')) {
        return {
            name: 'ASTIK',
            badgeBg: 'bg-violet-50 dark:bg-violet-950/40 text-violet-700 dark:text-violet-300 border-violet-200 dark:border-violet-800',
            heroBg: 'bg-gradient-to-br from-violet-500/10 via-purple-500/5 to-transparent border-violet-200/80 dark:border-violet-800/60',
            pctText: 'text-violet-700 dark:text-violet-300',
            barBg: 'bg-violet-600 dark:bg-violet-500',
            ringColor: 'ring-violet-400',
            accentBg: 'bg-violet-100 dark:bg-violet-900/50 text-violet-800 dark:text-violet-200',
        };
    }
    if (s.includes('kip')) {
        return {
            name: 'KIP',
            badgeBg: 'bg-teal-50 dark:bg-teal-950/40 text-teal-700 dark:text-teal-300 border-teal-200 dark:border-teal-800',
            heroBg: 'bg-gradient-to-br from-teal-500/10 via-emerald-500/5 to-transparent border-teal-200/80 dark:border-teal-800/60',
            pctText: 'text-teal-700 dark:text-teal-300',
            barBg: 'bg-teal-600 dark:bg-teal-500',
            ringColor: 'ring-teal-400',
            accentBg: 'bg-teal-100 dark:bg-teal-900/50 text-teal-800 dark:text-teal-200',
        };
    }
    if (s.includes('id') || s.includes('infrastruktur')) {
        return {
            name: 'ID',
            badgeBg: 'bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800',
            heroBg: 'bg-gradient-to-br from-sky-500/10 via-blue-500/5 to-transparent border-sky-200/80 dark:border-sky-800/60',
            pctText: 'text-sky-700 dark:text-sky-300',
            barBg: 'bg-sky-600 dark:bg-sky-500',
            ringColor: 'ring-sky-400',
            accentBg: 'bg-sky-100 dark:bg-sky-900/50 text-sky-800 dark:text-sky-200',
        };
    }
    return {
        name: 'Umum',
        badgeBg: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700',
        heroBg: 'bg-gradient-to-br from-slate-500/10 via-slate-500/5 to-transparent border-slate-200 dark:border-slate-800',
        pctText: 'text-slate-800 dark:text-slate-200',
        barBg: 'bg-slate-700 dark:bg-slate-400',
        ringColor: 'ring-slate-400',
        accentBg: 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300',
    };
};

// Period Label for Analytics Subtitles
const currentPeriodLabel = computed(() => {
    if (selectedMonth.value === 'all') {
        return `Tahun ${selectedYear.value}`;
    }
    const mNum = Number(selectedMonth.value);
    const mName = monthNames[mNum - 1] || `Bulan ${selectedMonth.value}`;
    return `${mName} ${selectedYear.value}`;
});

// Category Bar Colors (Card 1)
const categoryBarColors = [
    '#3b82f6', // Blue
    '#0d9488', // Teal
    '#8b5cf6', // Purple
    '#ec4899', // Pink
    '#f43f5e', // Rose
    '#f59e0b', // Amber
    '#06b6d4', // Cyan
    '#10b981', // Emerald
    '#6366f1', // Indigo
    '#84cc16', // Lime
];
const getCategoryBarColor = (index) => categoryBarColors[index % categoryBarColors.length];

// Area / Line Chart Geometry (Tren Aktivitas - Full Width)
const chartWidth = 1000;
const chartHeight = 190;
const chartPaddingLeft = 55;
const chartPaddingRight = 35;
const chartPaddingTop = 32;

const peakMonth = computed(() => {
    const stats = props.monthlyStats || [];
    if (stats.length === 0) return null;
    let max = stats[0];
    for (const m of stats) {
        if ((m.total || 0) > (max.total || 0)) {
            max = m;
        }
    }
    return (max && max.total > 0) ? max : null;
});

const yearlyTotal = computed(() => {
    const stats = props.monthlyStats || [];
    return stats.reduce((acc, m) => acc + (m.total || 0), 0);
});

const hoveredMonth = ref(null);

const maxChartVolume = computed(() => {
    if (!props.monthlyStats || props.monthlyStats.length === 0) return 1500;
    const maxVal = Math.max(...props.monthlyStats.map((m) => m.total || 0));
    if (maxVal <= 0) return 1500;
    const ceil = Math.ceil(maxVal / 250) * 250;
    return Math.max(1000, ceil);
});

const chartYAxisLabels = computed(() => {
    const max = maxChartVolume.value;
    return [
        { label: formatNumber(max), y: chartPaddingTop },
        { label: formatNumber(Math.round(max * 0.75)), y: chartPaddingTop + (chartHeight * 0.25) },
        { label: formatNumber(Math.round(max * 0.5)), y: chartPaddingTop + (chartHeight * 0.5) },
        { label: formatNumber(Math.round(max * 0.25)), y: chartPaddingTop + (chartHeight * 0.75) },
        { label: '0', y: chartPaddingTop + chartHeight },
    ];
});

const monthlyChartPoints = computed(() => {
    const stats = props.monthlyStats || [];
    if (stats.length === 0) return [];
    const max = maxChartVolume.value;
    const usableWidth = chartWidth - chartPaddingLeft - chartPaddingRight;
    const stepX = usableWidth / Math.max(1, stats.length - 1);

    return stats.map((m, idx) => {
        const x = chartPaddingLeft + (idx * stepX);
        const ratio = Math.max(0, Math.min(1, (m.total || 0) / max));
        const y = chartPaddingTop + chartHeight - (ratio * chartHeight);
        return {
            bulan: m.bulan,
            label: m.label,
            nama: m.nama,
            total: m.total || 0,
            x: Math.round(x * 10) / 10,
            y: Math.round(y * 10) / 10,
        };
    });
});

const chartLinePath = computed(() => {
    const pts = monthlyChartPoints.value;
    if (pts.length === 0) return '';
    return pts.reduce((acc, pt, idx) => {
        return idx === 0 ? `M ${pt.x} ${pt.y}` : `${acc} L ${pt.x} ${pt.y}`;
    }, '');
});

const chartAreaPath = computed(() => {
    const pts = monthlyChartPoints.value;
    if (pts.length === 0) return '';
    const baseY = chartPaddingTop + chartHeight;
    const firstX = pts[0].x;
    const lastX = pts[pts.length - 1].x;
    const lineD = pts.reduce((acc, pt, idx) => {
        return idx === 0 ? `M ${pt.x} ${pt.y}` : `${acc} L ${pt.x} ${pt.y}`;
    }, '');
    return `${lineD} L ${lastX} ${baseY} L ${firstX} ${baseY} Z`;
});

// Donut Segments (Card 3)
const donutSegments = computed(() => {
    const val = props.validationStats || { total: 0, disetujui: 0, ditolak: 0, menunggu: 0, lainnya: 0 };
    const total = val.total || 0;
    const C = 282.743; // 2 * PI * 45
    if (total === 0) {
        return [];
    }

    const segments = [
        { name: 'Diterima', count: val.disetujui || 0, color: '#10b981' },
        { name: 'Ditolak', count: val.ditolak || 0, color: '#ef4444' },
        { name: 'Menunggu', count: val.menunggu || 0, color: '#f59e0b' },
        { name: 'Lainnya', count: val.lainnya || 0, color: '#cbd5e1' },
    ];

    let currentOffset = 0;
    return segments.map((seg) => {
        const length = (seg.count / total) * C;
        const res = {
            name: seg.name,
            dashArray: `${length} ${C}`,
            dashOffset: -currentOffset,
            color: seg.color,
        };
        currentOffset += length;
        return res;
    });
});

// ==========================================
// SUPERADMIN TATA KELOLA SPBE: STATE & FILTERS
// ==========================================
const superadminTab = ref('satker'); // 'satker' | 'pegawai' | 'telemetri'
const superadminSeksiSearch = ref('');
const superadminUserSearch = ref('');
const superadminRoleFilter = ref('all');

const filteredSuperadminSeksi = computed(() => {
    const list = props.superadminData?.seksiOverview || [];
    if (!superadminSeksiSearch.value.trim()) return list;
    const q = superadminSeksiSearch.value.toLowerCase().trim();
    return list.filter((s) =>
        (s.nama && s.nama.toLowerCase().includes(q)) ||
        (s.kode && s.kode.toLowerCase().includes(q)) ||
        (s.nama_kasi && s.nama_kasi.toLowerCase().includes(q))
    );
});

const filteredSuperadminUsers = computed(() => {
    const list = props.superadminData?.recentUsers || [];
    return list.filter((u) => {
        const matchesRole = superadminRoleFilter.value === 'all' || u.role === superadminRoleFilter.value;
        if (!matchesRole) return false;
        if (!superadminUserSearch.value.trim()) return true;
        const q = superadminUserSearch.value.toLowerCase().trim();
        return (
            (u.nama_lengkap && u.nama_lengkap.toLowerCase().includes(q)) ||
            (u.nik && u.nik.toLowerCase().includes(q)) ||
            (u.pin && String(u.pin).toLowerCase().includes(q)) ||
            (u.username && u.username.toLowerCase().includes(q)) ||
            (u.seksi && u.seksi.toLowerCase().includes(q)) ||
            (u.posisi_pekerjaan && u.posisi_pekerjaan.toLowerCase().includes(q))
        );
    });
});
</script>

<template>
    <Head :title="`Dashboard Kinerja ${selectedYear}`" />

    <AuthenticatedLayout>
        <!-- ============================================================== -->
        <!-- FLOATING REALTIME TOAST -->
        <!-- ============================================================== -->
        <transition
            enter-active-class="transform ease-out duration-300 transition"
            enter-from-class="translate-y-2 opacity-0 sm:translate-y-0 sm:translate-x-2"
            enter-to-class="translate-y-0 opacity-100 sm:translate-x-0"
            leave-active-class="transition ease-in duration-100"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0">
            <div v-if="showToast" class="fixed bottom-5 right-5 z-50 flex items-center gap-3 px-4 py-3 rounded-xl shadow-2xl text-white font-medium text-xs sm:text-sm border"
                :class="toastType === 'success' ? 'bg-emerald-600 border-emerald-500' : 'bg-rose-600 border-rose-500'">
                <svg class="w-5 h-5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                <span>{{ toastMessage }}</span>
            </div>
        </transition>

        <!-- ============================================================== -->
        <!-- VIEW 1: SUPERADMIN (STANDAR TATA KELOLA SPBE & KEPEGAWAIAN) -->
        <!-- ============================================================== -->
        <div v-if="isSuperadmin" class="space-y-6 max-w-[1600px] mx-auto text-slate-800">
            <!-- 1. EXECUTIVE CONTEXT HEADER -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 pb-1">
                <div class="min-w-0">
                    <div class="flex items-center gap-3 flex-wrap">
                        <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">
                            Dashboard Eksekutif Superadmin
                        </h1>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            SPBE Terverifikasi
                        </span>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        Pusat Pengawasan Tata Kelola Kinerja & Kepegawaian PJLP • Suku Dinas Komunikasi, Informatika dan Statistik Kota Adm. Jakarta Utara
                    </p>
                </div>

                <!-- Primary Action Controls: Responsive Stack on Mobile -->
                <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap w-full sm:w-auto">
                    <Link :href="route('users.index')"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl text-xs font-semibold bg-slate-900 hover:bg-slate-800 text-white shadow-xs border border-transparent whitespace-nowrap transition active:scale-95">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Kelola Akun Pegawai</span>
                    </Link>
                    <Link :href="route('seksi.index')"
                        class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl text-xs font-semibold bg-white hover:bg-slate-50 text-slate-700 border border-slate-300 shadow-xs whitespace-nowrap transition active:scale-95">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                        <span>Master Data Seksi</span>
                    </Link>
                </div>
            </div>

            <!-- 2. EXECUTIVE KPI PANELS (4 PURPOSE-BUILT METRIC SURFACES) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3.5 sm:gap-4">
                <!-- Panel 1: TOTAL PENGGUNA TERDAFTAR -->
                <div class="bg-white rounded-xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between hover:border-slate-300 hover:shadow-sm transition">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Akun Pengguna</span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                                {{ superadminData?.userBreakdown?.active || 0 }} Aktif
                            </span>
                        </div>
                        <div class="mt-3 flex items-baseline gap-2">
                            <span class="text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ superadminData?.userBreakdown?.total || 0 }}
                            </span>
                            <span class="text-xs text-slate-500">Akun Terdaftar</span>
                        </div>
                        
                        <!-- Seksi Breakdown inline tag list -->
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                            <div class="flex items-center gap-1.5 flex-wrap text-[11px]">
                                <span><strong class="text-slate-900 font-mono">{{ superadminData?.userBreakdown?.id || 0 }}</strong> ID</span>
                                <span class="text-slate-300">•</span>
                                <span><strong class="text-slate-900 font-mono">{{ superadminData?.userBreakdown?.astik || 0 }}</strong> Astik</span>
                                <span class="text-slate-300">•</span>
                                <span><strong class="text-slate-900 font-mono">{{ superadminData?.userBreakdown?.kip || 0 }}</strong> KIP</span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-500">Non-Aktif: <strong class="text-slate-700 font-mono">{{ (superadminData?.userBreakdown?.total || 0) - (superadminData?.userBreakdown?.active || 0) }}</strong></span>
                        <Link :href="route('users.index')" class="font-medium text-slate-600 hover:text-slate-900 transition flex items-center gap-1">
                            <span>Kelola Pengguna</span>
                            <span aria-hidden="true">→</span>
                        </Link>
                    </div>
                </div>

                <!-- Panel 2: PRESENSI HARIAN PJLP -->
                <div class="bg-white rounded-xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between hover:border-slate-300 hover:shadow-sm transition">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Presensi PJLP Hari Ini</span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200 font-mono">
                                {{ superadminData?.todayPresence?.total_pjlp > 0 ? Math.round(((superadminData?.todayPresence?.wfo + superadminData?.todayPresence?.dl) / superadminData?.todayPresence?.total_pjlp) * 100) : 0 }}% Kehadiran
                            </span>
                        </div>
                        <div class="mt-3 flex items-baseline gap-2">
                            <span class="text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ (superadminData?.todayPresence?.wfo || 0) + (superadminData?.todayPresence?.dl || 0) }}
                            </span>
                            <span class="text-xs text-slate-500">/ {{ superadminData?.todayPresence?.total_pjlp || 0 }} Pegawai Hadir</span>
                        </div>

                        <!-- Progress indicator line -->
                        <div class="w-full bg-slate-100 rounded-full h-1.5 mt-2 overflow-hidden">
                            <div class="bg-slate-800 h-1.5 rounded-full transition-all duration-500"
                                :style="{ width: `${superadminData?.todayPresence?.total_pjlp > 0 ? Math.min(100, Math.round(((superadminData?.todayPresence?.wfo + superadminData?.todayPresence?.dl) / superadminData?.todayPresence?.total_pjlp) * 100)) : 0}%` }">
                            </div>
                        </div>

                        <!-- Attendance breakdown with semantic dots -->
                        <div class="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                            <div class="flex items-center gap-1.5 text-[11px] text-slate-500 flex-wrap">
                                <span class="flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> WFO: <strong class="text-slate-800 font-mono">{{ superadminData?.todayPresence?.wfo || 0 }}</strong></span>
                                <span class="text-slate-300">•</span>
                                <span class="flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span> DL: <strong class="text-slate-800 font-mono">{{ superadminData?.todayPresence?.dl || 0 }}</strong></span>
                                <span class="text-slate-300">•</span>
                                <span class="flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Sakit: <strong class="text-slate-800 font-mono">{{ superadminData?.todayPresence?.sakit_cuti || 0 }}</strong></span>
                                <span class="text-slate-300">•</span>
                                <span class="flex items-center gap-1"><span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Belum: <strong class="text-slate-800 font-mono">{{ superadminData?.todayPresence?.belum_hadir || 0 }}</strong></span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-500 font-mono text-[11px]">Log Terhubung</span>
                        <Link :href="route('attendance.index')" class="font-medium text-slate-600 hover:text-slate-900 transition flex items-center gap-1">
                            <span>Monitoring Presensi</span>
                            <span aria-hidden="true">→</span>
                        </Link>
                    </div>
                </div>

                <!-- Panel 3: STRUKTUR UNIT KERJA -->
                <div class="bg-white rounded-xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between hover:border-slate-300 hover:shadow-sm transition">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Struktur Unit Kerja</span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                                Sudin Kominfotik
                            </span>
                        </div>
                        <div class="mt-3 flex items-baseline gap-2">
                            <span class="text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ superadminData?.seksiOverview?.length || 0 }}
                            </span>
                            <span class="text-xs text-slate-500">Satker / Seksi Aktif</span>
                        </div>
                        
                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                            <span>Total Personel: <strong class="text-slate-800 font-mono">{{ superadminData?.todayPresence?.total_pjlp || 0 }}</strong> Orang</span>
                            <span class="text-slate-700 font-medium">100% Terintegrasi</span>
                        </div>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-500 text-[11px]">Hierarki Formasi KAK</span>
                        <Link :href="route('seksi.index')" class="font-medium text-slate-600 hover:text-slate-900 transition flex items-center gap-1">
                            <span>Master Satker</span>
                            <span aria-hidden="true">→</span>
                        </Link>
                    </div>
                </div>

                <!-- Panel 4: LAPORAN KINERJA BULANAN -->
                <div class="bg-white rounded-xl p-5 border border-slate-200 shadow-xs flex flex-col justify-between hover:border-slate-300 hover:shadow-sm transition">
                    <div>
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Laporan Aktivitas Bulanan</span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-slate-100 text-slate-700 border border-slate-200 font-mono inline-flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                {{ superadminData?.activityStats?.menunggu || 0 }} Menunggu
                            </span>
                        </div>
                        <div class="mt-3 flex items-baseline gap-2">
                            <span class="text-3xl font-extrabold text-slate-900 font-mono tracking-tight">
                                {{ superadminData?.activityStats?.total_month || 0 }}
                            </span>
                            <span class="text-xs text-slate-500">Laporan Bulan Berjalan</span>
                        </div>

                        <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                            <div class="flex items-center gap-2">
                                <span class="text-slate-700 font-medium"><strong class="font-mono text-slate-900">{{ superadminData?.activityStats?.disetujui || 0 }}</strong> Diterima</span>
                                <span class="text-slate-300">•</span>
                                <span class="text-slate-700 font-medium"><strong class="font-mono text-slate-900">{{ superadminData?.activityStats?.ditolak || 0 }}</strong> Ditolak</span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs">
                        <span class="text-slate-500 text-[11px]">Total: <strong class="font-mono text-slate-700">{{ formatNumber(superadminData?.activityStats?.total_all_time || 0) }}</strong> entri</span>
                        <Link :href="route('activity.index')" class="font-medium text-slate-600 hover:text-slate-900 transition flex items-center gap-1">
                            <span>Audit Pelaporan</span>
                            <span aria-hidden="true">→</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- 3. MAIN ENTERPRISE GOVERNANCE WORKSPACE (SEGMENTED TABS & DATA TABLES) -->
            <div class="bg-white rounded-xl border border-slate-200 shadow-xs overflow-hidden">
                <!-- Segmented Control Navigation Bar -->
                <div class="border-b border-slate-200 px-4 sm:px-6 py-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3 bg-slate-50/70">
                    <!-- Segmented Pill Buttons -->
                    <div class="inline-flex p-1 rounded-lg bg-slate-200/80 border border-slate-300/70 self-start">
                        <button type="button" @click="superadminTab = 'satker'"
                            class="px-3.5 py-1.5 rounded-md text-xs font-semibold transition-all flex items-center gap-2"
                            :class="superadminTab === 'satker'
                                ? 'bg-white text-slate-900 shadow-xs border border-slate-200'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-white/50'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                            <span>Struktur Satker & Kehadiran</span>
                            <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                {{ superadminData?.seksiOverview?.length || 0 }}
                            </span>
                        </button>

                        <button type="button" @click="superadminTab = 'pegawai'"
                            class="px-3.5 py-1.5 rounded-md text-xs font-semibold transition-all flex items-center gap-2"
                            :class="superadminTab === 'pegawai'
                                ? 'bg-white text-slate-900 shadow-xs border border-slate-200'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-white/50'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
                            <span>Direktori Akun & Hak Akses</span>
                            <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                {{ superadminData?.userBreakdown?.total || 0 }}
                            </span>
                        </button>

                        <button type="button" @click="superadminTab = 'telemetri'"
                            class="px-3.5 py-1.5 rounded-md text-xs font-semibold transition-all flex items-center gap-2"
                            :class="superadminTab === 'telemetri'
                                ? 'bg-white text-slate-900 shadow-xs border border-slate-200'
                                : 'text-slate-600 hover:text-slate-900 hover:bg-white/50'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                            <span>Telemetri Server SPBE</span>
                        </button>
                    </div>

                    <!-- Right Metadata Tag -->
                    <div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                        <span>Standar SPBE Pemprov DKI Jakarta • TA 2026</span>
                    </div>
                </div>

                <!-- TAB 1: STRUKTUR SATKER & PRESENSI KEHADIRAN -->
                <div v-show="superadminTab === 'satker'" class="p-4 sm:p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 tracking-tight">
                                Rekapitulasi Struktur Seksi & Tingkat Kehadiran Personel
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Pemantauan kuota formasi pegawai PJLP dan kehadiran harian per satuan kerja di lingkungan Sudin Kominfotik.
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <div class="relative w-full sm:w-64">
                                <input v-model="superadminSeksiSearch" type="text" placeholder="Cari seksi atau kode..."
                                    class="w-full pl-9 pr-3 py-1.5 rounded-lg text-xs border border-slate-300 bg-white text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-slate-500 focus:border-slate-500" />
                                <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                            </div>
                            <Link :href="route('seksi.index')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 hover:bg-slate-800 text-white border border-transparent shadow-xs transition whitespace-nowrap">
                                <span>Master Seksi</span>
                            </Link>
                        </div>
                    </div>

                    <div class="hidden md:block border border-slate-200 rounded-lg overflow-x-auto bg-white">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider text-[11px] border-b border-slate-200">
                                <tr>
                                    <th class="py-3 px-4 w-12 text-center">No</th>
                                    <th class="py-3 px-4 w-28">Kode Seksi</th>
                                    <th class="py-3 px-4">Satuan Kerja / Seksi</th>
                                    <th class="py-3 px-4">Kepala Seksi / Pengawas</th>
                                    <th class="py-3 px-4 text-center w-28">Alokasi PJLP</th>
                                    <th class="py-3 px-4 text-center w-32">Hadir Hari Ini</th>
                                    <th class="py-3 px-4 w-44">Tingkat Kehadiran</th>
                                    <th class="py-3 px-4 text-center w-24">Status</th>
                                    <th class="py-3 px-4 text-center w-28">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr v-for="(seksi, idx) in filteredSuperadminSeksi" :key="seksi.id" class="hover:bg-slate-50/80 transition">
                                    <td class="py-3 px-4 text-center font-mono text-slate-400">{{ idx + 1 }}</td>
                                    <td class="py-3 px-4">
                                        <span class="px-2 py-0.5 rounded font-mono text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ seksi.kode }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-semibold text-slate-900">{{ seksi.nama }}</div>
                                        <div class="text-[11px] text-slate-500 line-clamp-1">{{ seksi.deskripsi || 'Seksi operasional Sudin Kominfotik JU' }}</div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-medium text-slate-900">{{ seksi.nama_kasi }}</div>
                                        <div class="text-[10px] text-slate-400">Pejabat Pengawas</div>
                                    </td>
                                    <td class="py-3 px-4 text-center font-mono font-semibold text-slate-900">
                                        {{ seksi.total_pjlp }} Pegawai
                                    </td>
                                    <td class="py-3 px-4 text-center font-mono font-semibold"
                                        :class="seksi.hadir_hari_ini > 0 ? 'text-slate-900' : 'text-slate-400'">
                                        {{ seksi.hadir_hari_ini }} Hadir
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="flex items-center gap-2.5">
                                            <div class="flex-1 bg-slate-100 h-1.5 rounded-full overflow-hidden">
                                                <div class="bg-slate-700 h-1.5 rounded-full transition-all duration-300"
                                                    :style="{ width: `${seksi.total_pjlp > 0 ? Math.min(100, Math.round((seksi.hadir_hari_ini / seksi.total_pjlp) * 100)) : 0}%` }">
                                                </div>
                                            </div>
                                            <span class="font-mono text-[11px] font-semibold text-slate-600 w-9 text-right">
                                                {{ seksi.total_pjlp > 0 ? Math.round((seksi.hadir_hari_ini / seksi.total_pjlp) * 100) : 0 }}%
                                            </span>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            Aktif
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <Link :href="route('seksi.index')"
                                            class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-medium border border-slate-200 shadow-2xs transition">
                                            Detail
                                        </Link>
                                    </td>
                                </tr>
                                <tr v-if="filteredSuperadminSeksi.length === 0">
                                    <td colspan="9" class="py-8 text-center text-slate-400 text-xs">
                                        Tidak ada data seksi yang sesuai dengan pencarian "{{ superadminSeksiSearch }}".
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile Adaptive Cards Feed for Seksi Monitoring -->
                    <div class="block md:hidden space-y-3 pt-1">
                        <div v-if="filteredSuperadminSeksi.length === 0" class="py-8 text-center text-slate-400 text-xs bg-white rounded-xl border border-slate-200 p-4">
                            Tidak ada data seksi yang sesuai dengan pencarian "{{ superadminSeksiSearch }}".
                        </div>

                        <div v-for="(seksi, idx) in filteredSuperadminSeksi" :key="'mob-seksi-' + seksi.id"
                            class="p-4 rounded-2xl border border-slate-200 bg-white shadow-2xs space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="px-2 py-0.5 rounded font-mono text-[10px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                                            {{ seksi.kode }}
                                        </span>
                                        <span class="font-bold text-xs text-slate-900">{{ seksi.nama }}</span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-1">
                                        Pengawas: <strong>{{ seksi.nama_kasi }}</strong>
                                    </div>
                                </div>
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/80 flex-shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    Aktif
                                </span>
                            </div>

                            <!-- Progress & Kehadiran Bar -->
                            <div class="space-y-1.5 pt-1">
                                <div class="flex items-center justify-between text-xs">
                                    <span class="text-slate-500 text-[11px]">Kehadiran Hari Ini:</span>
                                    <span class="font-bold font-mono text-slate-900">
                                        {{ seksi.hadir_hari_ini }} / {{ seksi.total_pjlp }} Pegawai ({{ seksi.total_pjlp > 0 ? Math.round((seksi.hadir_hari_ini / seksi.total_pjlp) * 100) : 0 }}%)
                                    </span>
                                </div>
                                <div class="bg-slate-100 h-2 rounded-full overflow-hidden">
                                    <div class="bg-emerald-600 h-2 rounded-full transition-all duration-300"
                                        :style="{ width: `${seksi.total_pjlp > 0 ? Math.min(100, Math.round((seksi.hadir_hari_ini / seksi.total_pjlp) * 100)) : 0}%` }">
                                    </div>
                                </div>
                            </div>

                            <div class="pt-2 border-t border-slate-100 flex justify-end">
                                <Link :href="route('seksi.index')"
                                    class="w-full py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold flex items-center justify-center gap-1.5 transition active:scale-95">
                                    <span>Kelola Seksi & Formasi</span>
                                    <span>→</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 2: DIREKTORI AKUN & HAK AKSES SPBE -->
                <div v-show="superadminTab === 'pegawai'" class="p-4 sm:p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900 tracking-tight">
                                Direktori Akun & Hak Akses Pengguna Terdaftar
                            </h3>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Verifikasi identitas pegawai, NIK, PIN absensi fingerprint, satuan kerja, dan peran hak akses dalam sistem.
                            </p>
                        </div>
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <select v-model="superadminRoleFilter" class="px-3 py-1.5 rounded-lg text-xs border border-slate-300 bg-white text-slate-900 focus:outline-none focus:ring-1 focus:ring-slate-500">
                                <option value="all">Semua Peran</option>
                                <option value="Superadmin">Superadmin</option>
                                <option value="Kasudin">Kasudin</option>
                                <option value="Kasi">Kasi</option>
                                <option value="PJLP">PJLP</option>
                            </select>
                            <div class="relative w-full sm:w-60">
                                <input v-model="superadminUserSearch" type="text" placeholder="Cari nama, NIK, PIN, seksi..."
                                    class="w-full pl-9 pr-3 py-1.5 rounded-lg text-xs border border-slate-300 bg-white text-slate-900 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-slate-500 focus:border-slate-500" />
                                <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" /></svg>
                            </div>
                            <Link :href="route('users.index')" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-900 hover:bg-slate-800 text-white border border-transparent shadow-xs transition whitespace-nowrap">
                                <span>Buka Seluruh Akun ({{ superadminData?.userBreakdown?.total || 0 }})</span>
                            </Link>
                        </div>
                    </div>

                    <div class="hidden md:block border border-slate-200 rounded-lg overflow-x-auto bg-white">
                        <table class="w-full text-left text-xs border-collapse">
                            <thead class="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider text-[11px] border-b border-slate-200">
                                <tr>
                                    <th class="py-3 px-4 w-12 text-center">No</th>
                                    <th class="py-3 px-4">Identitas Pegawai</th>
                                    <th class="py-3 px-4 w-32">PIN / Fingerprint</th>
                                    <th class="py-3 px-4">Unit Kerja / Seksi</th>
                                    <th class="py-3 px-4">Formasi Tugas KAK</th>
                                    <th class="py-3 px-4 text-center w-28">Hak Akses</th>
                                    <th class="py-3 px-4 text-center w-24">Status</th>
                                    <th class="py-3 px-4 text-center w-24">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                <tr v-for="(user, idx) in filteredSuperadminUsers" :key="user.id" class="hover:bg-slate-50/80 transition">
                                    <td class="py-3 px-4 text-center font-mono text-slate-400">{{ idx + 1 }}</td>
                                    <td class="py-3 px-4">
                                        <div class="flex items-center gap-3">
                                            <div class="w-8 h-8 rounded-full bg-slate-100 text-slate-700 border border-slate-200 flex items-center justify-center font-semibold text-xs uppercase flex-shrink-0">
                                                {{ getInitials(user.nama_lengkap) }}
                                            </div>
                                            <div>
                                                <div class="font-semibold text-slate-900">{{ user.nama_lengkap }}</div>
                                                <div class="text-[11px] text-slate-500 font-mono">
                                                    NIK: {{ user.nik || '-' }} • ID: {{ user.username }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4 font-mono text-slate-800">
                                        <span v-if="user.pin" class="px-2 py-0.5 rounded bg-slate-100 border border-slate-200 font-semibold text-[11px]">
                                            {{ user.pin }}
                                        </span>
                                        <span v-else class="text-slate-400 italic text-[11px]">Tidak Ada</span>
                                    </td>
                                    <td class="py-3 px-4 font-medium text-slate-800">
                                        {{ user.seksi || 'Subbag Tata Usaha' }}
                                    </td>
                                    <td class="py-3 px-4 text-slate-600">
                                        {{ user.posisi_pekerjaan || 'Staf / Administrator' }}
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <span class="px-2.5 py-0.5 rounded text-[10px] font-mono tracking-wide uppercase"
                                            :class="user.role === 'Superadmin'
                                                ? 'bg-slate-900 text-white font-bold'
                                                : 'bg-slate-100 text-slate-800 border border-slate-200 font-medium'">
                                            {{ user.role }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                                            <span class="w-1.5 h-1.5 rounded-full" :class="user.status_user === 'Aktif' ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                                            {{ user.status_user }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-center">
                                        <Link :href="route('users.index')"
                                            class="inline-flex items-center px-2.5 py-1 rounded-lg bg-white hover:bg-slate-50 text-slate-700 text-[11px] font-medium border border-slate-200 shadow-2xs transition">
                                            Kelola
                                        </Link>
                                    </td>
                                </tr>
                                <tr v-if="filteredSuperadminUsers.length === 0">
                                    <td colspan="8" class="py-8 text-center text-slate-400 text-xs">
                                        Tidak ada akun pegawai yang sesuai dengan parameter filter.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Mobile Adaptive Cards Feed for User Directory -->
                    <div class="block md:hidden space-y-3 pt-1">
                        <div v-if="filteredSuperadminUsers.length === 0" class="py-8 text-center text-slate-400 text-xs bg-white rounded-xl border border-slate-200 p-4">
                            Tidak ada akun pegawai yang sesuai dengan parameter filter.
                        </div>

                        <div v-for="(user, idx) in filteredSuperadminUsers" :key="'mob-sa-user-' + user.id"
                            class="p-4 rounded-2xl border border-slate-200 bg-white shadow-2xs space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-9 h-9 rounded-full bg-slate-100 text-slate-700 border border-slate-200 flex items-center justify-center font-semibold text-xs uppercase flex-shrink-0">
                                        {{ getInitials(user.nama_lengkap) }}
                                    </div>
                                    <div class="min-w-0">
                                        <div class="font-bold text-xs text-slate-900 truncate">{{ user.nama_lengkap }}</div>
                                        <div class="text-[11px] text-slate-500 font-mono mt-0.5 truncate">
                                            ID: {{ user.username }}
                                        </div>
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono tracking-wide uppercase font-bold"
                                    :class="user.role === 'Superadmin'
                                        ? 'bg-slate-900 text-white'
                                        : 'bg-slate-100 text-slate-800 border border-slate-200'">
                                    {{ user.role }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 text-xs pt-1">
                                <div class="p-2 rounded-xl bg-slate-50 border border-slate-100">
                                    <div class="text-[10px] text-slate-400 uppercase font-bold">Unit Kerja</div>
                                    <div class="font-semibold text-slate-800 truncate mt-0.5">{{ user.seksi || 'Subbag TU' }}</div>
                                </div>
                                <div class="p-2 rounded-xl bg-slate-50 border border-slate-100">
                                    <div class="text-[10px] text-slate-400 uppercase font-bold">PIN Absensi</div>
                                    <div class="font-mono font-bold text-slate-800 truncate mt-0.5">{{ user.pin || '-' }}</div>
                                </div>
                            </div>

                            <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200/80">
                                    <span class="w-1.5 h-1.5 rounded-full" :class="user.status_user === 'Aktif' ? 'bg-emerald-500' : 'bg-slate-400'"></span>
                                    {{ user.status_user }}
                                </span>

                                <Link :href="route('users.index')"
                                    class="py-1.5 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-semibold flex items-center gap-1 transition active:scale-95">
                                    <span>Kelola Akun</span>
                                    <span>→</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: TELEMETRI SPBE & AUDIT TRAIL -->
                <div v-show="superadminTab === 'telemetri'" class="p-4 sm:p-6">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                        <!-- Left: Server & Platform Specification (5 cols) -->
                        <div class="lg:col-span-5 space-y-4">
                            <div class="border border-slate-200 rounded-xl p-5 bg-slate-50/60 shadow-2xs">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800 pb-3 border-b border-slate-200 flex items-center justify-between">
                                    <span>Spesifikasi Server & SPBE</span>
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                </h4>
                                <div class="space-y-2.5 mt-3 text-xs">
                                    <div class="flex justify-between py-1 border-b border-slate-200/70">
                                        <span class="text-slate-500">Nama Sistem:</span>
                                        <span class="font-semibold text-slate-900">e-Kinerja PJLP Jakarta Utara</span>
                                    </div>
                                    <div class="flex justify-between py-1 border-b border-slate-200/70">
                                        <span class="text-slate-500">Penyelenggara:</span>
                                        <span class="font-semibold text-slate-900 text-right">Sudin Kominfotik Adm. Jakut</span>
                                    </div>
                                    <div class="flex justify-between py-1 border-b border-slate-200/70">
                                        <span class="text-slate-500">Framework Core:</span>
                                        <span class="font-mono font-semibold text-slate-900">Laravel {{ superadminData?.systemInfo?.laravel_version }}</span>
                                    </div>
                                    <div class="flex justify-between py-1 border-b border-slate-200/70">
                                        <span class="text-slate-500">PHP Runtime:</span>
                                        <span class="font-mono font-semibold text-slate-900">v{{ superadminData?.systemInfo?.php_version }}</span>
                                    </div>
                                    <div class="flex justify-between py-1 border-b border-slate-200/70">
                                        <span class="text-slate-500">Database Driver:</span>
                                        <span class="font-mono font-semibold text-slate-900 uppercase">{{ superadminData?.systemInfo?.database }}</span>
                                    </div>
                                    <div class="flex justify-between py-1 border-b border-slate-200/70">
                                        <span class="text-slate-500">Platform OS:</span>
                                        <span class="font-mono font-semibold text-slate-900">{{ superadminData?.systemInfo?.server_os }}</span>
                                    </div>
                                    <div class="flex justify-between py-1 border-b border-slate-200/70">
                                        <span class="text-slate-500">Lingkungan:</span>
                                        <span class="inline-flex items-center gap-1 font-semibold text-slate-800 uppercase">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                            {{ superadminData?.systemInfo?.app_env }}
                                        </span>
                                    </div>
                                    <div class="flex justify-between py-1">
                                        <span class="text-slate-500">Waktu Acuan Server:</span>
                                        <span class="font-mono text-[11px] font-semibold text-slate-900">{{ superadminData?.systemInfo?.current_time }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right: Audit Trail Pelaporan Terkini Lintas Seksi (7 cols) -->
                        <div class="lg:col-span-7 space-y-4">
                            <div class="border border-slate-200 rounded-xl p-5 bg-white shadow-2xs">
                                <div class="flex items-center justify-between pb-3 border-b border-slate-200 mb-4">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                                        Audit Trail Pelaporan Kinerja Lintas Seksi
                                    </h4>
                                    <Link :href="route('activity.index')" class="text-xs font-semibold text-slate-600 hover:text-slate-900 transition">
                                        Buka Seluruh Laporan →
                                    </Link>
                                </div>

                                <div class="space-y-3">
                                    <div v-for="act in superadminData?.recentActivities || []" :key="act.id"
                                        class="p-3.5 rounded-lg border border-slate-200 bg-slate-50/50 hover:border-slate-300 transition text-xs">
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <span class="font-semibold text-slate-900">{{ act.user?.nama_lengkap || 'Pegawai PJLP' }}</span>
                                                <span class="text-slate-500 text-[11px] ml-1.5">({{ act.user?.seksi || 'Seksi' }})</span>
                                            </div>
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 text-slate-700 border border-slate-200">
                                                <span class="w-1.5 h-1.5 rounded-full"
                                                    :class="{
                                                        'bg-emerald-500': ['Disetujui', 'Diterima'].includes(act.status_validasi),
                                                        'bg-amber-500': act.status_validasi === 'Menunggu',
                                                        'bg-rose-500': act.status_validasi === 'Ditolak',
                                                    }"></span>
                                                {{ act.status_validasi }}
                                            </span>
                                        </div>
                                        <div class="text-slate-600 mt-1 line-clamp-1 text-[11px]">
                                            {{ act.uraian }}
                                        </div>
                                        <div class="flex items-center justify-between text-[10px] text-slate-400 mt-2.5 pt-2 border-t border-slate-200/70">
                                            <span>Kategori: <strong class="text-slate-700">{{ act.kategori }}</strong></span>
                                            <span class="font-mono text-slate-500">{{ formatDateIndo(act.tanggal) }} ({{ act.jam_mulai?.slice(0, 5) || '08:00' }} - {{ act.jam_selesai?.slice(0, 5) || '16:00' }})</span>
                                        </div>
                                    </div>
                                    <div v-if="!superadminData?.recentActivities || superadminData?.recentActivities?.length === 0" class="py-8 text-center text-slate-400 text-xs">
                                        Belum ada aktivitas yang tercatat untuk audit trail.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- VIEW 2: KASI / KASUDIN (MONITORING & VALIDASI AKTIVITAS) -->
        <!-- ============================================================== -->
        <div v-else-if="!isPjlp" class="space-y-6 max-w-[1600px] mx-auto">
            <!-- 1. HEADER SECTION -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 sm:gap-5">
                <div>
                    <div class="flex items-center gap-2.5 mb-1.5 flex-wrap">
                        <h1 class="text-xl sm:text-2xl lg:text-3xl font-extrabold tracking-tight text-slate-900 dark:text-slate-100">
                            Dashboard Kinerja
                        </h1>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 max-w-3xl leading-relaxed">
                        Ringkasan data capaian, verifikasi presensi, dan pelaporan aktivitas pegawai PJLP Pemerintah Kota Administrasi Jakarta Utara.
                    </p>
                </div>

                <!-- Right Header Controls -->
                <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 w-full lg:w-auto">
                    <!-- Bulan tunggal atau seluruh tahun -->
                    <div class="flex-1 sm:flex-initial flex items-center justify-between sm:justify-start gap-2 bg-slate-50 dark:bg-slate-800/80 px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs">
                        <label for="dashboard-month" class="text-slate-500 font-medium">Bulan:</label>
                        <select id="dashboard-month" v-model="selectedMonth" @change="applyFilters" class="bg-transparent border-0 p-0 text-xs font-bold text-slate-800 dark:text-slate-200 focus:ring-0 cursor-pointer">
                            <option value="all">Semua Bulan</option>
                            <option v-for="(mName, idx) in monthNames" :key="idx" :value="String(idx + 1)">
                                {{ mName }}
                            </option>
                        </select>
                    </div>
                    <div class="flex-1 sm:flex-initial flex items-center justify-between sm:justify-start gap-2 bg-slate-50 dark:bg-slate-800/80 px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs">
                        <label for="dashboard-year" class="text-slate-500 font-medium">Tahun:</label>
                        <select id="dashboard-year" v-model.number="selectedYear" @change="applyFilters" class="bg-transparent border-0 p-0 text-xs font-bold text-slate-800 dark:text-slate-200 focus:ring-0 cursor-pointer">
                            <option v-for="year in dashboardYears" :key="year" :value="year">{{ year }}</option>
                        </select>
                    </div>

                    <!-- Seksi Filter Selector (Hanya untuk Kasudin yang memantau lintas seksi) -->
                    <div v-if="isKasudin && seksiList && seksiList.length > 0" class="flex-1 sm:flex-initial flex items-center justify-between sm:justify-start gap-2 bg-slate-50 dark:bg-slate-800/80 px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs">
                        <div class="flex items-center gap-1.5 text-slate-500 font-medium shrink-0">
                            <span>Seksi:</span>
                        </div>
                        <select v-model="selectedSeksi" @change="applyFilters" class="bg-transparent border-0 p-0 text-xs font-bold text-slate-800 dark:text-slate-200 focus:ring-0 cursor-pointer">
                            <option value="all">Semua Seksi</option>
                            <option v-for="s in seksiList" :key="s.id" :value="s.nama">
                                {{ s.nama }}
                            </option>
                        </select>
                    </div>

                    <!-- Staff PJLP Filter (Cross-linked) -->
                    <div v-if="pjlpList && pjlpList.length > 0" class="flex-1 sm:flex-initial flex items-center justify-between sm:justify-start gap-2 bg-slate-50 dark:bg-slate-800/80 px-3 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs">
                        <select v-model="selectedUserId" @change="applyFilters" class="w-full bg-transparent border-0 p-0 text-xs font-medium text-slate-700 dark:text-slate-300 focus:ring-0 cursor-pointer">
                            <option value="">Semua Pegawai PJLP ({{ totalPjlp }})</option>
                            <option v-for="p in pjlpList" :key="p.id" :value="p.id">
                                {{ p.nama_lengkap }} ({{ p.posisi || 'PJLP' }})
                            </option>
                        </select>
                    </div>

                </div>
            </div>

            <!-- 2. TOP 4 KPI CARDS (INTERACTIVE CLICK-TO-FILTER SYSTEM - KHUSUS KASI & ADMIN, DISEMBUNYIKAN UNTUK KASUDIN) -->
            <div v-if="!isKasudin" class="grid grid-cols-2 sm:grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
                <!-- Card 1: MENUNGGU VALIDASI -->
                <div @click="filterByStatus('Menunggu')"
                    class="bg-white dark:bg-slate-900 rounded-2xl p-3.5 sm:p-5 border transition-all duration-200 cursor-pointer shadow-sm hover:shadow-md relative group select-none active:scale-95"
                    :class="selectedStatus === 'Menunggu'
                        ? 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/20 dark:bg-amber-950/20'
                        : 'border-slate-200/80 dark:border-slate-800 hover:border-amber-300'">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="text-[10px] sm:text-[11px] font-bold tracking-wider text-slate-500 dark:text-slate-400 uppercase">
                                Menunggu
                            </div>
                            <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-slate-100 mt-1 sm:mt-2">
                                {{ formatNumber(kpiStats?.menunggu || 0) }}
                            </div>
                        </div>
                        <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-amber-50 dark:bg-amber-950/60 border border-amber-200 dark:border-amber-800/60 flex items-center justify-center text-amber-600 dark:text-amber-400 flex-shrink-0">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                        </div>
                    </div>
                    <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] sm:text-xs">
                        <span class="inline-flex items-center gap-1.5 text-amber-600 dark:text-amber-400 font-medium truncate">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                            Perlu verifikasi
                        </span>
                        <span class="font-bold text-amber-600 hover:text-amber-700 hidden sm:inline-flex items-center gap-1">
                            Tinjau →
                        </span>
                    </div>
                </div>

                <!-- Card 2: AKTIVITAS DITERIMA -->
                <div @click="filterByStatus('Diterima')"
                    class="bg-white dark:bg-slate-900 rounded-2xl p-3.5 sm:p-5 border transition-all duration-200 cursor-pointer shadow-sm hover:shadow-md relative group select-none active:scale-95"
                    :class="selectedStatus === 'Diterima'
                        ? 'border-emerald-500 ring-2 ring-emerald-500/20 bg-emerald-50/20 dark:bg-emerald-950/20'
                        : 'border-slate-200/80 dark:border-slate-800 hover:border-emerald-300'">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="text-[10px] sm:text-[11px] font-bold tracking-wider text-slate-500 dark:text-slate-400 uppercase">
                                Diterima
                            </div>
                            <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-slate-100 mt-1 sm:mt-2">
                                {{ formatNumber(kpiStats?.diterima || 0) }}
                            </div>
                        </div>
                        <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800/60 flex items-center justify-center text-emerald-600 dark:text-emerald-400 flex-shrink-0">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                            </svg>
                        </div>
                    </div>
                    <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] sm:text-xs">
                        <span class="text-slate-500 font-medium truncate">
                            <strong class="text-slate-800 dark:text-slate-200">{{ kpiStats?.persen_diterima || '95.6' }}%</strong> total
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300">
                            Valid
                        </span>
                    </div>
                </div>

                <!-- Card 3: AKTIVITAS DITOLAK -->
                <div @click="filterByStatus('Ditolak')"
                    class="bg-white dark:bg-slate-900 rounded-2xl p-3.5 sm:p-5 border transition-all duration-200 cursor-pointer shadow-sm hover:shadow-md relative group select-none active:scale-95"
                    :class="selectedStatus === 'Ditolak'
                        ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/20 dark:bg-rose-950/20'
                        : 'border-slate-200/80 dark:border-slate-800 hover:border-rose-300'">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="text-[10px] sm:text-[11px] font-bold tracking-wider text-slate-500 dark:text-slate-400 uppercase">
                                Ditolak
                            </div>
                            <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-slate-100 mt-1 sm:mt-2">
                                {{ formatNumber(kpiStats?.ditolak || 0) }}
                            </div>
                        </div>
                        <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800/60 flex items-center justify-center text-rose-600 dark:text-rose-400 flex-shrink-0">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </div>
                    </div>
                    <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] sm:text-xs">
                        <span class="text-slate-500 font-medium truncate">
                            <strong class="text-slate-800 dark:text-slate-200">{{ kpiStats?.persen_ditolak || '0.0' }}%</strong> ditolak
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                            Revisi
                        </span>
                    </div>
                </div>

                <!-- Card 4: TOTAL AKTIVITAS -->
                <div @click="filterByStatus('all')"
                    class="bg-white dark:bg-slate-900 rounded-2xl p-3.5 sm:p-5 border transition-all duration-200 cursor-pointer shadow-sm hover:shadow-md relative group select-none active:scale-95"
                    :class="selectedStatus === 'all'
                        ? 'border-blue-500 ring-2 ring-blue-500/20 bg-blue-50/20 dark:bg-blue-950/20'
                        : 'border-slate-200/80 dark:border-slate-800 hover:border-blue-300'">
                    <div class="flex items-start justify-between">
                        <div>
                            <div class="text-[10px] sm:text-[11px] font-bold tracking-wider text-slate-500 dark:text-slate-400 uppercase">
                                Total Laporan
                            </div>
                            <div class="text-2xl sm:text-3xl font-extrabold text-slate-900 dark:text-slate-100 mt-1 sm:mt-2">
                                {{ formatNumber(kpiStats?.total || 0) }}
                            </div>
                        </div>
                        <div class="w-9 h-9 sm:w-11 sm:h-11 rounded-xl bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800/60 flex items-center justify-center text-blue-600 dark:text-blue-400 flex-shrink-0">
                            <svg class="w-4 h-4 sm:w-5 sm:h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                    </div>
                    <div class="mt-3 sm:mt-4 pt-2.5 sm:pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] sm:text-xs">
                        <span class="text-slate-500 font-medium truncate">Log kumulatif</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 dark:bg-blue-950 text-blue-700 dark:text-blue-300">
                            {{ kpiStats?.persen_target || '100' }}%
                        </span>
                    </div>
                </div>
            </div>

            <!-- 2b. REKAPITULASI DETAIL AKTIVITAS PER SEKSI (KHUSUS PEMANTAUAN KASUDIN) -->
            <div v-if="isKasudin" class="space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>
                            <h2 class="text-sm sm:text-base font-extrabold tracking-tight text-slate-900 dark:text-slate-100 uppercase">
                                Detail Status Aktivitas per Seksi
                            </h2>
                            <span class="text-xs text-slate-400 font-medium hidden sm:inline">• Periode: {{ selectedMonth === 'all' ? ('Semua Bulan ' + selectedYear) : (monthNames[Number(selectedMonth) - 1] + ' ' + selectedYear) }}</span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Rincian status verifikasi pekerjaan PJLP: aktivitas yang belum divalidasi (menunggu), yang divalidasi (disetujui), dan yang ditolak per satuan kerja.
                        </p>
                    </div>

                    <div v-if="selectedSeksi !== 'all'" class="flex items-center gap-2">
                        <span class="text-xs font-semibold text-blue-600 bg-blue-50 dark:bg-blue-950/60 px-2.5 py-1 rounded-lg border border-blue-200">
                            Filter Aktif: {{ selectedSeksi }}
                        </span>
                        <button @click="filterBySeksi('all')" type="button" class="text-xs font-bold text-slate-500 hover:text-slate-800 underline cursor-pointer">
                            Tampilkan Semua
                        </button>
                    </div>
                </div>

                <!-- Grid Kartu Seksi -->
                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3.5 sm:gap-4">
                    <div v-for="seksi in seksiActivityStats || []" :key="seksi.id"
                        class="bg-white dark:bg-slate-900 rounded-2xl p-4 sm:p-5 border transition-all duration-200 shadow-sm relative group flex flex-col justify-between"
                        :class="selectedSeksi === seksi.nama ? 'ring-2 ring-blue-500 border-blue-500 bg-blue-50/10 dark:bg-blue-950/20 shadow-md' : 'border-slate-200/80 dark:border-slate-800 hover:border-slate-300 dark:hover:border-slate-700'">

                        <!-- Top Header: Nama Seksi & PJLP Badge -->
                        <div>
                            <div class="flex items-start justify-between gap-2 pb-3 border-b border-slate-100 dark:border-slate-800">
                                <div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full"
                                            :class="{
                                                'bg-emerald-500': seksi.nama.toLowerCase().includes('astik'),
                                                'bg-blue-500': seksi.nama.toLowerCase().includes('kip'),
                                                'bg-indigo-500': seksi.nama.toLowerCase().includes('id'),
                                                'bg-amber-500': !seksi.nama.toLowerCase().includes('astik') && !seksi.nama.toLowerCase().includes('kip') && !seksi.nama.toLowerCase().includes('id'),
                                            }"></span>
                                        <h3 class="font-extrabold text-sm sm:text-base text-slate-900 dark:text-slate-100 tracking-tight">
                                            {{ seksi.nama }}
                                        </h3>
                                    </div>
                                    <p class="text-[11px] text-slate-400 line-clamp-1 mt-0.5" :title="seksi.deskripsi">
                                        {{ seksi.deskripsi || seksi.nama }}
                                    </p>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 shrink-0">
                                    {{ seksi.pjlp_count }} PJLP
                                </span>
                            </div>

                            <!-- Detail 3 Status Metric Boxes matching exact user request: -->
                            <div class="mt-3 space-y-2">
                                <!-- Status 1: Menunggu -->
                                <button type="button"
                                    @click="filterBySeksiAndStatus(seksi.nama, 'Menunggu')"
                                    class="w-full text-left p-2.5 rounded-xl border transition-all flex items-center justify-between cursor-pointer group/item"
                                    :class="selectedSeksi === seksi.nama && selectedStatus === 'Menunggu' ? 'bg-amber-100 dark:bg-amber-950/80 border-amber-400 ring-1 ring-amber-400' : 'bg-amber-50/50 dark:bg-amber-950/20 border-amber-200/80 dark:border-amber-900/40 hover:bg-amber-100/60'">
                                    <div class="min-w-0">
                                        <div class="text-[11px] font-bold text-amber-800 dark:text-amber-300 flex items-center gap-1.5">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                            <span>{{ seksi.nama }} Menunggu</span>
                                        </div>
                                        <div class="text-[10px] text-amber-700/80 dark:text-amber-400/80 truncate mt-0.5 font-medium">
                                            (Aktivitas yang belum di validasi)
                                        </div>
                                    </div>
                                    <div class="text-base sm:text-lg font-black font-mono text-amber-700 dark:text-amber-300 pl-2">
                                        {{ formatNumber(seksi.menunggu) }}
                                    </div>
                                </button>

                                <!-- Status 2: Disetujui -->
                                <button type="button"
                                    @click="filterBySeksiAndStatus(seksi.nama, 'Diterima')"
                                    class="w-full text-left p-2.5 rounded-xl border transition-all flex items-center justify-between cursor-pointer group/item"
                                    :class="selectedSeksi === seksi.nama && selectedStatus === 'Diterima' ? 'bg-emerald-100 dark:bg-emerald-950/80 border-emerald-400 ring-1 ring-emerald-400' : 'bg-emerald-50/50 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-900/40 hover:bg-emerald-100/60'">
                                    <div class="min-w-0">
                                        <div class="text-[11px] font-bold text-emerald-800 dark:text-emerald-300 flex items-center gap-1.5">
                                            <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            <span>{{ seksi.nama }} Diterima</span>
                                        </div>
                                        <div class="text-[10px] text-emerald-700/80 dark:text-emerald-400/80 truncate mt-0.5 font-medium">
                                            (Aktivitas yang di validasi)
                                        </div>
                                    </div>
                                    <div class="text-base sm:text-lg font-black font-mono text-emerald-700 dark:text-emerald-300 pl-2">
                                        {{ formatNumber(seksi.disetujui) }}
                                    </div>
                                </button>

                                <!-- Status 3: Ditolak -->
                                <button type="button"
                                    @click="filterBySeksiAndStatus(seksi.nama, 'Ditolak')"
                                    class="w-full text-left p-2.5 rounded-xl border transition-all flex items-center justify-between cursor-pointer group/item"
                                    :class="selectedSeksi === seksi.nama && selectedStatus === 'Ditolak' ? 'bg-rose-100 dark:bg-rose-950/80 border-rose-400 ring-1 ring-rose-400' : 'bg-rose-50/50 dark:bg-rose-950/20 border-rose-200/80 dark:border-rose-900/40 hover:bg-rose-100/60'">
                                    <div class="min-w-0">
                                        <div class="text-[11px] font-bold text-rose-800 dark:text-rose-300 flex items-center gap-1.5">
                                            <svg class="w-3 h-3 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                                            <span>{{ seksi.nama }} Ditolak</span>
                                        </div>
                                        <div class="text-[10px] text-rose-700/80 dark:text-rose-400/80 truncate mt-0.5 font-medium">
                                            (Aktivitas ditolak)
                                        </div>
                                    </div>
                                    <div class="text-base sm:text-lg font-black font-mono text-rose-700 dark:text-rose-300 pl-2">
                                        {{ formatNumber(seksi.ditolak) }}
                                    </div>
                                </button>
                            </div>
                        </div>

                        <!-- Card Footer: Total & Progress Bar -->
                        <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800">
                            <div class="flex items-center justify-between text-[11px] mb-1.5">
                                <span class="text-slate-500 font-medium">Tingkat Validasi:</span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 font-mono">{{ seksi.persen_disetujui }}%</span>
                            </div>
                            <div class="w-full h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden">
                                <div class="h-full bg-emerald-500 rounded-full transition-all duration-300" :style="{ width: seksi.persen_disetujui + '%' }"></div>
                            </div>

                            <div class="mt-3 flex items-center justify-between gap-2">
                                <span class="text-[11px] text-slate-400 font-medium">
                                    Total: <strong class="text-slate-700 dark:text-slate-300 font-bold font-mono">{{ formatNumber(seksi.total) }}</strong> Lap.
                                </span>
                                <button type="button"
                                    @click="filterBySeksi(seksi.nama)"
                                    class="text-[11px] font-bold text-blue-600 hover:text-blue-700 transition flex items-center gap-1 cursor-pointer">
                                    <span>{{ selectedSeksi === seksi.nama ? 'Tutup Filter' : 'Filter Tabel' }}</span>
                                    <span>→</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3a. PRESENSI HARI INI (SIMPEL, DINAMIS & RESPONSIF - KHUSUS KASI / PENGAWAS SEKSI) -->
            <section
                v-if="!isKasudin"
                aria-labelledby="kasi-presensi-heading"
                class="bg-white dark:bg-slate-900 rounded-2xl p-4 sm:p-5 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4"
            >
                <!-- Header Row -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 id="kasi-presensi-heading" class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100">
                                Presensi Hari Ini
                            </h2>
                            <span v-if="userSeksi" class="text-xs font-medium text-slate-500 dark:text-slate-400">
                                · {{ userSeksi }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                            Data presensi dan dinas luar diperbarui saat halaman dibuka atau tombol Perbarui Data di header ditekan. Klik status untuk menyaring daftar pegawai.
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0 self-start sm:self-center">
                        <button
                            @click="togglePresensiDrawer"
                            type="button"
                            :aria-expanded="showPresensiDrawer"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-semibold border transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500"
                            :class="showPresensiDrawer
                                ? 'bg-slate-900 dark:bg-slate-100 text-white dark:text-slate-900 border-slate-900 dark:border-slate-100'
                                : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-700'"
                        >
                            <span>{{ showPresensiDrawer ? 'Tutup Detail' : 'Detail Presensi' }}</span>
                            <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="{ 'rotate-180': showPresensiDrawer }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Dynamic Composition Bar -->
                <div class="flex items-center gap-3">
                    <div
                        class="flex-1 h-1.5 bg-slate-100 dark:bg-slate-800 rounded-full overflow-hidden flex"
                        role="progressbar"
                        :aria-valuenow="presensiDailySummary.percent"
                        aria-valuemin="0"
                        aria-valuemax="100"
                        :aria-label="`Komposisi presensi hari ini: ${presensiDailySummary.recorded} dari ${presensiDailySummary.total} PJLP tercatat`"
                    >
                        <div
                            v-for="metric in presensiMetrics"
                            :key="'bar-' + metric.key"
                            v-show="metric.count > 0 && presensiBarTotal > 0"
                            class="h-full transition-all duration-500 first:rounded-l-full last:rounded-r-full"
                            :class="metric.barClass"
                            :style="{ width: ((metric.count / presensiBarTotal) * 100) + '%' }"
                            :title="`${metric.label}: ${metric.count}`"
                        ></div>
                    </div>
                    <span class="text-[11px] font-medium tabular-nums text-slate-500 dark:text-slate-400 shrink-0">
                        {{ presensiDailySummary.recorded }}/{{ presensiDailySummary.total }} tercatat ({{ presensiDailySummary.percent }}%)
                    </span>
                </div>

                <!-- Responsive Interactive Metrics Strip -->
                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-flow-col md:auto-cols-fr gap-2.5">
                    <button
                        v-for="(metric, idx) in presensiMetrics"
                        :key="metric.key"
                        type="button"
                        @click="openPresensiByStatus(metric.key)"
                        :aria-pressed="showPresensiDrawer && presensiFilterStatus === metric.key"
                        :title="`Saring daftar presensi: ${metric.label}`"
                        class="group rounded-xl px-3.5 py-2.5 text-left border transition cursor-pointer focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 flex flex-col justify-between"
                        :class="[
                            showPresensiDrawer && presensiFilterStatus === metric.key
                                ? metric.activeClass
                                : 'bg-slate-50/70 dark:bg-slate-800/50 border-slate-200/80 dark:border-slate-700/70 hover:bg-slate-100/70 dark:hover:bg-slate-800 hover:border-slate-300 dark:hover:border-slate-600',
                            presensiMetrics.length % 2 === 1 && idx === presensiMetrics.length - 1 ? 'col-span-2 sm:col-span-1' : ''
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-medium text-slate-600 dark:text-slate-300 flex items-center gap-1.5 truncate">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="metric.dotClass"></span>
                                <span class="truncate">{{ metric.label }}</span>
                            </span>
                            <span
                                v-if="showPresensiDrawer && presensiFilterStatus === metric.key"
                                class="text-[10px] font-semibold text-slate-500 dark:text-slate-400"
                            >
                                Aktif
                            </span>
                        </div>
                        <div class="mt-1.5 flex items-baseline justify-between gap-2">
                            <span
                                class="text-xl font-bold tabular-nums tracking-tight transition-colors"
                                :class="showPresensiDrawer && presensiFilterStatus === metric.key ? metric.countClass : 'text-slate-900 dark:text-slate-100'"
                            >
                                {{ metric.count }}
                            </span>
                            <span class="text-[11px] text-slate-400 dark:text-slate-500 opacity-0 group-hover:opacity-100 transition-opacity">
                                Detail →
                            </span>
                        </div>
                    </button>
                </div>
            </section>

            <!-- 3b. RINGKASAN PRESENSI (ABSENSI) - DATA SETIAP SEKSI (KHUSUS KASUDIN) -->
            <div v-if="isKasudin" class="bg-white dark:bg-slate-900 rounded-2xl p-5 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm space-y-4">
                <!-- Top Header Row -->
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/20 border border-emerald-200 dark:border-emerald-500/40 text-emerald-600 dark:text-emerald-400 flex items-center justify-center flex-shrink-0 shadow-xs">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                        </div>
                        <div>
                            <div class="text-xs uppercase tracking-wider text-emerald-600 dark:text-emerald-400 font-bold flex items-center gap-2">
                                <span>Ringkasan Presensi (Absensi)</span>
                                <span class="relative flex h-2 w-2">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                                </span>
                            </div>
                            <div class="text-xs sm:text-sm text-slate-500 dark:text-slate-400 mt-0.5">
                                Rekapitulasi kehadiran mesin absensi & penugasan dinas luar PJLP setiap seksi secara realtime hari ini.
                            </div>
                        </div>
                    </div>

                    <!-- Overall Total Badge & Detail Toggle Button -->
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <div class="hidden xl:flex items-center gap-2 px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                            <span class="font-bold text-slate-800 dark:text-white">Total: {{ todayStats?.total_pjlp || (todayStats?.list?.length || 0) }} PJLP</span>
                            <span class="text-slate-400">•</span>
                            <span class="text-emerald-600 dark:text-emerald-400 font-semibold">{{ todayStats?.total_hadir || 0 }} WFO</span>
                            <span class="text-slate-400">•</span>
                            <span class="text-indigo-600 dark:text-indigo-400 font-semibold">{{ todayStats?.total_dl || 0 }} DL</span>
                            <span class="text-slate-400">•</span>
                            <span class="text-amber-600 dark:text-amber-400 font-semibold">{{ todayStats?.total_sakit || 0 }} Sakit</span>
                            <span class="text-slate-400">•</span>
                            <span class="text-sky-600 dark:text-sky-400 font-semibold">{{ todayStats?.total_izin || 0 }} Izin</span>
                            <span v-if="(todayStats?.total_cuti || 0) > 0" class="text-slate-400">•</span>
                            <span v-if="(todayStats?.total_cuti || 0) > 0" class="text-purple-600 dark:text-purple-400 font-semibold">{{ todayStats?.total_cuti || 0 }} Cuti</span>
                            <span class="text-slate-400">•</span>
                            <span class="text-rose-600 dark:text-rose-400 font-semibold">{{ todayStats?.total_belum_hadir || 0 }} Belum Hadir</span>
                        </div>

                        <button @click="showPresensiDrawer = !showPresensiDrawer"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-bold bg-slate-900 dark:bg-white text-white dark:text-slate-900 hover:bg-slate-800 dark:hover:bg-slate-100 transition shadow-sm cursor-pointer active:scale-95">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            <span>{{ showPresensiDrawer ? 'Tutup Detail' : 'Detail Presensi' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Main Content: Data Presensi Setiap Seksi (WFO, Dinas Luar, Cuti/Sakit, Belum Hadir) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <div v-for="seksi in (todayStats?.by_seksi || [])" :key="seksi.id || seksi.kode"
                        class="p-4 rounded-xl bg-slate-50/70 dark:bg-slate-800/60 hover:bg-slate-50 dark:hover:bg-slate-800 border border-slate-200/80 dark:border-slate-700/80 hover:border-slate-300 dark:hover:border-slate-600 transition flex flex-col justify-between group shadow-2xs">
                        
                        <!-- Seksi Card Header -->
                        <div>
                            <div class="flex items-start justify-between gap-2 mb-2">
                                <div class="min-w-0">
                                    <div class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 flex items-center gap-1.5">
                                        <span class="truncate">{{ seksi.nama }}</span>
                                    </div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                                        {{ seksi.total_pjlp }} Pegawai PJLP
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold flex-shrink-0"
                                    :class="{
                                        'bg-emerald-50 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30': seksi.persen_hadir === 100,
                                        'bg-amber-50 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30': seksi.persen_hadir > 0 && seksi.persen_hadir < 100,
                                        'bg-rose-50 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30': seksi.persen_hadir === 0
                                    }">
                                    {{ seksi.persen_hadir }}% Hadir
                                </span>
                            </div>

                            <!-- Progress Bar Kehadiran Seksi -->
                            <div class="w-full h-1.5 bg-slate-200 dark:bg-slate-700 rounded-full overflow-hidden mb-3">
                                <div class="h-full rounded-full transition-all duration-300"
                                    :class="seksi.persen_hadir >= 80 ? 'bg-emerald-500' : (seksi.persen_hadir >= 50 ? 'bg-amber-500' : 'bg-rose-500')"
                                    :style="{ width: seksi.persen_hadir + '%' }"></div>
                            </div>

                            <!-- 4 STATUS METRICS: WFO, Dinas Luar, Cuti/Sakit, Belum Hadir -->
                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <!-- 1. WFO -->
                                <div class="p-2 rounded-lg bg-emerald-50/80 dark:bg-emerald-500/10 border border-emerald-200/80 dark:border-emerald-500/25 flex items-center justify-between">
                                    <span class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> WFO
                                    </span>
                                    <span class="text-xs font-bold font-mono text-emerald-800 dark:text-emerald-200">{{ seksi.wfo }}</span>
                                </div>

                                <!-- 2. Dinas Luar -->
                                <div class="p-2 rounded-lg bg-indigo-50/80 dark:bg-indigo-500/10 border border-indigo-200/80 dark:border-indigo-500/25 flex items-center justify-between">
                                    <span class="text-[11px] font-semibold text-indigo-700 dark:text-indigo-300 flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span> Dinas Luar
                                    </span>
                                    <span class="text-xs font-bold font-mono text-indigo-800 dark:text-indigo-200">{{ seksi.dl }}</span>
                                </div>

                                <!-- 3. Cuti/Sakit/Izin -->
                                <div class="p-2 rounded-lg bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200/80 dark:border-amber-500/25 flex flex-col justify-between">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-semibold text-amber-700 dark:text-amber-300 flex items-center gap-1.5">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Cuti/Sakit/Izin
                                        </span>
                                        <span class="text-xs font-bold font-mono text-amber-800 dark:text-amber-200">{{ seksi.cuti_sakit }}</span>
                                    </div>
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1 flex items-center gap-1.5 font-medium">
                                        <span>Sakit: <strong class="text-amber-700 dark:text-amber-300">{{ seksi.sakit || 0 }}</strong></span>
                                        <span>•</span>
                                        <span>Izin: <strong class="text-sky-700 dark:text-sky-300">{{ seksi.izin || 0 }}</strong></span>
                                    </div>
                                </div>

                                <!-- 4. Belum Hadir -->
                                <div class="p-2 rounded-lg bg-rose-50/80 dark:bg-rose-500/10 border border-rose-200/80 dark:border-rose-500/25 flex items-center justify-between">
                                    <span class="text-[11px] font-semibold text-rose-700 dark:text-rose-300 flex items-center gap-1.5">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Belum Hadir
                                    </span>
                                    <span class="text-xs font-bold font-mono text-rose-800 dark:text-rose-200">{{ seksi.belum_hadir }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Card Footer: Quick View Button -->
                        <button type="button"
                            @click="openDrawerForSeksi(seksi.nama)"
                            class="mt-3 pt-2.5 border-t border-slate-200 dark:border-slate-700/60 w-full flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 hover:text-emerald-600 dark:hover:text-emerald-400 transition cursor-pointer">
                            <span>Daftar Presensi ({{ seksi.total_pjlp }})</span>
                            <span class="font-bold text-emerald-600 dark:text-emerald-400 group-hover:translate-x-0.5 transition-transform">Lihat Pegawai →</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- 3c. DRAWER DETAIL PRESENSI (EXPANDABLE UNTUK KASUDIN & KASI) -->
            <transition
                enter-active-class="transition duration-200 ease-out"
                enter-from-class="opacity-0 -translate-y-1"
                enter-to-class="opacity-100 translate-y-0"
                leave-active-class="transition duration-150 ease-in"
                leave-from-class="opacity-100 translate-y-0"
                leave-to-class="opacity-0 -translate-y-1"
            >
                <div v-if="showPresensiDrawer" class="bg-white dark:bg-slate-900 rounded-2xl p-4 sm:p-5 border border-slate-200/80 dark:border-slate-800 shadow-sm text-xs space-y-3.5">
                <!-- Drawer Filters Header -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 bg-slate-50 dark:bg-slate-800/40 p-3 rounded-xl border border-slate-200/80 dark:border-slate-700/60">
                    <!-- Seksi Filter Tabs (Hanya untuk Kasudin yang memantau lintas seksi) -->
                    <div v-if="isKasudin" class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase mr-1">Seksi:</span>
                        <button type="button"
                            @click="presensiFilterSeksi = 'all'"
                            class="px-2.5 py-1 rounded-lg text-xs font-semibold transition cursor-pointer border"
                            :class="presensiFilterSeksi === 'all' ? 'bg-emerald-600 text-white font-bold border-emerald-600 shadow-xs' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'">
                            Semua ({{ todayStats?.total_pjlp || (todayStats?.list?.length || 0) }})
                        </button>
                        <button v-for="s in (todayStats?.by_seksi || [])" :key="'tab-s-' + s.nama"
                            type="button"
                            @click="presensiFilterSeksi = s.nama"
                            class="px-2.5 py-1 rounded-lg text-xs font-semibold transition cursor-pointer border"
                            :class="presensiFilterSeksi === s.nama ? 'bg-emerald-600 text-white font-bold border-emerald-600 shadow-xs' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'">
                            {{ s.nama }} ({{ s.total_pjlp }})
                        </button>
                    </div>
                    <div v-else class="text-xs font-bold text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                        <span>Daftar Presensi {{ userSeksi }} Hari Ini</span>
                    </div>

                    <!-- Status Filter Tabs -->
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase mr-1">Status:</span>
                        <button type="button"
                            @click="presensiFilterStatus = 'all'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer border"
                            :class="presensiFilterStatus === 'all' ? 'bg-slate-800 dark:bg-slate-200 text-white dark:text-slate-900 font-bold border-slate-800 dark:border-slate-200' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100'">
                            Semua
                        </button>
                        <button type="button"
                            @click="presensiFilterStatus = 'WFO'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer border"
                            :class="presensiFilterStatus === 'WFO' ? 'bg-emerald-600 text-white font-bold border-emerald-600' : 'bg-white dark:bg-slate-800 text-emerald-600 dark:text-emerald-400 border-slate-200 dark:border-slate-700 hover:bg-emerald-50 dark:hover:bg-slate-700'">
                            WFO ({{ todayStats?.total_hadir || 0 }})
                        </button>
                        <button type="button"
                            @click="presensiFilterStatus = 'DL'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer border"
                            :class="presensiFilterStatus === 'DL' ? 'bg-indigo-600 text-white font-bold border-indigo-600' : 'bg-white dark:bg-slate-800 text-indigo-600 dark:text-indigo-400 border-slate-200 dark:border-slate-700 hover:bg-indigo-50 dark:hover:bg-slate-700'">
                            Dinas Luar ({{ todayStats?.total_dl || 0 }})
                        </button>
                        <button type="button"
                            @click="presensiFilterStatus = 'SAKIT'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer border"
                            :class="presensiFilterStatus === 'SAKIT' ? 'bg-amber-600 text-white font-bold border-amber-600' : 'bg-white dark:bg-slate-800 text-amber-600 dark:text-amber-400 border-slate-200 dark:border-slate-700 hover:bg-amber-50 dark:hover:bg-slate-700'">
                            Sakit ({{ todayStats?.total_sakit || 0 }})
                        </button>
                        <button type="button"
                            @click="presensiFilterStatus = 'IZIN'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer border"
                            :class="presensiFilterStatus === 'IZIN' ? 'bg-sky-600 text-white font-bold border-sky-600' : 'bg-white dark:bg-slate-800 text-sky-600 dark:text-sky-400 border-slate-200 dark:border-slate-700 hover:bg-sky-50 dark:hover:bg-slate-700'">
                            Izin ({{ todayStats?.total_izin || 0 }})
                        </button>
                        <button type="button"
                            @click="presensiFilterStatus = 'CUTI_SAKIT'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer border"
                            :class="presensiFilterStatus === 'CUTI_SAKIT' ? 'bg-purple-600 text-white font-bold border-purple-600' : 'bg-white dark:bg-slate-800 text-purple-600 dark:text-purple-400 border-slate-200 dark:border-slate-700 hover:bg-purple-50 dark:hover:bg-slate-700'">
                            Cuti/Sakit/Izin ({{ todayStats?.total_cuti_sakit || 0 }})
                        </button>
                        <button type="button"
                            @click="presensiFilterStatus = 'BELUM_HADIR'"
                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition cursor-pointer border"
                            :class="presensiFilterStatus === 'BELUM_HADIR' ? 'bg-rose-600 text-white font-bold border-rose-600' : 'bg-white dark:bg-slate-800 text-rose-600 dark:text-rose-400 border-slate-200 dark:border-slate-700 hover:bg-rose-50 dark:hover:bg-slate-700'">
                            Belum Hadir ({{ todayStats?.total_belum_hadir || 0 }})
                        </button>
                    </div>
                </div>

                <!-- Filtered Employee Cards Grid -->
                <div v-if="filteredPresensiList.length === 0" class="py-8 px-4 text-center text-slate-500 dark:text-slate-400 space-y-2">
                    <div class="text-sm font-semibold text-slate-700 dark:text-slate-300">Tidak ada pegawai berstatus tersebut pada hari ini.</div>
                    <p class="text-xs text-slate-400 dark:text-slate-500">Angka ringkasan di atas dapat mencakup akumulasi absensi bulan berjalan.</p>
                    <div class="pt-1 flex items-center justify-center gap-2 flex-wrap">
                        <button
                            v-if="presensiFilterStatus !== 'all'"
                            type="button"
                            @click="presensiFilterStatus = 'all'"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition cursor-pointer"
                        >
                            Tampilkan Semua Status
                        </button>
                        <Link
                            :href="route('attendance.index')"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900/60 transition"
                        >
                            Buka Halaman Presensi →
                        </Link>
                    </div>
                </div>
                <div v-else class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                    <div v-for="person in filteredPresensiList" :key="person.id"
                        class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 flex items-center justify-between gap-2 hover:bg-white dark:hover:bg-slate-800 hover:shadow-xs transition">
                        <div class="min-w-0">
                            <div class="font-bold text-slate-900 dark:text-slate-100 truncate text-xs sm:text-sm">{{ person.nama_lengkap }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                <span class="text-emerald-600 dark:text-emerald-400 font-semibold">{{ person.seksi || 'PJLP' }}</span> • {{ person.posisi || 'PJLP' }} • PIN: {{ person.pin }}
                            </div>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold inline-block"
                                :class="{
                                    'bg-emerald-50 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30': person.status === 'WFO',
                                    'bg-indigo-50 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30': person.status.startsWith('DL'),
                                    'bg-amber-50 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30': (person.status || '').includes('SAKIT'),
                                    'bg-sky-50 dark:bg-sky-500/20 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-500/30': (person.status || '').includes('IZIN'),
                                    'bg-purple-50 dark:bg-purple-500/20 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-500/30': person.status === 'CUTI',
                                    'bg-rose-50 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30': person.status === 'BELUM HADIR' || person.status === 'ALPA',
                                }">
                                {{ person.status }}
                            </span>
                            <div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono mt-0.5">
                                In: {{ person.masuk }}
                            </div>
                        </div>
                    </div>
                </div>
                </div>
            </transition>

            <!-- 4. ANALYTICS EXECUTIVE SECTION (3-TIER RESPONSIVE LAYOUT) -->
            <div class="space-y-6">
                <!-- ROW 1: 2 CARDS (Distribusi Aktivitas per Kategori & Status Validasi) -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- CARD 1: DISTRIBUSI AKTIVITAS PER KATEGORI -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col justify-between">
                        <div>
                            <!-- Header with Bar Chart Icon -->
                            <div class="flex items-start justify-between gap-2.5 mb-4">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <div class="text-blue-600 dark:text-blue-400 mt-0.5">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                        </svg>
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 leading-snug">
                                            Distribusi Aktivitas per Kategori
                                        </h3>
                                        <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5 truncate">
                                            {{ currentPeriodLabel }} · {{ formatNumber(validationStats?.total || 0) }} aktivitas, seluruh role
                                        </p>
                                    </div>
                                </div>
                                <span v-if="selectedCategory !== 'all'"
                                    @click.stop="filterByCategory(selectedCategory)"
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border border-blue-200/60 dark:border-blue-900/40 cursor-pointer hover:bg-blue-100 dark:hover:bg-blue-900/60 transition shrink-0">
                                    <span class="truncate max-w-[120px]">Reset: {{ selectedCategory }}</span>
                                    <span class="text-xs">&times;</span>
                                </span>
                            </div>

                            <!-- Scrollable Category Progress Bars List -->
                            <div v-if="categoryDistribution && categoryDistribution.length > 0"
                                class="max-h-[260px] overflow-y-auto space-y-3 pr-2 scrollbar-thin scrollbar-thumb-slate-200 dark:scrollbar-thumb-slate-700">
                                <div v-for="(cat, idx) in categoryDistribution" :key="cat.nama"
                                    @click="filterByCategory(cat.nama)"
                                    class="group cursor-pointer select-none">
                                    <div class="flex items-center justify-between text-xs mb-1 gap-2">
                                        <span class="font-medium text-slate-700 dark:text-slate-300 truncate group-hover:text-blue-600 dark:group-hover:text-blue-400 transition"
                                            :title="cat.nama"
                                            :class="selectedCategory === cat.nama ? 'font-bold text-blue-600 dark:text-blue-400' : ''">
                                            {{ cat.nama }}
                                        </span>
                                        <span class="font-bold text-slate-900 dark:text-slate-100 font-mono text-[11px] shrink-0">
                                            {{ formatNumber(cat.total) }} <span class="text-slate-400 font-normal">({{ cat.persentase }}%)</span>
                                        </span>
                                    </div>
                                    <!-- Progress Bar -->
                                    <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-2 overflow-hidden">
                                        <div class="h-full rounded-full transition-all duration-300"
                                            :style="{
                                                width: `${Math.max(2, Math.min(100, cat.persentase))}%`,
                                                backgroundColor: getCategoryBarColor(idx)
                                            }">
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!-- Empty State -->
                            <div v-else class="py-12 text-center text-slate-400 text-xs">
                                Belum ada data aktivitas untuk periode ini.
                            </div>
                        </div>

                        <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
                            <span>Klik kategori untuk memfilter tabel aktivitas</span>
                            <span class="font-mono font-medium">{{ categoryDistribution?.length || 0 }} kategori</span>
                        </div>
                    </div>

                    <!-- CARD 2: STATUS VALIDASI -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col justify-between">
                        <div>
                            <!-- Header with Document Icon -->
                            <div class="flex items-start justify-between gap-2.5 mb-3">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <div class="text-purple-600 dark:text-purple-400 mt-0.5">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                    </div>
                                    <div class="min-w-0">
                                        <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 leading-snug">
                                            Status Validasi
                                        </h3>
                                        <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5 truncate">
                                            {{ currentPeriodLabel }} · Distribusi persentase verifikasi
                                        </p>
                                    </div>
                                </div>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border border-purple-200/60 dark:border-purple-900/40 shrink-0">
                                    Verifikasi
                                </span>
                            </div>

                            <!-- Middle Body: Donut Chart on Left, Breakdown Legend on Right -->
                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 items-center my-2">
                                <!-- Donut Chart -->
                                <div class="sm:col-span-5 flex justify-center">
                                    <div class="relative w-36 h-36 flex items-center justify-center">
                                        <svg class="w-full h-full transform -rotate-90" viewBox="0 0 120 120">
                                            <circle cx="60" cy="60" r="45" fill="transparent" stroke="#f1f5f9" stroke-width="14" class="dark:stroke-slate-800" />
                                            <circle v-for="seg in donutSegments" :key="seg.name"
                                                cx="60" cy="60" r="45" fill="transparent"
                                                :stroke="seg.color" stroke-width="14"
                                                :stroke-dasharray="seg.dashArray"
                                                :stroke-dashoffset="seg.dashOffset"
                                                class="transition-all duration-700" />
                                        </svg>
                                        <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                                            <span class="text-2xl font-black text-slate-900 dark:text-slate-100 tracking-tight font-mono">
                                                {{ formatNumber(validationStats?.total || 0) }}
                                            </span>
                                            <span class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">
                                                Aktivitas
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Breakdown Items List -->
                                <div class="sm:col-span-7 space-y-2 text-xs">
                                    <div class="flex items-center justify-between p-2 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 text-slate-700 dark:text-slate-300">
                                        <span class="flex items-center gap-2">
                                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 shrink-0"></span> Diterima
                                        </span>
                                        <span class="font-mono text-[11px] font-semibold">
                                            {{ formatNumber(validationStats?.disetujui || 0) }} <span class="text-slate-400">({{ validationStats?.persen_disetujui || 0 }}%)</span>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between p-2 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 text-slate-700 dark:text-slate-300">
                                        <span class="flex items-center gap-2">
                                            <span class="w-2.5 h-2.5 rounded-full bg-rose-500 shrink-0"></span> Ditolak
                                        </span>
                                        <span class="font-mono text-[11px] font-semibold">
                                            {{ formatNumber(validationStats?.ditolak || 0) }} <span class="text-slate-400">({{ validationStats?.persen_ditolak || 0 }}%)</span>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between p-2 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 text-slate-700 dark:text-slate-300">
                                        <span class="flex items-center gap-2">
                                            <span class="w-2.5 h-2.5 rounded-full bg-amber-500 shrink-0"></span> Menunggu
                                        </span>
                                        <span class="font-mono text-[11px] font-semibold">
                                            {{ formatNumber(validationStats?.menunggu || 0) }} <span class="text-slate-400">({{ validationStats?.persen_menunggu || 0 }}%)</span>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-between p-2 rounded-xl bg-slate-50/70 dark:bg-slate-800/40 text-slate-700 dark:text-slate-300">
                                        <span class="flex items-center gap-2">
                                            <span class="w-2.5 h-2.5 rounded-full bg-slate-300 dark:bg-slate-600 shrink-0"></span> Lainnya
                                        </span>
                                        <span class="font-mono text-[11px] font-semibold">
                                            {{ formatNumber(validationStats?.lainnya || 0) }} <span class="text-slate-400">({{ validationStats?.persen_lainnya || 0 }}%)</span>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Alert Box -->
                        <div class="mt-3 p-2.5 sm:p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/60 dark:border-amber-900/40 text-xs text-amber-800 dark:text-amber-200 font-medium flex items-center justify-between">
                            <span v-if="(validationStats?.persen_menunggu || 0) > 0" class="flex items-center gap-2 truncate">
                                <span class="w-2 h-2 rounded-full bg-amber-500 shrink-0"></span>
                                <span class="truncate">{{ validationStats?.persen_menunggu }}% aktivitas periode ini masih menunggu validasi.</span>
                            </span>
                            <span v-else class="flex items-center gap-2 text-emerald-800 dark:text-emerald-200 truncate">
                                <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
                                <span class="truncate">Semua aktivitas periode ini telah selesai divalidasi.</span>
                            </span>
                            <span v-if="(validationStats?.menunggu || 0) > 0" class="text-[11px] font-bold text-amber-700 dark:text-amber-300 shrink-0 ml-2">
                                {{ formatNumber(validationStats?.menunggu) }} pending
                            </span>
                        </div>
                    </div>
                </div>

                <!-- ROW 2: FULL WIDTH CARD (Tren Aktivitas Tahun) -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                    <!-- Header with Line Chart Icon & Badges -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                        <div class="flex items-start gap-2.5">
                            <div class="p-2 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100 leading-snug">
                                    Tren Aktivitas Tahun {{ selectedYear }}
                                </h3>
                                <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">
                                    Jumlah aktivitas per bulan · bukan akumulasi (klik titik bulan untuk filter detail)
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center flex-wrap gap-2">
                            <span v-if="peakMonth"
                                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border border-blue-200/60 dark:border-blue-900/40">
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>
                                Puncak: {{ peakMonth.nama }} ({{ formatNumber(peakMonth.total) }})
                            </span>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                Total: {{ formatNumber(yearlyTotal) }}
                            </span>
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium bg-slate-50 dark:bg-slate-800/60 text-slate-500 border border-slate-200/60 dark:border-slate-700/60">
                                T.A {{ selectedYear }}
                            </span>
                        </div>
                    </div>

                    <!-- SVG Area / Line Chart Enlarged & Responsive -->
                    <div class="w-full relative overflow-x-auto">
                        <svg class="w-full min-w-[680px] sm:min-w-0 h-auto overflow-visible select-none" viewBox="0 0 1000 260">
                            <defs>
                                <linearGradient id="trendAreaGradientWide" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#3b82f6" stop-opacity="0.28" />
                                    <stop offset="100%" stop-color="#3b82f6" stop-opacity="0.02" />
                                </linearGradient>
                            </defs>

                            <!-- Horizontal Grid Lines & Y-Axis Labels -->
                            <g v-for="grid in chartYAxisLabels" :key="'grid-' + grid.label">
                                <line :x1="chartPaddingLeft" :y1="grid.y" :x2="chartWidth - chartPaddingRight" :y2="grid.y"
                                    stroke="#f1f5f9" class="dark:stroke-slate-800" stroke-width="1" stroke-dasharray="4 4" />
                                <text :x="chartPaddingLeft - 8" :y="grid.y + 3.5"
                                    text-anchor="end" font-size="11" class="fill-slate-400 dark:fill-slate-500 font-mono">
                                    {{ grid.label }}
                                </text>
                            </g>

                            <!-- Filled Area Under Line -->
                            <path v-if="chartAreaPath" :d="chartAreaPath" fill="url(#trendAreaGradientWide)" />

                            <!-- Line Curve / Path -->
                            <path v-if="chartLinePath" :d="chartLinePath" fill="none" stroke="#2563eb" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />

                            <!-- Month Dots, Numbers on Top & X-Axis Labels -->
                            <g v-for="pt in monthlyChartPoints" :key="'pt-' + pt.bulan"
                                class="group cursor-pointer select-none"
                                @click="filterByMonth(pt.bulan)"
                                @mouseenter="hoveredMonth = pt.bulan"
                                @mouseleave="hoveredMonth = null">
                                <!-- Click Area Target (covers whole vertical strip for easy clicking) -->
                                <rect :x="pt.x - 35" :y="chartPaddingTop - 20" width="70" :height="chartHeight + 55" fill="transparent" class="cursor-pointer" />

                                <!-- Vertical Selection or Hover Guide Line -->
                                <line v-if="selectedMonth === String(pt.bulan) || hoveredMonth === pt.bulan"
                                    :x1="pt.x" :y1="chartPaddingTop" :x2="pt.x" :y2="chartPaddingTop + chartHeight"
                                    :stroke="selectedMonth === String(pt.bulan) ? '#2563eb' : '#94a3b8'"
                                    :stroke-width="selectedMonth === String(pt.bulan) ? 1.5 : 1"
                                    :stroke-dasharray="selectedMonth === String(pt.bulan) ? '3 3' : '2 2'"
                                    :opacity="selectedMonth === String(pt.bulan) ? 0.8 : 0.45" />

                                <!-- Numeric Value Above Dot -->
                                <text :x="pt.x" :y="pt.y - 10" text-anchor="middle"
                                    font-size="12" font-weight="700"
                                    class="font-mono transition-colors duration-150"
                                    :class="selectedMonth === String(pt.bulan) || hoveredMonth === pt.bulan ? 'fill-blue-600 dark:fill-blue-400 font-black' : 'fill-slate-800 dark:fill-slate-200'">
                                    {{ pt.total }}
                                </text>

                                <!-- Interactive Point Dot (Stable Geometry: no CSS transform scale) -->
                                <circle :cx="pt.x" :cy="pt.y"
                                    :r="selectedMonth === String(pt.bulan) ? 6.5 : (hoveredMonth === pt.bulan ? 6 : 4.5)"
                                    :fill="selectedMonth === String(pt.bulan) || hoveredMonth === pt.bulan ? '#1d4ed8' : '#2563eb'"
                                    stroke="#ffffff"
                                    :stroke-width="selectedMonth === String(pt.bulan) || hoveredMonth === pt.bulan ? 3 : 2.5"
                                    class="transition-all duration-150" />

                                <!-- Outer Highlight Ring on Hover / Active -->
                                <circle v-if="selectedMonth === String(pt.bulan) || hoveredMonth === pt.bulan"
                                    :cx="pt.x" :cy="pt.y"
                                    :r="selectedMonth === String(pt.bulan) ? 11 : 9.5"
                                    fill="none"
                                    :stroke="selectedMonth === String(pt.bulan) ? '#3b82f6' : '#60a5fa'"
                                    stroke-width="1.5"
                                    :opacity="selectedMonth === String(pt.bulan) ? 0.7 : 0.4"
                                    class="transition-all duration-150 pointer-events-none" />

                                <!-- X-Axis Month Label -->
                                <text :x="pt.x" :y="chartPaddingTop + chartHeight + 20" text-anchor="middle"
                                    font-size="12" font-weight="600"
                                    class="transition-colors duration-150"
                                    :class="selectedMonth === String(pt.bulan) || hoveredMonth === pt.bulan ? 'fill-blue-600 dark:fill-blue-400 font-bold' : 'fill-slate-400 dark:fill-slate-500'">
                                    {{ pt.label }}
                                </text>
                            </g>
                        </svg>
                    </div>

                    <!-- Bottom Insight Note & Interactive Hint -->
                    <div class="mt-4 pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-start sm:items-center justify-between text-xs text-slate-500 dark:text-slate-400 gap-2">
                        <div class="flex items-center gap-2">
                            <span class="inline-block w-2 h-2 rounded-full bg-blue-600 shrink-0"></span>
                            <span v-if="peakMonth">
                                <strong>Catatan:</strong> Puncak volume pelaporan tertinggi tercatat pada bulan <strong>{{ peakMonth.nama }}</strong> ({{ formatNumber(peakMonth.total) }} aktivitas).
                            </span>
                            <span v-else>
                                Menampilkan data tren aktivitas sepanjang tahun {{ selectedYear }}.
                            </span>
                        </div>
                        <div class="text-[11px] text-slate-400 dark:text-slate-500">
                            Klik titik bulan pada grafik untuk menyaring data bulanan
                        </div>
                    </div>
                </div>

                <!-- ROW 3: TOP RANKINGS (Top 5 Kategori Aktivitas & Top 5 Seksi) -->
                <div :class="isKasudin ? 'grid grid-cols-1 md:grid-cols-2 gap-6' : 'w-full'">
                    <!-- CARD 4: TOP 5 KATEGORI AKTIVITAS -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                        <!-- Header with Trophy Icon -->
                        <div class="flex items-start justify-between gap-2.5 mb-4">
                            <div class="flex items-start gap-2.5 min-w-0">
                                <div class="text-amber-500 mt-0.5">
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94.63 1.5 1.98 2.63 3.61 2.96V19H7v2h10v-2h-4v-3.1c1.63-.33 2.98-1.46 3.61-2.96C19.08 12.63 21 10.55 21 8V7c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z" />
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 leading-snug">
                                        Top 5 Kategori Aktivitas
                                    </h3>
                                    <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5 truncate">
                                        Berdasarkan jumlah aktivitas per kategori · {{ currentPeriodLabel }}
                                    </p>
                                </div>
                            </div>
                            <span v-if="!isKasudin && userSeksi" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200/60 dark:border-amber-900/40 shrink-0">
                                {{ userSeksi }}
                            </span>
                        </div>

                        <!-- Kasudin View: Vertical Stack (Paired with Top 5 Seksi) -->
                        <div v-if="isKasudin">
                            <div v-if="topCategories && topCategories.length > 0" class="divide-y divide-slate-100 dark:divide-slate-800/80">
                                <div v-for="cat in topCategories" :key="cat.nama"
                                    @click="filterByCategory(cat.nama)"
                                    class="py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50/80 dark:hover:bg-slate-800/40 px-2 rounded-xl transition cursor-pointer group">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="w-6 h-6 rounded-full bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 font-bold text-xs flex items-center justify-center shrink-0">
                                            {{ cat.rank }}
                                        </span>
                                        <span class="text-xs sm:text-sm font-medium text-slate-800 dark:text-slate-200 truncate group-hover:text-blue-600 dark:group-hover:text-blue-400 transition"
                                            :title="cat.nama"
                                            :class="selectedCategory === cat.nama ? 'font-bold text-blue-600 dark:text-blue-400' : ''">
                                            {{ cat.nama }}
                                        </span>
                                    </div>
                                    <span class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 font-mono shrink-0 ml-2">
                                        {{ formatNumber(cat.total) }}
                                    </span>
                                </div>
                            </div>
                            <div v-else class="py-8 text-center text-slate-400 text-xs">
                                Belum ada aktivitas tercatat pada periode ini.
                            </div>
                        </div>

                        <!-- Kasi View (!isKasudin): 5-column Podium Cards spanning full width -->
                        <div v-else>
                            <div v-if="topCategories && topCategories.length > 0" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-1">
                                <div v-for="cat in topCategories" :key="cat.nama"
                                    @click="filterByCategory(cat.nama)"
                                    class="p-3.5 rounded-xl border border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 hover:bg-blue-50/60 dark:hover:bg-blue-950/40 hover:border-blue-200 dark:hover:border-blue-800/60 transition cursor-pointer group select-none flex flex-col justify-between"
                                    :class="selectedCategory === cat.nama ? 'ring-2 ring-blue-500 border-blue-500 bg-blue-50/80 dark:bg-blue-950/60' : ''">
                                    <div class="flex items-center justify-between gap-2 mb-2">
                                        <span class="w-6 h-6 rounded-full bg-blue-100 dark:bg-blue-900/60 text-blue-700 dark:text-blue-300 font-bold text-xs flex items-center justify-center shrink-0">
                                            {{ cat.rank }}
                                        </span>
                                        <span class="text-[11px] font-medium text-slate-400 font-mono">
                                            {{ cat.persentase }}%
                                        </span>
                                    </div>
                                    <div class="font-bold text-xs sm:text-sm text-slate-800 dark:text-slate-200 truncate group-hover:text-blue-600 dark:group-hover:text-blue-400 transition"
                                        :title="cat.nama">
                                        {{ cat.nama }}
                                    </div>
                                    <div class="mt-2 text-base font-extrabold text-slate-900 dark:text-slate-100 font-mono">
                                        {{ formatNumber(cat.total) }} <span class="text-[11px] font-normal text-slate-400">aktivitas</span>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="py-8 text-center text-slate-400 text-xs">
                                Belum ada aktivitas tercatat pada periode ini.
                            </div>
                        </div>
                    </div>

                    <!-- CARD 5: TOP 5 SEKSI (KHUSUS KASUDIN, TIDAK DITAMPILKAN PADA KASI) -->
                    <div v-if="isKasudin" class="bg-white dark:bg-slate-900 rounded-2xl p-5 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm">
                        <!-- Header with Trophy Icon -->
                        <div class="flex items-start gap-2.5 mb-4">
                            <div class="text-amber-500 mt-0.5">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                    <path d="M19 5h-2V3H7v2H5c-1.1 0-2 .9-2 2v1c0 2.55 1.92 4.63 4.39 4.94.63 1.5 1.98 2.63 3.61 2.96V19H7v2h10v-2h-4v-3.1c1.63-.33 2.98-1.46 3.61-2.96C19.08 12.63 21 10.55 21 8V7c0-1.1-.9-2-2-2zM5 8V7h2v3.82C5.84 10.4 5 9.3 5 8zm14 0c0 1.3-.84 2.4-2 2.82V7h2v1z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100 leading-snug">
                                    Top 5 Seksi
                                </h3>
                                <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5 truncate">
                                    Berdasarkan jumlah aktivitas, bukan penilaian kualitas kerja · {{ currentPeriodLabel }}
                                </p>
                            </div>
                        </div>

                        <!-- 5 Items List matching screenshot -->
                        <div v-if="topSeksi && topSeksi.length > 0" class="divide-y divide-slate-100 dark:divide-slate-800/80">
                            <div v-for="seksi in topSeksi" :key="seksi.nama"
                                @click="filterBySeksi(seksi.nama)"
                                class="py-2.5 flex items-center justify-between gap-3 hover:bg-slate-50/80 dark:hover:bg-slate-800/40 px-2 rounded-xl transition cursor-pointer group">
                                <div class="flex items-center gap-3 min-w-0">
                                    <span class="w-6 h-6 rounded-full bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 font-bold text-xs flex items-center justify-center shrink-0">
                                        {{ seksi.rank }}
                                    </span>
                                    <span class="text-xs sm:text-sm font-medium text-slate-800 dark:text-slate-200 truncate group-hover:text-blue-600 dark:group-hover:text-blue-400 transition"
                                        :class="selectedSeksi === seksi.nama ? 'font-bold text-blue-600 dark:text-blue-400' : ''">
                                        {{ seksi.nama }}
                                    </span>
                                </div>
                                <span class="text-xs sm:text-sm font-bold text-slate-900 dark:text-slate-100 font-mono shrink-0 ml-2">
                                    {{ formatNumber(seksi.total) }}
                                </span>
                            </div>
                        </div>
                        <div v-else class="py-8 text-center text-slate-400 text-xs">
                            Belum ada aktivitas tercatat pada periode ini.
                        </div>
                    </div>
                </div>
            </div>

            <!-- 5. WORK QUEUE TABLE (AKTIVITAS TERBARU YANG DIAJUKAN) -->
            <div id="work-queue-table" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm overflow-hidden">
                <!-- Table Header & Filter Toolbar -->
                <div class="p-5 sm:p-6 border-b border-slate-100 dark:border-slate-800 space-y-4">
                    <!-- Top Row: Title, Subtitle, Record Count & Reset Filter -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0 mt-0.5">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2.5 flex-wrap">
                                    <h3 class="text-base sm:text-lg font-bold text-slate-900 dark:text-slate-100">
                                        Aktivitas Terbaru yang Diajukan
                                    </h3>
                                    <span v-if="activities?.total !== undefined"
                                        class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 shrink-0">
                                        {{ formatNumber(activities.total) }} entri
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    Daftar entri pekerjaan harian pegawai yang memerlukan tindak lanjut atau verifikasi terkini
                                </p>
                            </div>
                        </div>

                        <!-- Reset Filter Button (Cleanly anchored on right, never wrapping vertically) -->
                        <div v-if="selectedStatus !== 'all' || selectedMonth !== 'all' || selectedCategory !== 'all' || selectedUserId || searchQuery"
                            class="shrink-0 self-start sm:self-center">
                            <button @click="resetAllFilters"
                                type="button"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-bold text-rose-600 hover:text-rose-700 bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 dark:hover:bg-rose-900/60 dark:text-rose-300 rounded-xl transition border border-rose-200/60 dark:border-rose-900/40 shadow-xs whitespace-nowrap">
                                <span>Reset Filter</span>
                                <span class="text-sm font-black leading-none">&times;</span>
                            </button>
                        </div>
                    </div>

                    <!-- Bottom Row: Filter Controls & Active Filter Chips -->
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 pt-3 border-t border-slate-100 dark:border-slate-800/80">
                        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 flex-1 max-w-2xl">
                            <!-- Search Input -->
                            <div class="relative flex-1">
                                <input v-model="searchQuery"
                                    @keyup.enter="applyFilters"
                                    type="text"
                                    placeholder="Cari uraian, nomor, atau nama..."
                                    class="w-full pl-9 pr-8 py-2 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-200 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-blue-500 transition shadow-xs" />
                                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                </svg>
                                <button v-if="searchQuery"
                                    @click="searchQuery = ''; applyFilters()"
                                    type="button"
                                    class="absolute right-2.5 top-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 text-xs font-bold">
                                    &times;
                                </button>
                            </div>

                            <!-- Category Filter Dropdown with predictable width -->
                            <div class="w-full sm:w-56 shrink-0">
                                <select v-model="selectedCategory" @change="applyFilters"
                                    class="w-full py-2 pl-3 pr-8 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 cursor-pointer focus:ring-2 focus:ring-blue-500 transition shadow-xs">
                                    <option value="all">Semua Kategori</option>
                                    <option v-for="cat in categories" :key="cat" :value="cat">{{ cat }}</option>
                                </select>
                            </div>
                        </div>

                        <!-- Active Filter Indicators -->
                        <div v-if="selectedCategory !== 'all' || selectedStatus !== 'all'"
                            class="flex items-center gap-2 flex-wrap text-xs shrink-0 self-start sm:self-center">
                            <span v-if="selectedCategory !== 'all'"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 text-[11px] font-semibold border border-blue-200/60 dark:border-blue-900/40">
                                <span class="truncate max-w-[140px]">Kategori: {{ selectedCategory }}</span>
                                <button @click="selectedCategory = 'all'; applyFilters()" class="hover:text-blue-900 font-bold ml-0.5">&times;</button>
                            </span>
                            <span v-if="selectedStatus !== 'all'"
                                class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 text-[11px] font-semibold border border-amber-200/60 dark:border-amber-900/40">
                                <span>Status: {{ selectedStatus }}</span>
                                <button @click="selectedStatus = 'all'; applyFilters()" class="hover:text-amber-900 font-bold ml-0.5">&times;</button>
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Batch Actions Bar (Shows when rows are selected) -->
                <div v-if="canValidateActivities && selectedIds.length > 0" class="bg-emerald-50 dark:bg-emerald-950/40 px-4 sm:px-6 py-3 border-b border-emerald-200 dark:border-emerald-800 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 text-xs font-medium text-emerald-900 dark:text-emerald-200">
                    <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-600 animate-pulse"></span>
                        <strong>{{ selectedIds.length }} aktivitas dipilih</strong>
                    </div>
                    <div class="flex items-center gap-2 w-full sm:w-auto">
                        <button @click="handleBatchValidate('Diterima')"
                            :disabled="isBatchProcessing"
                            type="button"
                            class="flex-1 sm:flex-initial px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold hover:bg-emerald-500 transition shadow-sm text-center active:scale-95">
                            ✓ Terima ({{ selectedIds.length }})
                        </button>
                        <button @click="handleBatchValidate('Ditolak')"
                            :disabled="isBatchProcessing"
                            type="button"
                            class="flex-1 sm:flex-initial px-3 py-1.5 rounded-lg bg-rose-600 text-white font-bold hover:bg-rose-500 transition shadow-sm text-center active:scale-95">
                            ✕ Tolak ({{ selectedIds.length }})
                        </button>
                    </div>
                </div>

                <!-- Desktop Data Table (MD and UP) -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 font-bold uppercase tracking-wider border-b border-slate-100 dark:border-slate-800 text-[11px]">
                            <tr>
                                <th v-if="canValidateActivities" class="py-3.5 px-4 w-10 text-center">
                                    <input
                                        ref="selectAllActivitiesCheckboxRef"
                                        type="checkbox"
                                        :checked="isAllSelected"
                                        :disabled="pendingActivities.length === 0"
                                        @change="toggleSelectAll"
                                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"
                                        :title="pendingActivities.length === 0 ? 'Tidak ada aktivitas berstatus Menunggu untuk divalidasi' : (isAllSelected ? 'Batalkan pilihan semua' : 'Pilih semua aktivitas berstatus Menunggu (' + pendingActivities.length + ' item)')"
                                    />
                                </th>
                                <th class="py-3.5 px-4">Waktu & Tanggal</th>
                                <th class="py-3.5 px-4">Uraian Tugas / Output</th>
                                <th class="py-3.5 px-4">Kategori Pelayanan</th>
                                <th class="py-3.5 px-4">Volume</th>
                                <th class="py-3.5 px-4">Status Validasi</th>
                                <th class="py-3.5 px-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-slate-700 dark:text-slate-300">
                            <!-- Empty State -->
                            <tr v-if="!activities?.data || activities.data.length === 0">
                                <td :colspan="canValidateActivities ? 7 : 6" class="py-12 text-center text-slate-400">
                                    <div class="text-sm font-semibold">Tidak ada aktivitas yang sesuai dengan filter.</div>
                                    <p class="text-xs mt-1">Silakan sesuaikan filter bulan, status, atau kata kunci pencarian.</p>
                                </td>
                            </tr>

                            <!-- Row Entries -->
                            <tr v-for="act in activities?.data || []" :key="act.id"
                                class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition group">
                                <!-- Checkbox -->
                                <td v-if="canValidateActivities" class="py-4 px-4 text-center">
                                    <input
                                        type="checkbox"
                                        :value="act.id"
                                        v-model="selectedIds"
                                        :disabled="(act.status_validasi || '').toLowerCase() !== 'menunggu'"
                                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"
                                        :title="(act.status_validasi || '').toLowerCase() === 'menunggu' ? 'Centang untuk validasi massal' : 'Aktivitas sudah ' + (act.status_validasi || '').toLowerCase() + ', tidak dapat dipilih lagi'"
                                    />
                                </td>

                                <!-- Waktu & Tanggal -->
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 dark:text-slate-100">{{ formatDateIndo(act.tanggal) }}</div>
                                    <div class="text-[11px] text-slate-500 font-mono mt-0.5">{{ act.jam_mulai }} - {{ act.jam_selesai }} WIB</div>
                                    <div v-if="act.user" class="text-[11px] text-emerald-600 dark:text-emerald-400 font-medium line-clamp-1 mt-0.5">
                                        {{ act.user.nama_lengkap }}
                                    </div>
                                </td>

                                <!-- Uraian Tugas / Output -->
                                <td class="py-4 px-4 max-w-md">
                                    <div class="font-bold text-slate-900 dark:text-slate-100 line-clamp-1">
                                        {{ act.uraian.split('.')[0] }}
                                    </div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2 mt-0.5">
                                        {{ act.uraian }}
                                    </div>
                                    <div v-if="act.nama_unit" class="text-[10px] text-slate-400 mt-1 flex items-center gap-1">
                                        <span>Unit: {{ act.nama_unit }}</span>
                                        <span v-if="act.lokasi">• {{ act.lokasi }}</span>
                                    </div>
                                </td>

                                <!-- Kategori Pelayanan -->
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-lg text-xs font-medium bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 ring-1 ring-slate-200/60 dark:ring-slate-700">
                                        {{ act.kategori }}
                                    </span>
                                </td>

                                <!-- Volume -->
                                <td class="py-4 px-4 whitespace-nowrap font-medium text-slate-800 dark:text-slate-200">
                                    {{ act.no || '1 Laporan' }}
                                </td>

                                <!-- Status Validasi Pill matching screenshot -->
                                <td class="py-4 px-4 whitespace-nowrap">
                                    <span v-if="act.status_validasi === 'Menunggu'"
                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        {{ act.status_validasi }}
                                    </span>
                                    <span v-else-if="['Disetujui', 'Diterima'].includes(act.status_validasi)"
                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                        {{ act.status_validasi }}
                                    </span>
                                    <span v-else-if="act.status_validasi === 'Ditolak'"
                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-800">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                                        Ditolak
                                    </span>
                                </td>

                                <!-- Aksi Buttons -->
                                <td class="py-4 px-4 text-center whitespace-nowrap">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <!-- Detail Modal Trigger -->
                                        <button @click="openDetail(act)"
                                            type="button"
                                            title="Lihat Detail Aktivitas"
                                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-800 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>

                                        <!-- HANYA BISA MEMILIH JIKA STATUS MASIH MENUNGGU & BERWENANG VALIDASI -->
                                        <div v-if="canValidateActivities && act.status_validasi === 'Menunggu'" class="flex items-center gap-1">
                                            <!-- Quick Approve (Check) -->
                                            <button @click="quickValidateSingle(act, 'Diterima')"
                                                type="button"
                                                title="Setujui Aktivitas"
                                                class="p-1.5 rounded-lg text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950 transition cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                                                </svg>
                                            </button>

                                            <!-- Quick Reject (Cross) -->
                                            <button @click="openRejectPrompt(act)"
                                                type="button"
                                                title="Tolak Aktivitas"
                                                class="p-1.5 rounded-lg text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950 transition cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </button>
                                        </div>
                                        <span v-else-if="!canValidateActivities && act.status_validasi === 'Menunggu'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                            Menunggu
                                        </span>
                                        <span v-else-if="['Disetujui', 'Diterima'].includes(act.status_validasi)" class="text-xs font-bold text-emerald-600">
                                            {{ act.status_validasi }}
                                        </span>
                                        <span v-else-if="act.status_validasi === 'Ditolak'" class="text-xs font-bold text-rose-600">
                                            ✕ Ditolak
                                        </span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Adaptive Card Feed (Block on mobile, hidden on md+) -->
                <div class="block md:hidden p-3.5 space-y-3">
                    <!-- Mobile Select All Bar -->
                    <div v-if="canValidateActivities && pendingActivities.length > 0"
                        class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700 flex items-center justify-between text-xs">
                        <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-700 dark:text-slate-300">
                            <input
                                type="checkbox"
                                :checked="isAllSelected"
                                @change="toggleSelectAll"
                                class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer"
                            />
                            <span>Pilih Semua Menunggu ({{ pendingActivities.length }})</span>
                        </label>
                        <span class="text-[11px] font-mono text-slate-500">{{ selectedIds.length }} Terpilih</span>
                    </div>

                    <!-- Empty State Mobile -->
                    <div v-if="!activities?.data || activities.data.length === 0" class="py-10 text-center text-slate-400">
                        <div class="w-10 h-10 mx-auto rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mb-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                        </div>
                        <div class="text-sm font-semibold text-slate-700 dark:text-slate-300">Tidak ada aktivitas</div>
                        <p class="text-xs mt-1">Sesuaikan filter pencarian atau periode.</p>
                    </div>

                    <!-- Activity Card per Item -->
                    <div v-for="act in activities?.data || []" :key="'mob-' + act.id"
                        class="p-3.5 rounded-2xl border border-slate-200/90 dark:border-slate-800 bg-white dark:bg-slate-900 shadow-2xs space-y-2.5 transition active:bg-slate-50/50">
                        <!-- Top: Checkbox, Name, and Status Badge -->
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-start gap-2.5 min-w-0">
                                <input
                                    v-if="canValidateActivities"
                                    type="checkbox"
                                    :value="act.id"
                                    v-model="selectedIds"
                                    :disabled="(act.status_validasi || '').toLowerCase() !== 'menunggu'"
                                    class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer mt-1"
                                    :title="(act.status_validasi || '').toLowerCase() === 'menunggu' ? 'Pilih untuk validasi massal' : 'Sudah ' + (act.status_validasi || '').toLowerCase() + ', tidak dapat dipilih lagi'"
                                />
                                <div class="min-w-0">
                                    <div v-if="act.user" class="font-bold text-xs text-slate-900 dark:text-slate-100 truncate">
                                        {{ act.user.nama_lengkap }}
                                    </div>
                                    <div class="text-[10px] text-slate-500 font-mono mt-0.5">
                                        {{ formatDateIndo(act.tanggal) }} • {{ act.jam_mulai }} - {{ act.jam_selesai }}
                                    </div>
                                </div>
                            </div>

                            <!-- Status Badge -->
                            <span v-if="act.status_validasi === 'Menunggu'"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-400 border border-amber-200 dark:border-amber-800 flex-shrink-0">
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                Menunggu
                            </span>
                            <span v-else-if="['Disetujui', 'Diterima'].includes(act.status_validasi)"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800 flex-shrink-0">
                                ✓ {{ act.status_validasi }}
                            </span>
                            <span v-else-if="act.status_validasi === 'Ditolak'"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-400 border border-rose-200 dark:border-rose-800 flex-shrink-0">
                                ✕ Ditolak
                            </span>
                        </div>

                        <!-- Middle: Description & Category Tag -->
                        <div class="text-xs text-slate-700 dark:text-slate-300">
                            <div class="font-semibold text-slate-900 dark:text-slate-100 line-clamp-1">
                                {{ act.uraian.split('.')[0] }}
                            </div>
                            <p class="text-[11px] text-slate-600 dark:text-slate-400 mt-1 line-clamp-2 leading-relaxed">
                                {{ act.uraian }}
                            </p>
                            <div class="mt-2 flex items-center gap-2 flex-wrap text-[10px]">
                                <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 font-medium">
                                    {{ act.kategori }}
                                </span>
                                <span class="text-slate-400 font-mono">
                                    Vol: {{ act.no || '1 Laporan' }}
                                </span>
                                <span v-if="act.nama_unit" class="text-slate-400 truncate max-w-[140px]">
                                    Unit: {{ act.nama_unit }}
                                </span>
                            </div>
                        </div>

                        <!-- Bottom Action Controls -->
                        <div class="pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                            <button @click="openDetail(act)"
                                type="button"
                                class="px-3 py-1.5 rounded-xl text-xs font-semibold text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 transition flex items-center gap-1.5 active:scale-95">
                                <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <span>Lihat Detail</span>
                            </button>

                            <!-- Quick Validate Buttons (Only when Menunggu & Authorized) -->
                            <div v-if="canValidateActivities && act.status_validasi === 'Menunggu'" class="flex items-center gap-1.5">
                                <button @click="quickValidateSingle(act, 'Diterima')"
                                    type="button"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white transition shadow-2xs flex items-center gap-1 active:scale-95">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Setujui</span>
                                </button>
                                <button @click="openRejectPrompt(act)"
                                    type="button"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-rose-50 text-rose-600 hover:bg-rose-100 transition border border-rose-200 flex items-center gap-1 active:scale-95">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                    <span>Tolak</span>
                                </button>
                            </div>
                            <div v-else class="text-xs font-bold" :class="['Disetujui', 'Diterima'].includes(act.status_validasi) ? 'text-emerald-600' : (act.status_validasi === 'Ditolak' ? 'text-rose-600' : 'text-amber-600')">
                                {{ act.status_validasi || 'Status -' }}
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pagination Dinamis & Responsif: (<, 1, 2, 3, 4, ..., >) -->
                <div v-if="activities && (activities.total > 0 || (activities.links && activities.links.length > 3))"
                    class="p-4 sm:px-6 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-3.5 bg-slate-50/40 dark:bg-slate-850/40">
                    <div class="text-xs text-slate-500 dark:text-slate-400 font-medium text-center sm:text-left">
                        Menampilkan <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ activities.from || 1 }}</strong> -
                        <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ activities.to || activities.total }}</strong> dari
                        <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ formatNumber(activities.total) }}</strong> aktivitas
                    </div>

                    <div v-if="activities.links && activities.links.length > 3" class="flex items-center gap-1 sm:gap-1.5 flex-wrap justify-center">
                        <template v-for="(link, idx) in activities.links" :key="idx">
                            <!-- Tombol Previous (<) -->
                            <template v-if="isPrevPaginationLink(link, idx)">
                                <button v-if="activities.current_page > 1"
                                    @click="changePage(activities.current_page - 1)"
                                    type="button"
                                    title="Halaman Sebelumnya"
                                    aria-label="Halaman Sebelumnya"
                                    class="w-8 h-8 sm:w-8.5 sm:h-8.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-blue-400 transition flex items-center justify-center shadow-2xs active:scale-95 cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" /></svg>
                                </button>
                                <span v-else
                                    title="Halaman Sebelumnya (Nonaktif)"
                                    aria-disabled="true"
                                    class="w-8 h-8 sm:w-8.5 sm:h-8.5 rounded-xl border border-slate-100 dark:border-slate-800/60 bg-slate-50 dark:bg-slate-800/40 text-slate-300 dark:text-slate-600 flex items-center justify-center cursor-not-allowed select-none">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7" /></svg>
                                </span>
                            </template>

                            <!-- Tombol Next (>) -->
                            <template v-else-if="isNextPaginationLink(link, idx, activities.links.length)">
                                <button v-if="activities.current_page < activities.last_page"
                                    @click="changePage(activities.current_page + 1)"
                                    type="button"
                                    title="Halaman Berikutnya"
                                    aria-label="Halaman Berikutnya"
                                    class="w-8 h-8 sm:w-8.5 sm:h-8.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-blue-400 transition flex items-center justify-center shadow-2xs active:scale-95 cursor-pointer">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" /></svg>
                                </button>
                                <span v-else
                                    title="Halaman Berikutnya (Nonaktif)"
                                    aria-disabled="true"
                                    class="w-8 h-8 sm:w-8.5 sm:h-8.5 rounded-xl border border-slate-100 dark:border-slate-800/60 bg-slate-50 dark:bg-slate-800/40 text-slate-300 dark:text-slate-600 flex items-center justify-center cursor-not-allowed select-none">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7" /></svg>
                                </span>
                            </template>

                            <!-- Ellipsis (...) -->
                            <span v-else-if="isEllipsisPaginationLink(link)"
                                class="w-7 h-8 sm:w-8 sm:h-8.5 flex items-center justify-center text-slate-400 dark:text-slate-500 font-bold select-none text-xs">
                                ...
                            </span>

                            <!-- Angka Halaman (1, 2, 3, 4, ...) -->
                            <template v-else>
                                <!-- Halaman Aktif -->
                                <span v-if="link.active || Number(link.label) === activities.current_page"
                                    class="min-w-8 h-8 sm:min-w-8.5 sm:h-8.5 px-2.5 rounded-xl bg-blue-600 text-white font-bold text-xs flex items-center justify-center shadow-xs ring-2 ring-blue-500/20 select-none font-mono">
                                    {{ link.label }}
                                </span>
                                <!-- Halaman Dapat Diklik -->
                                <button v-else-if="link.url || Number(link.label)"
                                    @click="changePage(Number(link.label))"
                                    type="button"
                                    :title="`Buka Halaman ${link.label}`"
                                    class="min-w-8 h-8 sm:min-w-8.5 sm:h-8.5 px-2.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 hover:border-blue-400 transition text-xs font-semibold flex items-center justify-center font-mono shadow-2xs select-none active:scale-95 cursor-pointer">
                                    {{ link.label }}
                                </button>
                                <!-- Halaman Nonaktif / Cadangan -->
                                <span v-else
                                    class="min-w-8 h-8 sm:min-w-8.5 sm:h-8.5 px-2 rounded-xl text-slate-400 text-xs flex items-center justify-center font-mono">
                                    {{ link.label }}
                                </span>
                            </template>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <div v-else class="space-y-6 max-w-[1600px] mx-auto">
            <!-- QUICK ACTION SHORTCUTS FOR PJLP -->
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <Link :href="route('activity.index')"
                    class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-emerald-500 hover:shadow-md transition group select-none">
                    <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center group-hover:scale-110 transition mb-3">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                    </div>
                    <div class="font-bold text-xs sm:text-sm text-slate-900 dark:text-slate-100 group-hover:text-emerald-600">Catat Aktivitas</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Input uraian tugas harian</div>
                </Link>

                <Link :href="route('dinas-luar.index')"
                    class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-indigo-500 hover:shadow-md transition group select-none">
                    <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center group-hover:scale-110 transition mb-3">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    </div>
                    <div class="font-bold text-xs sm:text-sm text-slate-900 dark:text-slate-100 group-hover:text-indigo-600">Ajukan Dinas Luar</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">DL Awal, Akhir, & Penuh</div>
                </Link>

                <Link :href="route('attendance.index')"
                    class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-amber-500 hover:shadow-md transition group select-none">
                    <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center group-hover:scale-110 transition mb-3">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    </div>
                    <div class="font-bold text-xs sm:text-sm text-slate-900 dark:text-slate-100 group-hover:text-amber-600">Log Presensi</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Riwayat kehadiran bulanan</div>
                </Link>

                <Link :href="route('attendance.recap')"
                    class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 hover:border-purple-500 hover:shadow-md transition group select-none">
                    <div class="w-10 h-10 rounded-xl bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400 flex items-center justify-center group-hover:scale-110 transition mb-3">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>
                    </div>
                    <div class="font-bold text-xs sm:text-sm text-slate-900 dark:text-slate-100 group-hover:text-purple-600">Rekap Bulanan</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Capaian kinerja & honor</div>
                </Link>
            </div>

            <!-- NOTICE BANNER: PENGAJUAN DINAS LUAR MENUNGGU VERIFIKASI -->
            <div v-if="pendingDinasLuarCount > 0" class="p-4 rounded-2xl bg-gradient-to-r from-amber-50 to-orange-50 dark:from-amber-950/40 dark:to-orange-950/30 border border-amber-200/90 dark:border-amber-800/80 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-xs">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    </div>
                    <div>
                        <div class="font-bold text-xs sm:text-sm text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            <span>Ada {{ pendingDinasLuarCount }} Pengajuan Dinas Luar Menunggu Verifikasi Atasan</span>
                            <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                        </div>
                        <div class="text-[11px] text-slate-600 dark:text-slate-400 mt-0.5">
                            Pengajuan Dinas Luar Anda sedang dalam proses peninjauan dan persetujuan oleh Kepala Seksi.
                        </div>
                    </div>
                </div>
                <Link :href="route('dinas-luar.index', { status: 'Menunggu', bulan: 'all' })"
                    class="px-3.5 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs shrink-0 self-start sm:self-auto transition shadow-xs text-center">
                    Tinjau Pengajuan DL ({{ pendingDinasLuarCount }}) →
                </Link>
            </div>

            <!-- 4. PJLP 4 STATS METRIC GRID -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-slate-500 dark:text-slate-400 text-xs font-bold uppercase tracking-wider">Kehadiran (WFO)</span>
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                        </div>
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span class="text-3xl font-black text-slate-900 dark:text-slate-100">{{ attendanceStats?.total_hadir || 0 }}</span>
                        <span class="text-xs text-slate-400 font-medium">Hari</span>
                    </div>
                    <div class="mt-2 text-[11px] text-emerald-600 dark:text-emerald-400 font-medium">Bulan berjalan</div>
                </div>

                <Link :href="route('dinas-luar.index')" class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm hover:border-indigo-400 hover:shadow-md transition group block">
                    <div class="flex items-center justify-between">
                        <span class="text-indigo-600 dark:text-indigo-400 text-xs font-bold uppercase tracking-wider">Dinas Luar (DL)</span>
                        <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center group-hover:scale-110 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                        </div>
                    </div>
                    <div class="mt-3 flex items-baseline justify-between gap-2">
                        <div class="flex items-baseline gap-2">
                            <span class="text-3xl font-black text-indigo-600 dark:text-indigo-400">{{ (attendanceStats?.total_dl || 0) + (pendingDinasLuarCount || 0) }}</span>
                            <span class="text-xs text-slate-400 font-medium">Kegiatan</span>
                        </div>
                        <span v-if="pendingDinasLuarCount > 0" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                            {{ pendingDinasLuarCount }} Menunggu
                        </span>
                    </div>
                    <div class="mt-2 text-[11px] text-indigo-500 font-medium flex items-center justify-between">
                        <span>{{ attendanceStats?.total_dl || 0 }} Disetujui<span v-if="pendingDinasLuarCount > 0"> • {{ pendingDinasLuarCount }} Menunggu</span></span>
                        <span class="group-hover:translate-x-0.5 transition font-bold">Kelola DL →</span>
                    </div>
                </Link>

                <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-emerald-600 dark:text-emerald-400 text-xs font-bold uppercase tracking-wider">Tervalidasi</span>
                        <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        </div>
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span class="text-3xl font-black text-emerald-600 dark:text-emerald-400">{{ activityStats?.disetujui || 0 }}</span>
                        <span class="text-xs text-slate-400 font-medium">/ {{ activityStats?.total || 0 }} entri</span>
                    </div>
                    <div class="mt-2 text-[11px] text-slate-500 font-medium">Diterima atasan</div>
                </div>

                <div class="bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-sm">
                    <div class="flex items-center justify-between">
                        <span class="text-amber-600 dark:text-amber-400 text-xs font-bold uppercase tracking-wider">Menunggu Validasi</span>
                        <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                        </div>
                    </div>
                    <div class="mt-3 flex items-baseline gap-2">
                        <span class="text-3xl font-black text-amber-500">{{ (activityStats?.menunggu || 0) + (pendingDinasLuarCount || 0) }}</span>
                        <span class="text-xs text-slate-400 font-medium">Total</span>
                    </div>
                    <div class="mt-2 text-[11px] text-amber-600 dark:text-amber-400 font-medium">
                        {{ activityStats?.menunggu || 0 }} Aktivitas<span v-if="pendingDinasLuarCount > 0"> • {{ pendingDinasLuarCount }} Dinas Luar</span>
                    </div>
                </div>
            </div>

            <!-- 5. DIAGRAM BATANG: STATUS VALIDASI LAPORAN (REALTIME & DENGAN FILTER TAHUN & BULAN) -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 sm:p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm relative overflow-hidden">
                <!-- Loading overlay during filter refresh -->
                <div v-if="isRefreshing" class="absolute inset-0 bg-white/70 dark:bg-slate-900/70 backdrop-blur-xs flex items-center justify-center rounded-2xl z-20 transition">
                    <div class="flex items-center gap-2.5 px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-semibold shadow-xl border border-slate-700">
                        <svg class="w-4 h-4 animate-spin text-emerald-400" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                        </svg>
                        <span>Memperbarui data realtime...</span>
                    </div>
                </div>

                <!-- Header: Title, Realtime Status, & Filter Controls -->
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-slate-100 dark:border-slate-800">
                    <div>
                        <div class="flex items-center gap-2 mb-1 flex-wrap">
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800">
                                Diagram Batang
                            </span>
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/80">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Realtime Sinkron
                            </span>
                        </div>
                        <h4 class="text-base sm:text-lg font-black text-slate-900 dark:text-slate-100 flex items-center gap-2">
                            Status Validasi Laporan
                        </h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Rasio & perbandingan status verifikasi: <strong class="text-emerald-600 dark:text-emerald-400 font-semibold">Setuju</strong>, <strong class="text-rose-600 dark:text-rose-400 font-semibold">Ditolak</strong>, dan <strong class="text-amber-500 dark:text-amber-400 font-semibold">Menunggu</strong> (Periode: {{ currentMonthLabel || 'Semua Bulan' }})
                        </p>
                    </div>

                    <!-- Filter Controls (Tahun & Bulan) -->
                    <div class="flex items-center gap-2 flex-wrap sm:flex-nowrap">
                        <!-- Filter Bulan -->
                        <div class="flex items-center gap-1 bg-slate-50 dark:bg-slate-800/80 p-1 rounded-xl border border-slate-200 dark:border-slate-700">
                            <span class="text-[11px] font-bold text-slate-400 px-2">Bulan:</span>
                            <select
                                v-model="selectedMonth"
                                @change="applyFilters"
                                class="text-xs font-bold rounded-lg border-0 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-2.5 shadow-2xs focus:ring-2 focus:ring-emerald-500 cursor-pointer"
                            >
                                <option value="all">Semua Bulan (1 Tahun)</option>
                                <option value="1">Januari</option>
                                <option value="2">Februari</option>
                                <option value="3">Maret</option>
                                <option value="4">April</option>
                                <option value="5">Mei</option>
                                <option value="6">Juni</option>
                                <option value="7">Juli</option>
                                <option value="8">Agustus</option>
                                <option value="9">September</option>
                                <option value="10">Oktober</option>
                                <option value="11">November</option>
                                <option value="12">Desember</option>
                            </select>
                        </div>

                        <!-- Filter Tahun -->
                        <div class="flex items-center gap-1 bg-slate-50 dark:bg-slate-800/80 p-1 rounded-xl border border-slate-200 dark:border-slate-700">
                            <span class="text-[11px] font-bold text-slate-400 px-2">Tahun:</span>
                            <select
                                v-model="selectedYear"
                                @change="applyFilters"
                                class="text-xs font-bold rounded-lg border-0 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 py-1.5 px-2.5 shadow-2xs focus:ring-2 focus:ring-emerald-500 cursor-pointer"
                            >
                                <option v-for="yr in (availableYears && availableYears.length ? availableYears : [2024, 2025, 2026, 2027])" :key="yr" :value="yr">
                                    {{ yr }}
                                </option>
                            </select>
                        </div>

                        <!-- Total Entri Counter -->
                        <div class="px-3 py-2 rounded-xl bg-slate-900 text-white dark:bg-slate-800 font-mono text-xs font-bold whitespace-nowrap shadow-xs">
                            <span class="text-slate-400 font-sans font-normal text-[11px] mr-1">Total:</span>
                            <span>{{ formatNumber(activityStats?.total || 0) }}</span>
                        </div>
                    </div>
                </div>

                <!-- DIAGRAM BATANG (BAR CHART) 1 DIAGRAM DENGAN 3 WARNA -->
                <div class="mt-4">
                    <!-- Chart Graphic Stage Container -->
                    <div class="relative w-full max-w-2xl mx-auto pt-16 pb-2 px-4 sm:px-10">
                        <!-- Chart Grid Track Area (Fixed height for exact 0-100% scaling) -->
                        <div class="relative w-full h-60 sm:h-64 border-b-2 border-slate-300 dark:border-slate-700">
                            <!-- Horizontal Grid Lines -->
                            <div class="absolute inset-x-0 top-0 border-b border-dashed border-slate-200 dark:border-slate-800 pointer-events-none">
                                <span class="absolute -top-3.5 left-0 text-[10px] font-mono font-medium text-slate-400 dark:text-slate-500">100% Max</span>
                            </div>
                            <div class="absolute inset-x-0 top-1/2 border-b border-dashed border-slate-200 dark:border-slate-800 pointer-events-none">
                                <span class="absolute -top-3.5 left-0 text-[10px] font-mono font-medium text-slate-400 dark:text-slate-500">50%</span>
                            </div>
                            <div class="absolute left-0 bottom-0 pointer-events-none">
                                <span class="absolute -top-3.5 left-0 text-[10px] font-mono font-medium text-slate-400 dark:text-slate-500">0</span>
                            </div>

                            <!-- 3 Batang (Bars): Setuju, Menunggu, Ditolak -->
                            <div class="absolute inset-0 flex items-end justify-around gap-4 sm:gap-10 z-10 px-6 sm:px-12">
                                <!-- 1. Batang Setuju (Hijau) -->
                                <div class="flex-1 flex flex-col items-center justify-end h-full relative group">
                                    <!-- Bar Column Container with dynamic percentage height -->
                                    <div
                                        class="w-full max-w-[72px] sm:max-w-[108px] relative transition-all duration-700 ease-out flex flex-col justify-end"
                                        :style="{
                                            height: persenDisetujui > 0
                                                ? `${persenDisetujui}%`
                                                : (activityStats?.disetujui > 0 ? '3%' : '3px')
                                        }"
                                    >
                                        <!-- Floating Callout Badge Above Bar -->
                                        <div class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 flex flex-col items-center pointer-events-none transition-transform duration-300 group-hover:-translate-y-1 w-max">
                                            <div class="flex items-baseline gap-1">
                                                <span class="text-base sm:text-xl font-black text-emerald-600 dark:text-emerald-400 font-mono">
                                                    {{ formatNumber(activityStats?.disetujui || 0) }}
                                                </span>
                                                <span class="text-[10px] text-slate-400 font-medium">entri</span>
                                            </div>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800 shadow-2xs">
                                                {{ persenDisetujui }}%
                                            </span>
                                        </div>

                                        <!-- The Vertical Bar (Hijau - Emerald) -->
                                        <div
                                            class="w-full h-full rounded-t-2xl bg-gradient-to-t from-emerald-600 via-emerald-500 to-emerald-400 shadow-md shadow-emerald-500/25 transition-all duration-300 group-hover:brightness-110 relative overflow-hidden"
                                            :class="persenDisetujui === 0 && !activityStats?.disetujui ? 'opacity-35' : ''"
                                        >
                                            <!-- Glossy top highlight cap -->
                                            <div class="w-full h-2 bg-white/40 rounded-t-2xl"></div>
                                            <div class="absolute inset-0 bg-white/5 opacity-0 group-hover:opacity-100 transition-opacity"></div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 2. Batang Menunggu (Kuning / Amber) -->
                                <div class="flex-1 flex flex-col items-center justify-end h-full relative group">
                                    <!-- Bar Column Container with dynamic percentage height -->
                                    <div
                                        class="w-full max-w-[72px] sm:max-w-[108px] relative transition-all duration-700 ease-out flex flex-col justify-end"
                                        :style="{
                                            height: persenMenunggu > 0
                                                ? `${persenMenunggu}%`
                                                : (activityStats?.menunggu > 0 ? '3%' : '3px')
                                        }"
                                    >
                                        <!-- Floating Callout Badge Above Bar -->
                                        <div class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 flex flex-col items-center pointer-events-none transition-transform duration-300 group-hover:-translate-y-1 w-max">
                                            <div class="flex items-baseline gap-1">
                                                <span class="text-base sm:text-xl font-black text-amber-500 dark:text-amber-400 font-mono">
                                                    {{ formatNumber(activityStats?.menunggu || 0) }}
                                                </span>
                                                <span class="text-[10px] text-slate-400 font-medium">entri</span>
                                            </div>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300 dark:border-amber-800 shadow-2xs">
                                                {{ persenMenunggu }}%
                                            </span>
                                        </div>

                                        <!-- The Vertical Bar (Kuning - Amber) -->
                                        <div
                                            class="w-full h-full rounded-t-2xl bg-gradient-to-t from-amber-600 via-amber-500 to-amber-400 shadow-md shadow-amber-500/25 transition-all duration-300 group-hover:brightness-110 relative overflow-hidden"
                                            :class="persenMenunggu === 0 && !activityStats?.menunggu ? 'opacity-35' : ''"
                                        >
                                            <!-- Glossy top highlight cap -->
                                            <div class="w-full h-2 bg-white/40 rounded-t-2xl"></div>
                                            <div class="absolute inset-0 bg-white/5 opacity-0 group-hover:opacity-100 transition-opacity"></div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 3. Batang Ditolak (Merah - Rose) -->
                                <div class="flex-1 flex flex-col items-center justify-end h-full relative group">
                                    <!-- Bar Column Container with dynamic percentage height -->
                                    <div
                                        class="w-full max-w-[72px] sm:max-w-[108px] relative transition-all duration-700 ease-out flex flex-col justify-end"
                                        :style="{
                                            height: persenDitolak > 0
                                                ? `${persenDitolak}%`
                                                : (activityStats?.ditolak > 0 ? '3%' : '3px')
                                        }"
                                    >
                                        <!-- Floating Callout Badge Above Bar -->
                                        <div class="absolute bottom-full mb-2 left-1/2 -translate-x-1/2 flex flex-col items-center pointer-events-none transition-transform duration-300 group-hover:-translate-y-1 w-max">
                                            <div class="flex items-baseline gap-1">
                                                <span class="text-base sm:text-xl font-black text-rose-600 dark:text-rose-400 font-mono">
                                                    {{ formatNumber(activityStats?.ditolak || 0) }}
                                                </span>
                                                <span class="text-[10px] text-slate-400 font-medium">entri</span>
                                            </div>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300 border border-rose-300 dark:border-rose-800 shadow-2xs">
                                                {{ persenDitolak }}%
                                            </span>
                                        </div>

                                        <!-- The Vertical Bar (Merah - Rose) -->
                                        <div
                                            class="w-full h-full rounded-t-2xl bg-gradient-to-t from-rose-600 via-rose-500 to-rose-400 shadow-md shadow-rose-500/25 transition-all duration-300 group-hover:brightness-110 relative overflow-hidden"
                                            :class="persenDitolak === 0 && !activityStats?.ditolak ? 'opacity-35' : ''"
                                        >
                                            <!-- Glossy top highlight cap -->
                                            <div class="w-full h-2 bg-white/40 rounded-t-2xl"></div>
                                            <div class="absolute inset-0 bg-white/5 opacity-0 group-hover:opacity-100 transition-opacity"></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- X-Axis Labels & Legend Indicators -->
                    <div class="w-full max-w-2xl mx-auto grid grid-cols-3 gap-2 sm:gap-6 pt-3 text-center">
                        <!-- Label 1: Setuju -->
                        <div class="flex flex-col items-center">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-bold">
                                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                                <span>Setuju</span>
                            </div>
                            <span class="text-[10px] text-slate-400 mt-1">Tervalidasi Atasan</span>
                        </div>

                        <!-- Label 2: Menunggu -->
                        <div class="flex flex-col items-center">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 text-xs font-bold">
                                <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                <span>Menunggu</span>
                            </div>
                            <span class="text-[10px] text-slate-400 mt-1">Dalam Proses Review</span>
                        </div>

                        <!-- Label 3: Ditolak -->
                        <div class="flex flex-col items-center">
                            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs font-bold">
                                <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                                <span>Ditolak</span>
                            </div>
                            <span class="text-[10px] text-slate-400 mt-1">Perlu Revisi Uraian</span>
                        </div>
                    </div>
                </div>

                <!-- 12-Month Grouped Breakdown (Displayed when 'Semua Bulan' or as quick comparison) -->
                <div v-if="pjlpMonthlyStats && pjlpMonthlyStats.length > 0" class="mt-6 pt-5 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            <span class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                                Rincian Tren 12 Bulan (T.A {{ selectedYear }})
                            </span>
                        </div>
                        <span class="text-[11px] text-slate-400">Klik salah satu bulan untuk memfilter data realtime</span>
                    </div>

                    <div class="grid grid-cols-3 sm:grid-cols-6 lg:grid-cols-12 gap-2">
                        <div
                            v-for="m in pjlpMonthlyStats"
                            :key="m.bulan"
                            @click="selectedMonth = String(m.bulan); applyFilters();"
                            class="p-2 rounded-xl border text-center transition cursor-pointer group select-none"
                            :class="selectedMonth === String(m.bulan)
                                ? 'bg-emerald-50/80 border-emerald-400 dark:bg-emerald-950/40 dark:border-emerald-700 ring-2 ring-emerald-500/20 shadow-xs'
                                : 'bg-slate-50/70 dark:bg-slate-800/40 border-slate-200/80 dark:border-slate-700 hover:border-emerald-300 dark:hover:border-emerald-700'"
                        >
                            <div class="text-[10px] font-bold text-slate-700 dark:text-slate-300 group-hover:text-emerald-600">
                                {{ m.label }}
                            </div>
                            <div class="text-[11px] font-black font-mono mt-0.5 text-slate-900 dark:text-slate-100">
                                {{ m.total }}
                            </div>

                            <!-- 3 Mini Colored Bars per Month: Setuju (Hijau), Menunggu (Kuning), Ditolak (Merah) -->
                            <div class="mt-1.5 flex items-end justify-center gap-0.5 h-6">
                                <div
                                    class="w-1.5 rounded-t-xs bg-emerald-500"
                                    :style="{ height: `${Math.max(2, Math.min(100, (m.disetujui / maxPjlpMonthlyVolume) * 100))}%` }"
                                    :title="`Setuju: ${m.disetujui}`"
                                ></div>
                                <div
                                    class="w-1.5 rounded-t-xs bg-amber-500"
                                    :style="{ height: `${Math.max(2, Math.min(100, (m.menunggu / maxPjlpMonthlyVolume) * 100))}%` }"
                                    :title="`Menunggu: ${m.menunggu}`"
                                ></div>
                                <div
                                    class="w-1.5 rounded-t-xs bg-rose-500"
                                    :style="{ height: `${Math.max(2, Math.min(100, (m.ditolak / maxPjlpMonthlyVolume) * 100))}%` }"
                                    :title="`Ditolak: ${m.ditolak}`"
                                ></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 6. DUAL FEED SECTION: RECENT ACTIVITIES & RECENT DINAS LUAR -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Feed 1: Aktivitas Terbaru -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Aktivitas Terbaru Anda</h3>
                            </div>
                            <Link :href="route('activity.index')" class="text-xs font-bold text-emerald-600 hover:text-emerald-700">
                                Lihat Semua →
                            </Link>
                        </div>

                        <!-- Empty state -->
                        <div v-if="!recentActivities || recentActivities.length === 0" class="py-8 text-center text-slate-400 text-xs">
                            <p class="font-medium">Belum ada aktivitas tercatat bulan ini.</p>
                            <Link :href="route('activity.index')" class="inline-block mt-2 text-emerald-600 font-bold hover:underline">
                                + Tambah Aktivitas Pertama
                            </Link>
                        </div>

                        <!-- Activity List -->
                        <div v-else class="space-y-3">
                            <div v-for="act in recentActivities" :key="act.id"
                                class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800 flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-bold text-xs text-slate-900 dark:text-slate-100">{{ formatDateIndo(act.tanggal) }}</span>
                                        <span class="text-[10px] text-slate-400 font-mono">{{ act.jam_mulai }} - {{ act.jam_selesai }}</span>
                                        <span class="px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-200/70 dark:bg-slate-700 text-slate-700 dark:text-slate-300">
                                            {{ act.kategori }}
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-600 dark:text-slate-300 mt-1 line-clamp-2 leading-relaxed">
                                        {{ act.uraian }}
                                    </p>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold flex-shrink-0"
                                    :class="{
                                        'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800': ['Disetujui', 'Diterima'].includes(act.status_validasi),
                                        'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800': act.status_validasi === 'Menunggu',
                                        'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800': act.status_validasi === 'Ditolak',
                                    }">
                                    {{ act.status_validasi }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Feed 2: Riwayat Dinas Luar Terbaru -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl p-6 border border-slate-200/80 dark:border-slate-800 shadow-sm flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-4">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
                                <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Riwayat Dinas Luar (DL)</h3>
                            </div>
                            <Link :href="route('dinas-luar.index')" class="text-xs font-bold text-indigo-600 hover:text-indigo-700">
                                Kelola DL →
                            </Link>
                        </div>

                        <!-- Empty state -->
                        <div v-if="!recentDinasLuar || recentDinasLuar.length === 0" class="py-8 text-center text-slate-400 text-xs">
                            <p class="font-medium">Belum ada riwayat pengajuan Dinas Luar.</p>
                            <Link :href="route('dinas-luar.index')" class="inline-block mt-2 text-indigo-600 font-bold hover:underline">
                                + Ajukan Dinas Luar
                            </Link>
                        </div>

                        <!-- Dinas Luar List -->
                        <div v-else class="space-y-3">
                            <div v-for="dl in recentDinasLuar" :key="dl.id"
                                class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800 flex items-start justify-between gap-3">
                                <div class="flex items-start gap-3 min-w-0 flex-1">
                                    <!-- Thumbnail Swafoto Dinas Luar (Dapat Diklik) -->
                                    <button
                                        v-if="dl.foto"
                                        type="button"
                                        @click="previewPhotoUrl = formatPhotoUrl(dl.foto)"
                                        class="w-12 h-12 rounded-lg overflow-hidden border border-slate-200 dark:border-slate-700 shadow-xs hover:ring-2 hover:ring-indigo-500 hover:opacity-90 transition block shrink-0 cursor-pointer group relative"
                                        title="Klik untuk melihat foto swafoto ukuran penuh"
                                    >
                                        <img :src="formatPhotoUrl(dl.foto)" alt="Foto DL" class="w-full h-full object-cover group-hover:scale-110 transition duration-200" />
                                        <div class="absolute inset-0 bg-black/25 flex items-center justify-center opacity-0 group-hover:opacity-100 transition duration-200">
                                            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </div>
                                    </button>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-2">
                                            <span class="font-bold text-xs text-slate-900 dark:text-slate-100">{{ formatDateIndo(dl.waktu) }}{{ dl.tipe === 'CUTI' && dl.tanggal_selesai ? ` s.d. ${formatDateIndo(dl.tanggal_selesai)}` : '' }}</span>
                                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300">
                                                {{ dl.tipe || 'Dinas Luar' }}
                                            </span>
                                        </div>
                                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-1 line-clamp-1">
                                            {{ dl.alamat || dl.lokasi || 'Lokasi Penugasan Lapangan' }}
                                        </p>
                                        <div v-if="dl.keterangan" class="text-[11px] text-slate-400 mt-0.5 line-clamp-1">
                                            {{ dl.keterangan }}
                                        </div>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold flex-shrink-0"
                                    :class="{
                                        'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200': dl.status_verifikasi === 'Disetujui',
                                        'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200': dl.status_verifikasi === 'Menunggu',
                                        'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200': dl.status_verifikasi === 'Ditolak',
                                    }">
                                    {{ dl.status_verifikasi || 'Menunggu' }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- MODAL: DETAIL & VERIFIKASI AKTIVITAS -->
        <!-- ============================================================== -->
        <div v-if="showDetailModal && selectedActivity"
            class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
            <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-2xl w-full border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden animate-in fade-in zoom-in-95 duration-200">
                <!-- Modal Header -->
                <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-slate-50/50 dark:bg-slate-800/40">
                    <div>
                        <h4 class="font-bold text-base text-slate-900 dark:text-slate-100">Detail Aktivitas Pegawai</h4>
                        <p class="text-xs text-slate-500">Nomor: {{ selectedActivity.no || 'Entri Harian' }} • {{ formatDateIndo(selectedActivity.tanggal) }}</p>
                    </div>
                    <button @click="showDetailModal = false" class="p-1 rounded-lg text-slate-400 hover:text-slate-600">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <!-- Modal Body -->
                <div class="p-6 space-y-4 text-xs">
                    <!-- Staff Info Card -->
                    <div class="p-4 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/80 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-emerald-600 text-white font-extrabold flex items-center justify-center text-sm shadow-sm">
                                {{ selectedActivity.user?.nama_lengkap ? selectedActivity.user.nama_lengkap.slice(0, 2).toUpperCase() : 'PJ' }}
                            </div>
                            <div>
                                <div class="font-bold text-sm text-slate-900 dark:text-slate-100">{{ selectedActivity.user?.nama_lengkap }}</div>
                                <div class="text-slate-500">{{ selectedActivity.user?.posisi_pekerjaan || 'PJLP Kominfotik' }} • {{ selectedActivity.user?.seksi }}</div>
                            </div>
                        </div>
                        <span v-if="['Disetujui', 'Diterima'].includes(selectedActivity.status_validasi)" class="px-2.5 py-1 rounded-lg font-bold text-[11px] bg-emerald-50 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300 ring-1 ring-emerald-300/40">
                            {{ selectedActivity.status_validasi }}
                        </span>
                        <span v-else-if="selectedActivity.status_validasi === 'Menunggu'" class="px-2.5 py-1 rounded-lg font-bold text-[11px] bg-amber-50 text-amber-700 dark:bg-amber-950 dark:text-amber-300 ring-1 ring-amber-300/40">
                            {{ selectedActivity.status_validasi }}
                        </span>
                        <span v-else-if="selectedActivity.status_validasi === 'Ditolak'" class="px-2.5 py-1 rounded-lg font-bold text-[11px] bg-rose-50 text-rose-700 dark:bg-rose-950 dark:text-rose-300 ring-1 ring-rose-300/40">
                            ✕ Ditolak
                        </span>
                        <span v-else class="px-2.5 py-1 rounded-lg font-bold text-[11px] bg-slate-50 text-slate-700 dark:bg-slate-800 dark:text-slate-300">
                            {{ selectedActivity.status_validasi || 'Status -' }}
                        </span>
                    </div>

                    <!-- Meta Grid -->
                    <div class="grid grid-cols-2 gap-3 text-xs">
                        <div class="p-3 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div class="text-slate-400 text-[10px] uppercase font-bold">Waktu Pelaksanaan</div>
                            <div class="font-bold text-slate-800 dark:text-slate-200 mt-0.5">{{ selectedActivity.jam_mulai }} - {{ selectedActivity.jam_selesai }} WIB</div>
                        </div>
                        <div class="p-3 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div class="text-slate-400 text-[10px] uppercase font-bold">Kategori Pelayanan</div>
                            <div class="font-bold text-slate-800 dark:text-slate-200 mt-0.5">{{ selectedActivity.kategori }}</div>
                        </div>
                        <div class="p-3 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div class="text-slate-400 text-[10px] uppercase font-bold">Lokasi / Unit Kerja</div>
                            <div class="font-bold text-slate-800 dark:text-slate-200 mt-0.5">{{ selectedActivity.nama_unit || selectedActivity.lokasi }}</div>
                        </div>
                        <div class="p-3 rounded-lg bg-slate-50 dark:bg-slate-800/40 border border-slate-100 dark:border-slate-800">
                            <div class="text-slate-400 text-[10px] uppercase font-bold">Status Saat Ini</div>
                            <div class="font-bold text-slate-800 dark:text-slate-200 mt-0.5">{{ selectedActivity.status_validasi }}</div>
                        </div>
                    </div>

                    <!-- Task Description -->
                    <div>
                        <label class="text-slate-500 font-bold block mb-1">Uraian Tugas & Hasil Capaian:</label>
                        <div class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-100 dark:border-slate-700/80 text-slate-800 dark:text-slate-200 whitespace-pre-line leading-relaxed">
                            {{ selectedActivity.uraian }}
                        </div>
                    </div>

                    <!-- Rejection Reason if any -->
                    <div v-if="selectedActivity.catatan" class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900 text-rose-800 dark:text-rose-200">
                        <strong>Catatan Verifikator:</strong> {{ selectedActivity.catatan }}
                    </div>
                </div>

                <!-- Modal Actions -->
                <div class="px-6 py-4 bg-slate-50/50 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <button @click="showDetailModal = false" type="button" class="px-4 py-2 rounded-xl text-slate-600 dark:text-slate-400 font-bold hover:bg-slate-200 dark:hover:bg-slate-800 text-xs">
                        Tutup
                    </button>
                    <div class="flex items-center gap-2">
                        <template v-if="canValidateActivities && selectedActivity.status_validasi === 'Menunggu'">
                            <button @click="openRejectPrompt(selectedActivity)" type="button" class="px-4 py-2 rounded-xl bg-rose-600 text-white font-bold hover:bg-rose-500 text-xs transition shadow-sm cursor-pointer">
                                ✕ Tolak
                            </button>
                                <button @click="quickValidateSingle(selectedActivity, 'Diterima')" type="button" class="px-4 py-2 rounded-xl bg-emerald-600 text-white font-bold hover:bg-emerald-500 text-xs transition shadow-sm cursor-pointer">
                                ✓ Setujui & Validasi
                            </button>
                        </template>
                        <span v-else-if="!canValidateActivities && selectedActivity.status_validasi === 'Menunggu'" class="inline-flex items-center gap-1.5 text-xs font-bold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/60 px-3 py-1.5 rounded-xl border border-amber-200 dark:border-amber-800">
                            <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                            Status: Menunggu Validasi Kasi
                        </span>
                        <span v-else-if="['Disetujui', 'Diterima'].includes(selectedActivity.status_validasi)" class="text-xs font-bold text-emerald-600 flex items-center gap-1">
                            {{ selectedActivity.status_validasi }} (Terkunci)
                        </span>
                        <span v-else-if="selectedActivity.status_validasi === 'Ditolak'" class="text-xs font-bold text-rose-600 flex items-center gap-1">
                            ✕ Telah Ditolak (Menunggu Revisi PJLP)
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- MODAL: REJECT REASON PROMPT -->
        <!-- ============================================================== -->
        <div v-if="showRejectModal && selectedActivity"
            class="fixed inset-0 z-50 overflow-y-auto flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
            <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-md w-full border border-slate-200 dark:border-slate-800 shadow-2xl p-6 space-y-4">
                <div class="flex items-center justify-between">
                    <h4 class="font-bold text-base text-rose-600 flex items-center gap-2">
                        <span>Alasan Penolakan Aktivitas</span>
                    </h4>
                    <button @click="showRejectModal = false" class="text-slate-400 hover:text-slate-600">✕</button>
                </div>
                <p class="text-xs text-slate-500">
                    Berikan alasan yang jelas agar PJLP dapat melakukan perbaikan entri laporan pekerjaannya.
                </p>

                <!-- Quick reason presets -->
                <div class="space-y-1.5 text-xs">
                    <label class="text-[11px] font-bold text-slate-400 uppercase">Pilih Template Alasan:</label>
                    <div class="space-y-1">
                        <button v-for="preset in [
                            'Dokumentasi checklist / lampiran tidak lengkap',
                            'Uraian tugas tidak memenuhi standar KAK',
                            'Jam pelaksanaan tumpang tindih dengan agenda lain',
                            'Volume output tidak sesuai dengan realisasi',
                        ]" :key="preset"
                            @click="rejectReasonPreset = preset; rejectionNote = preset"
                            type="button"
                            class="block w-full text-left px-3 py-1.5 rounded-lg border text-xs transition"
                            :class="rejectionNote === preset ? 'border-rose-500 bg-rose-50 text-rose-700 font-bold' : 'border-slate-200 text-slate-600 hover:bg-slate-50'">
                            {{ preset }}
                        </button>
                    </div>
                </div>

                <!-- Custom Note -->
                <div>
                    <label class="text-[11px] font-bold text-slate-400 uppercase block mb-1">Catatan Tambahan:</label>
                    <textarea v-model="rejectionNote" rows="3" placeholder="Tuliskan catatan detail penolakan..." class="w-full text-xs rounded-xl border-slate-200 dark:border-slate-700 dark:bg-slate-800 focus:ring-rose-500"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button @click="showRejectModal = false" type="button" class="px-3.5 py-2 rounded-xl text-xs font-semibold text-slate-500 hover:bg-slate-100">
                        Batal
                    </button>
                    <button @click="submitRejectWithReason" type="button" class="px-4 py-2 rounded-xl text-xs font-bold bg-rose-600 text-white hover:bg-rose-500 shadow-sm">
                        Konfirmasi Tolak
                    </button>
                </div>
            </div>
        </div>

        <!-- ============================================================== -->
        <!-- MODAL PREVIEW FOTO FULLSCREEN (DAPAT DIKLIK)                  -->
        <!-- ============================================================== -->
        <div
            v-if="previewPhotoUrl"
            class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-6 bg-black/90 backdrop-blur-md cursor-pointer select-none"
            @click="previewPhotoUrl = null"
        >
            <div class="relative max-w-4xl max-h-[94vh] flex flex-col items-center justify-center" @click.stop>
                <img
                    :src="previewPhotoUrl"
                    alt="Foto Swafoto Lapangan"
                    class="max-w-full max-h-[82vh] object-contain shadow-2xl block rounded-xl border border-white/15"
                />
                <div class="mt-3 flex items-center gap-2">
                    <a
                        :href="previewPhotoUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="px-4 py-2 rounded-xl bg-white/20 hover:bg-white/30 text-white text-xs font-bold backdrop-blur-xs transition flex items-center gap-1.5 cursor-pointer shadow-md"
                        title="Buka atau unduh file resolusi penuh di tab baru"
                    >
                        <span>Buka / Unduh Resolusi Asli</span>
                    </a>
                    <button
                        type="button"
                        @click="previewPhotoUrl = null"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold shadow-md transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <span>Tutup Pratinjau</span>
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
