<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import {
    Calendar as CalendarIcon,
    ChevronLeft,
    ChevronRight,
    Clock,
    CheckCircle2,
    AlertTriangle,
    Cake,
    PartyPopper,
    Users,
    Sparkles,
    X,
    MessageCircle,
    Eye,
    Briefcase,
    CalendarCheck,
    CalendarDays,
    Info,
} from 'lucide-vue-next';

const props = defineProps({
    role: { type: String, required: true },
    seksi: { type: String, default: '' },
    selectedMonth: { type: Number, required: true },
    selectedYear: { type: Number, required: true },
    dataAktivitasSudahValidasi: { type: Array, default: () => [] },
    dataAktivitasBelumValidasi: { type: Array, default: () => [] },
    dataAstik: { type: Array, default: () => [] },
    dataKip: { type: Array, default: () => [] },
    dataId: { type: Array, default: () => [] },
    dataTu: { type: Array, default: () => [] },
    dataAstikBelum: { type: Array, default: () => [] },
    dataKipBelum: { type: Array, default: () => [] },
    dataIdBelum: { type: Array, default: () => [] },
    dataTuBelum: { type: Array, default: () => [] },
    dataUltah: { type: Array, default: () => [] },
    reminderList: { type: Array, default: () => [] },
    pjlpCutoffMessage: { type: String, default: '' },
    holidayDates: { type: Object, default: () => ({}) },
    holidayPulledAt: { type: String, default: null },
    leaveRequests: { type: Array, default: () => [] },
});

// State
const filterType = ref('all'); // 'all', 'validated', 'pending', 'birthday'
const visibleLeaveRequests = computed(() => {
    if (filterType.value === 'validated') {
        return props.leaveRequests.filter(item => item.status === 'Disetujui');
    }
    if (filterType.value === 'pending') {
        return props.leaveRequests.filter(item => item.status === 'Menunggu');
    }
    return filterType.value === 'birthday' ? [] : props.leaveRequests;
});
const seksiFilter = ref('all'); // 'all', 'Astik', 'KIP', 'ID', 'Tata Usaha'
const activeModalBirthday = ref(null);
const activeDateDetail = ref(null);

// Month names in Indonesian
const monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const dayNames = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

// Realtime Today check
const now = new Date();
const todayString = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;

// Days left in current month calculation for PJLP
const daysLeftInMonth = computed(() => {
    const end = new Date(props.selectedYear, props.selectedMonth, 0);
    const diff = Math.ceil((end - now) / (1000 * 60 * 60 * 24));
    return diff > 0 ? diff : 0;
});

// Fast lookup map for activities
const mapSudah = computed(() => {
    const m = {};
    props.dataAktivitasSudahValidasi.forEach(item => {
        m[item.tanggal] = item.jumlah_aktivitas;
    });
    return m;
});

const mapBelum = computed(() => {
    const m = {};
    props.dataAktivitasBelumValidasi.forEach(item => {
        m[item.tanggal] = item.jumlah_aktivitas;
    });
    return m;
});

// Rekap Kasudin / Superadmin
const mapAstik = computed(() => {
    const m = {};
    props.dataAstik.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});
const mapKip = computed(() => {
    const m = {};
    props.dataKip.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});
const mapId = computed(() => {
    const m = {};
    props.dataId.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});
const mapTu = computed(() => {
    const m = {};
    props.dataTu.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});

const mapAstikBelum = computed(() => {
    const m = {};
    props.dataAstikBelum.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});
const mapKipBelum = computed(() => {
    const m = {};
    props.dataKipBelum.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});
const mapIdBelum = computed(() => {
    const m = {};
    props.dataIdBelum.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});
const mapTuBelum = computed(() => {
    const m = {};
    props.dataTuBelum.forEach(item => { m[item.tanggal] = item.jumlah_aktivitas; });
    return m;
});

// Group birthdays by 'MM-DD'
const mapUltahByMonthDay = computed(() => {
    const m = {};
    props.dataUltah.forEach(user => {
        if (!m[user.bulan_tanggal]) {
            m[user.bulan_tanggal] = [];
        }
        m[user.bulan_tanggal].push(user);
    });
    return m;
});

// Month summary counts
const monthlyTotals = computed(() => {
    let totalSudah = 0;
    let totalBelum = 0;

    if (['PJLP', 'Kasi'].includes(props.role)) {
        props.dataAktivitasSudahValidasi.forEach(i => totalSudah += (i.jumlah_aktivitas || 0));
        props.dataAktivitasBelumValidasi.forEach(i => totalBelum += (i.jumlah_aktivitas || 0));
    } else {
        props.dataAstik.forEach(i => totalSudah += (i.jumlah_aktivitas || 0));
        props.dataKip.forEach(i => totalSudah += (i.jumlah_aktivitas || 0));
        props.dataId.forEach(i => totalSudah += (i.jumlah_aktivitas || 0));
        props.dataTu.forEach(i => totalSudah += (i.jumlah_aktivitas || 0));

        props.dataAstikBelum.forEach(i => totalBelum += (i.jumlah_aktivitas || 0));
        props.dataKipBelum.forEach(i => totalBelum += (i.jumlah_aktivitas || 0));
        props.dataIdBelum.forEach(i => totalBelum += (i.jumlah_aktivitas || 0));
        props.dataTuBelum.forEach(i => totalBelum += (i.jumlah_aktivitas || 0));
    }

    // Ultah di bulan terpilih
    const targetMonthPrefix = String(props.selectedMonth).padStart(2, '0') + '-';
    const ultahBulanIni = props.dataUltah.filter(u => u.bulan_tanggal && u.bulan_tanggal.startsWith(targetMonthPrefix)).length;

    // Jumlah hari kerja dalam bulan ini
    const daysInMonth = new Date(props.selectedYear, props.selectedMonth, 0).getDate();
    let workdays = 0;
    for (let day = 1; day <= daysInMonth; day++) {
        const d = new Date(props.selectedYear, props.selectedMonth - 1, day);
        const dayOfWeek = d.getDay(); // 0 is Sunday, 6 is Saturday
        const dateKey = `${props.selectedYear}-${String(props.selectedMonth).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        if (dayOfWeek !== 0 && dayOfWeek !== 6 && !props.holidayDates[dateKey]) {
            workdays++;
        }
    }

    return {
        totalSudah,
        totalBelum,
        ultahBulanIni,
        workdays,
    };
});

// Generate Month Calendar Grid
const calendarWeeks = computed(() => {
    const year = props.selectedYear;
    const month = props.selectedMonth; // 1-12

    // First day of selected month
    const firstDayDate = new Date(year, month - 1, 1);
    // JS getDay(): 0 is Sunday, 1 is Monday ... 6 is Saturday
    // We want Monday = 0, Tuesday = 1 ... Sunday = 6
    const firstDayIndex = (firstDayDate.getDay() + 6) % 7;

    const daysInMonth = new Date(year, month, 0).getDate();
    const daysInPrevMonth = new Date(year, month - 1, 0).getDate();

    const weeks = [];
    let currentWeek = [];

    // Leading padding days from previous month
    for (let i = firstDayIndex - 1; i >= 0; i--) {
        const dayNum = daysInPrevMonth - i;
        const prevMonth = month === 1 ? 12 : month - 1;
        const prevYear = month === 1 ? year - 1 : year;
        const dateStr = `${prevYear}-${String(prevMonth).padStart(2, '0')}-${String(dayNum).padStart(2, '0')}`;
        currentWeek.push({
            date: dateStr,
            dayNumber: dayNum,
            isCurrentMonth: false,
            isWeekend: [5, 6].includes(currentWeek.length),
            isToday: dateStr === todayString,
        });
    }

    // Days in current month
    for (let day = 1; day <= daysInMonth; day++) {
        const dateStr = `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        const dayOfWeekIndex = (currentWeek.length) % 7;
        const isWeekend = dayOfWeekIndex === 5 || dayOfWeekIndex === 6;

        const monthDayStr = `${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
        const birthdays = mapUltahByMonthDay.value[monthDayStr] || [];

        // Activity counts
        const sudahCount = mapSudah.value[dateStr] || 0;
        const belumCount = mapBelum.value[dateStr] || 0;

        // Kasudin per-seksi counts
        const astikCount = mapAstik.value[dateStr] || 0;
        const kipCount = mapKip.value[dateStr] || 0;
        const idCount = mapId.value[dateStr] || 0;
        const tuCount = mapTu.value[dateStr] || 0;

        const astikBelum = mapAstikBelum.value[dateStr] || 0;
        const kipBelum = mapKipBelum.value[dateStr] || 0;
        const idBelum = mapIdBelum.value[dateStr] || 0;
        const tuBelum = mapTuBelum.value[dateStr] || 0;

        currentWeek.push({
            date: dateStr,
            dayNumber: day,
            isCurrentMonth: true,
            isWeekend,
            holidayName: props.holidayDates[dateStr] || null,
            leaveRequests: visibleLeaveRequests.value.filter(item => item.date === dateStr),
            isToday: dateStr === todayString,
            birthdays,
            sudahCount,
            belumCount,
            astikCount,
            kipCount,
            idCount,
            tuCount,
            astikBelum,
            kipBelum,
            idBelum,
            tuBelum,
        });

        if (currentWeek.length === 7) {
            weeks.push(currentWeek);
            currentWeek = [];
        }
    }

    // Trailing padding days for next month
    if (currentWeek.length > 0) {
        let nextDay = 1;
        const nextMonth = month === 12 ? 1 : month + 1;
        const nextYear = month === 12 ? year + 1 : year;
        while (currentWeek.length < 7) {
            const dateStr = `${nextYear}-${String(nextMonth).padStart(2, '0')}-${String(nextDay).padStart(2, '0')}`;
            currentWeek.push({
                date: dateStr,
                dayNumber: nextDay,
                isCurrentMonth: false,
                isWeekend: [5, 6].includes(currentWeek.length),
                isToday: dateStr === todayString,
            });
            nextDay++;
        }
        weeks.push(currentWeek);
    }

    return weeks;
});

// Month Navigation & Direct Period Selection
const selectMonth = ref(props.selectedMonth);
const selectYear = ref(props.selectedYear);

watch(() => [props.selectedMonth, props.selectedYear], ([m, y]) => {
    selectMonth.value = m;
    selectYear.value = y;
});

const availableYears = computed(() => {
    const cur = new Date().getFullYear();
    const list = [cur - 3, cur - 2, cur - 1, cur, cur + 1, cur + 2];
    if (!list.includes(props.selectedYear)) {
        list.push(props.selectedYear);
        list.sort((a, b) => a - b);
    }
    return list;
});

const onPeriodChange = () => {
    router.get(route('reminder.index'), {
        month: Number(selectMonth.value),
        year: Number(selectYear.value)
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const changeMonth = (delta) => {
    let newMonth = props.selectedMonth + delta;
    let newYear = props.selectedYear;

    if (newMonth < 1) {
        newMonth = 12;
        newYear--;
    } else if (newMonth > 12) {
        newMonth = 1;
        newYear++;
    }

    router.get(route('reminder.index'), { month: newMonth, year: newYear }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const goToCurrentMonth = () => {
    const curMonth = now.getMonth() + 1;
    const curYear = now.getFullYear();
    router.get(route('reminder.index'), { month: curMonth, year: curYear }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const onSelectChange = () => {
    router.get(route('reminder.index'), { month: props.selectedMonth, year: props.selectedYear }, {
        preserveState: true,
        preserveScroll: true,
    });
};

// Birthday Modal
const openBirthdayModal = (user) => {
    activeModalBirthday.value = user;
};

const closeBirthdayModal = () => {
    activeModalBirthday.value = null;
};

// Date Detail Modal
const openDateDetail = (dayCell) => {
    if (!dayCell.isCurrentMonth) return;
    activeDateDetail.value = dayCell;
};

const closeDateDetail = () => {
    activeDateDetail.value = null;
};

// WhatsApp greeting helper
const sendWaGreeting = (user) => {
    if (!user || !user.no_wa) return;
    let cleanWa = user.no_wa.replace(/\D/g, '');
    if (cleanWa.startsWith('0')) {
        cleanWa = '62' + cleanWa.slice(1);
    } else if (!cleanWa.startsWith('62')) {
        cleanWa = '62' + cleanWa;
    }
    const greeting = encodeURIComponent(
        `Halo ${user.nama_lengkap}, Selamat Ulang Tahun! 🎉🎂 Semoga senantiasa panjang umur, sehat selalu, berkah, dan sukses dalam menjalankan tugas di Sudin Kominfotik Jakarta Utara!`
    );
    window.open(`https://wa.me/${cleanWa}?text=${greeting}`, '_blank');
};

const formatIndoDate = (dateStr) => {
    if (!dateStr) return '';
    const parts = dateStr.split('-');
    if (parts.length < 3) return dateStr;
    const mIndex = parseInt(parts[1], 10) - 1;
    return `${parseInt(parts[2], 10)} ${monthNames[mIndex]} ${parts[0]}`;
};

// Background Auto-Sync every 8 seconds
let autoSyncTimer = null;
let handleVisibilityChange = null;
let handleFocus = null;

const triggerRealtimeSync = () => {
    if (activeModalBirthday.value || activeDateDetail.value) return;
    router.reload({
        only: [
            'dataAktivitasSudahValidasi',
            'dataAktivitasBelumValidasi',
            'dataAstik',
            'dataKip',
            'dataId',
            'dataTu',
            'dataAstikBelum',
            'dataKipBelum',
            'dataIdBelum',
            'dataTuBelum',
            'reminderList',
            'holidayDates',
            'holidayPulledAt',
            'leaveRequests',
        ],
        preserveScroll: true,
        preserveState: true,
    });
};

onMounted(() => {
    // Data diperbarui lewat tombol header; tidak ada polling latar belakang.

    handleVisibilityChange = () => {
        if (typeof document !== 'undefined' && document.visibilityState === 'visible') {
            triggerRealtimeSync();
        }
    };
    handleFocus = () => {
        triggerRealtimeSync();
    };

});

onUnmounted(() => {
    if (autoSyncTimer) clearInterval(autoSyncTimer);
    if (handleVisibilityChange) document.removeEventListener('visibilitychange', handleVisibilityChange);
    if (handleFocus) window.removeEventListener('focus', handleFocus);
});
</script>

<template>
    <Head title="Reminder & Kalender Aktivitas" />

    <AuthenticatedLayout>
        <div class="space-y-6 pb-12">
            <!-- Header Section -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div>
                    <div class="flex items-center gap-2.5">
                        <div class="p-2.5 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 border border-blue-100 dark:border-blue-900/50">
                            <CalendarIcon class="w-5 h-5" />
                        </div>
                        <div>
                            <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-white">
                                Reminder & Kalender Aktivitas
                            </h1>
                            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                Pantau batas waktu penginputan aktivitas bulanan, rekap status verifikasi harian, dan pengingat hari ulang tahun pegawai.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Month Navigator & Quick Controls -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center bg-white dark:bg-slate-800/90 rounded-xl p-1 border border-slate-200/80 dark:border-slate-700 shadow-xs">
                        <button
                            type="button"
                            @click="changeMonth(-1)"
                            class="p-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-slate-900 hover:bg-slate-100 dark:hover:bg-slate-700 transition"
                            title="Bulan Sebelumnya">
                            <ChevronLeft class="w-4 h-4" />
                        </button>

                        <div class="flex items-center gap-1 px-1">
                            <select
                                v-model="selectMonth"
                                @change="onPeriodChange"
                                class="bg-transparent border-0 py-1 pl-2 pr-7 text-xs font-bold text-slate-800 dark:text-slate-100 focus:ring-0 cursor-pointer hover:bg-slate-100/80 dark:hover:bg-slate-700/60 rounded-lg transition"
                                title="Pilih Bulan Langsung"
                            >
                                <option v-for="(mName, idx) in monthNames" :key="idx + 1" :value="idx + 1" class="text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800">
                                    {{ mName }}
                                </option>
                            </select>

                            <select
                                v-model="selectYear"
                                @change="onPeriodChange"
                                class="bg-transparent border-0 py-1 pl-1.5 pr-6 text-xs font-bold text-slate-800 dark:text-slate-100 focus:ring-0 cursor-pointer hover:bg-slate-100/80 dark:hover:bg-slate-700/60 rounded-lg transition"
                                title="Pilih Tahun Langsung"
                            >
                                <option v-for="y in availableYears" :key="y" :value="y" class="text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800">
                                    {{ y }}
                                </option>
                            </select>
                        </div>

                        <button
                            type="button"
                            @click="changeMonth(1)"
                            class="p-1.5 rounded-lg text-slate-600 dark:text-slate-300 hover:text-slate-900 hover:bg-slate-100 dark:hover:bg-slate-700 transition"
                            title="Bulan Berikutnya">
                            <ChevronRight class="w-4 h-4" />
                        </button>
                    </div>

                    <button
                        type="button"
                        @click="goToCurrentMonth"
                        class="px-3 py-2 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200/80 dark:border-slate-700 transition flex items-center gap-1.5 shadow-xs"
                        title="Kembali ke Bulan & Tahun Berjalan">
                        <CalendarDays class="w-3.5 h-3.5 text-slate-500" />
                        <span>Bulan Ini</span>
                    </button>
                </div>
            </div>

            <!-- Top Notification Banners -->
            <div class="space-y-3">
                <!-- 1. Cutoff PJLP Alert Banner -->
                <div
                    v-if="role === 'PJLP' && selectedMonth === now.getMonth() + 1 && selectedYear === now.getFullYear()"
                    class="relative overflow-hidden p-4 rounded-2xl bg-gradient-to-r from-amber-500/10 via-amber-50 to-orange-50/50 dark:from-amber-950/40 dark:via-slate-900 dark:to-orange-950/20 border border-amber-200/80 dark:border-amber-800/60 shadow-xs flex flex-col md:flex-row md:items-center justify-between gap-3">
                    <div class="flex items-start md:items-center gap-3">
                        <div class="p-2.5 rounded-xl bg-amber-500 text-white shrink-0 shadow-sm">
                            <AlertTriangle class="w-5 h-5 animate-pulse" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-amber-800 dark:text-amber-400">
                                    Peringatan Batas Waktu Input Aktivitas
                                </span>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-200/80 text-amber-900 dark:bg-amber-900/60 dark:text-amber-200">
                                    Sisa {{ daysLeftInMonth }} Hari Lagi
                                </span>
                            </div>
                            <p class="text-xs font-semibold text-slate-800 dark:text-slate-200 mt-0.5">
                                {{ pjlpCutoffMessage }}
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 self-end md:self-auto shrink-0">
                        <a
                            :href="route('activity.index')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-amber-600 hover:bg-amber-700 text-white shadow-xs transition">
                            <span>Input Aktivitas Sekarang</span>
                            <ChevronRight class="w-3.5 h-3.5" />
                        </a>
                    </div>
                </div>

                <!-- 2. Birthday Alerts (Hari Ini & H-1) -->
                <div v-if="reminderList && reminderList.length > 0" class="space-y-2">
                    <div
                        v-for="(rem, idx) in reminderList"
                        :key="idx"
                        class="p-4 rounded-2xl border shadow-xs transition flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                        :class="rem.is_today
                            ? 'bg-gradient-to-r from-emerald-500/10 via-emerald-50 to-teal-50/50 dark:from-emerald-950/40 dark:via-slate-900 dark:to-teal-950/20 border-emerald-200/90 dark:border-emerald-800/60'
                            : 'bg-gradient-to-r from-purple-500/10 via-purple-50 to-pink-50/50 dark:from-purple-950/40 dark:via-slate-900 dark:to-pink-950/20 border-purple-200/90 dark:border-purple-800/60'">
                        <div class="flex items-center gap-3.5">
                            <!-- Avatar / Photo -->
                            <div class="relative shrink-0">
                                <img
                                    v-if="rem.foto"
                                    :src="rem.foto"
                                    :alt="rem.nama_lengkap"
                                    class="w-11 h-11 rounded-full object-cover ring-2"
                                    :class="rem.is_today ? 'ring-emerald-400' : 'ring-purple-400'"
                                    @error="(e) => e.target.style.display = 'none'" />
                                <div
                                    class="w-11 h-11 rounded-full flex items-center justify-center font-bold text-sm text-white"
                                    :class="rem.is_today ? 'bg-emerald-600' : 'bg-purple-600'"
                                    v-show="!rem.foto">
                                    {{ rem.nama_lengkap.charAt(0) }}
                                </div>
                                <span class="absolute -bottom-1 -right-1 text-sm">
                                    {{ rem.is_today ? '🎂' : '🎉' }}
                                </span>
                            </div>

                            <div>
                                <div class="flex items-center gap-2">
                                    <span
                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider"
                                        :class="rem.is_today
                                            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200 border border-emerald-200'
                                            : 'bg-purple-100 text-purple-800 dark:bg-purple-900/60 dark:text-purple-200 border border-purple-200'">
                                        {{ rem.tipe }}
                                    </span>
                                    <span class="text-xs text-slate-500 dark:text-slate-400">
                                        {{ rem.seksi }}
                                    </span>
                                </div>
                                <h3 class="text-sm font-bold text-slate-900 dark:text-white mt-0.5 flex items-center gap-1.5">
                                    <span>{{ rem.pesan }}</span>
                                    <span v-if="rem.umur" class="text-xs font-normal text-slate-500">({{ rem.umur }} tahun)</span>
                                </h3>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 self-end sm:self-auto">
                            <button
                                type="button"
                                @click="openBirthdayModal(rem)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 hover:bg-slate-50 shadow-2xs transition">
                                <Eye class="w-3.5 h-3.5 text-slate-500" />
                                <span>Lihat Profil</span>
                            </button>
                            <button
                                v-if="rem.no_wa"
                                type="button"
                                @click="sendWaGreeting(rem)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white shadow-2xs transition">
                                <MessageCircle class="w-3.5 h-3.5" />
                                <span>Kirim Ucapan WA</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="visibleLeaveRequests.length" class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800">
                <h3 class="text-sm font-bold mb-2">Pengajuan Dinas Luar dan Cuti Bulan Ini</h3>
                <div class="max-h-40 overflow-y-auto grid sm:grid-cols-2 gap-2 text-xs">
                    <div v-for="item in visibleLeaveRequests" :key="`${item.id}-${item.date}`" class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800">
                        <strong>{{ formatIndoDate(item.date) }}</strong> · {{ item.name }} · {{ item.type }} <span class="font-semibold">({{ item.status }})</span>
                    </div>
                </div>
            </div>

            <div class="px-4 py-3 rounded-xl border text-xs" :class="holidayPulledAt ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-slate-50 border-slate-200 text-slate-600'">
                <strong>Kalender libur nasional {{ selectedYear }}:</strong>
                {{ holidayPulledAt ? `${Object.keys(holidayDates).length} tanggal dari API, diperbarui ${new Date(holidayPulledAt).toLocaleString('id-ID')}.` : 'Belum tersedia dari API. Perhitungan hari kerja sementara hanya mengecualikan akhir pekan.' }}
            </div>

            <!-- Monthly Metrics Summary Cards -->
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
                <!-- Card 1: Tervalidasi -->
                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex items-center gap-3.5">
                    <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-900/40">
                        <CheckCircle2 class="w-5 h-5" />
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold tracking-wide text-slate-500 dark:text-slate-400 uppercase">
                            Tervalidasi
                        </p>
                        <h4 class="text-lg font-bold text-slate-900 dark:text-white mt-0.5">
                            {{ monthlyTotals.totalSudah.toLocaleString('id-ID') }}
                        </h4>
                        <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-medium">Bulan {{ monthNames[selectedMonth - 1] }}</span>
                    </div>
                </div>

                <!-- Card 2: Menunggu -->
                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex items-center gap-3.5">
                    <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 border border-rose-100 dark:border-rose-900/40">
                        <Clock class="w-5 h-5" />
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold tracking-wide text-slate-500 dark:text-slate-400 uppercase">
                            Belum Tervalidasi
                        </p>
                        <h4 class="text-lg font-bold text-slate-900 dark:text-white mt-0.5">
                            {{ monthlyTotals.totalBelum.toLocaleString('id-ID') }}
                        </h4>
                        <span class="text-[10px] text-rose-600 dark:text-rose-400 font-medium">Perlu verifikasi</span>
                    </div>
                </div>

                <!-- Card 3: Ulang Tahun -->
                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex items-center gap-3.5">
                    <div class="p-3 rounded-xl bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400 border border-purple-100 dark:border-purple-900/40">
                        <Cake class="w-5 h-5" />
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold tracking-wide text-slate-500 dark:text-slate-400 uppercase">
                            Ultah Bulan Ini
                        </p>
                        <h4 class="text-lg font-bold text-slate-900 dark:text-white mt-0.5">
                            {{ monthlyTotals.ultahBulanIni }} Pegawai
                        </h4>
                        <span class="text-[10px] text-purple-600 dark:text-purple-400 font-medium">Daftar hari ulang tahun</span>
                    </div>
                </div>

                <!-- Card 4: Hari Kerja Efektif -->
                <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex items-center gap-3.5">
                    <div class="p-3 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 border border-blue-100 dark:border-blue-900/40">
                        <CalendarCheck class="w-5 h-5" />
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold tracking-wide text-slate-500 dark:text-slate-400 uppercase">
                            Hari Kerja Efektif
                        </p>
                        <h4 class="text-lg font-bold text-slate-900 dark:text-white mt-0.5">
                            {{ monthlyTotals.workdays }} Hari
                        </h4>
                        <span class="text-[10px] text-blue-600 dark:text-blue-400 font-medium">Di luar akhir pekan dan libur nasional tersimpan</span>
                    </div>
                </div>
            </div>

            <!-- Filter Bar & Legend -->
            <div class="flex flex-wrap items-center justify-between gap-3 bg-white dark:bg-slate-900 p-3.5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <!-- Filter Status -->
                <div class="flex items-center gap-1.5 overflow-x-auto text-xs">
                    <span class="text-slate-400 font-medium text-[11px] mr-1 hidden sm:inline">Filter Tampilan:</span>
                    <button
                        type="button"
                        @click="filterType = 'all'"
                        class="px-2.5 py-1 rounded-lg font-semibold transition"
                        :class="filterType === 'all'
                            ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900 shadow-2xs'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'">
                        Semua Event
                    </button>
                    <button
                        type="button"
                        @click="filterType = 'validated'"
                        class="px-2.5 py-1 rounded-lg font-semibold transition flex items-center gap-1"
                        :class="filterType === 'validated'
                            ? 'bg-emerald-600 text-white shadow-2xs'
                            : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 hover:bg-emerald-100'">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        <span>Tervalidasi</span>
                    </button>
                    <button
                        type="button"
                        @click="filterType = 'pending'"
                        class="px-2.5 py-1 rounded-lg font-semibold transition flex items-center gap-1"
                        :class="filterType === 'pending'
                            ? 'bg-rose-600 text-white shadow-2xs'
                            : 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 hover:bg-rose-100'">
                        <span class="w-2 h-2 rounded-full bg-rose-400"></span>
                        <span>Belum Validasi</span>
                    </button>
                    <button
                        type="button"
                        @click="filterType = 'birthday'"
                        class="px-2.5 py-1 rounded-lg font-semibold transition flex items-center gap-1"
                        :class="filterType === 'birthday'
                            ? 'bg-purple-600 text-white shadow-2xs'
                            : 'bg-purple-50 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300 hover:bg-purple-100'">
                        <span>🎂</span>
                        <span>Ulang Tahun</span>
                    </button>
                </div>

                <!-- Legend Indicator -->
                <div class="flex items-center gap-3 text-[11px] text-slate-500 dark:text-slate-400 font-medium">
                    <span class="flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                        <span>Tervalidasi</span>
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                        <span>Menunggu</span>
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-purple-500"></span>
                        <span>Ulang Tahun</span>
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                        <span>Libur SKB</span>
                    </span>
                </div>
            </div>

            <!-- Main Calendar Grid -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
                <!-- Day Names Header -->
                <div class="grid grid-cols-7 border-b border-slate-200/80 dark:border-slate-800 bg-slate-50/75 dark:bg-slate-800/50 text-center">
                    <div
                        v-for="(dayName, dIdx) in dayNames"
                        :key="dIdx"
                        class="py-3 text-xs font-bold uppercase tracking-wider"
                        :class="[5, 6].includes(dIdx) ? 'text-rose-500 dark:text-rose-400' : 'text-slate-600 dark:text-slate-300'">
                        {{ dayName }}
                    </div>
                </div>

                <!-- Calendar Week Rows -->
                <div class="divide-y divide-slate-100 dark:divide-slate-800/80">
                    <div
                        v-for="(week, wIdx) in calendarWeeks"
                        :key="wIdx"
                        class="grid grid-cols-7 divide-x divide-slate-100 dark:divide-slate-800/80 min-h-[110px] md:min-h-[125px]">
                        <!-- Day Cell -->
                        <div
                            v-for="(cell, cIdx) in week"
                            :key="cIdx"
                            @click="openDateDetail(cell)"
                            class="p-2 md:p-2.5 flex flex-col justify-between transition group relative select-none"
                            :class="[
                                !cell.isCurrentMonth
                                    ? 'bg-slate-50/40 dark:bg-slate-950/40 opacity-40 cursor-default'
                                    : 'cursor-pointer hover:bg-slate-50/80 dark:hover:bg-slate-800/40',
                                cell.isWeekend && cell.isCurrentMonth ? 'bg-slate-50/30 dark:bg-slate-900/60' : '',
                                cell.isToday ? 'ring-2 ring-blue-500 ring-inset bg-blue-50/20' : '',
                            ]">
                            <!-- Top Date Indicator -->
                            <div class="flex items-center justify-between mb-1.5">
                                <span
                                    class="text-xs font-bold rounded-lg w-6 h-6 flex items-center justify-center transition"
                                    :class="cell.isToday
                                        ? 'bg-blue-600 text-white shadow-xs'
                                        : (cell.isWeekend
                                            ? 'text-rose-500 dark:text-rose-400 font-bold'
                                            : 'text-slate-700 dark:text-slate-300 group-hover:text-slate-950')">
                                    {{ cell.dayNumber }}
                                </span>

                                <span v-if="cell.isToday" class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700 dark:bg-blue-900/60 dark:text-blue-300">
                                    Hari Ini
                                </span>
                            </div>

                            <!-- Events Container -->
                            <div v-if="cell.isCurrentMonth" class="space-y-1 my-auto max-h-28 overflow-y-auto">
                                <div v-if="cell.holidayName" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 truncate">Libur: {{ cell.holidayName }}</div>
                                <div v-for="item in cell.leaveRequests" :key="item.id" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-sky-100 text-sky-800 truncate">{{ item.type }} · {{ item.status }}</div>
                                <!-- 1. PJLP & KASI VIEW -->
                                <template v-if="['PJLP', 'Kasi'].includes(role)">
                                    <!-- Validated -->
                                    <div
                                        v-if="['all', 'validated'].includes(filterType) && cell.sudahCount > 0"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800 flex items-center gap-1 shadow-2xs truncate">
                                        <CheckCircle2 class="w-3 h-3 text-emerald-600 shrink-0" />
                                        <span class="truncate">{{ cell.sudahCount }} Tervalidasi</span>
                                    </div>

                                    <!-- Pending / Unvalidated -->
                                    <div
                                        v-if="['all', 'pending'].includes(filterType) && cell.belumCount > 0"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800 flex items-center gap-1 shadow-2xs truncate">
                                        <Clock class="w-3 h-3 text-rose-600 shrink-0" />
                                        <span class="truncate">Belum Tervalidasi ({{ cell.belumCount }})</span>
                                    </div>

                                    <!-- Weekday Empty Indicator -->
                                    <div
                                        v-if="filterType === 'all' && !cell.isWeekend && !cell.holidayName && cell.sudahCount === 0 && cell.belumCount === 0 && cell.birthdays.length === 0 && cell.leaveRequests.length === 0"
                                        class="text-[10px] text-slate-300 dark:text-slate-600 italic px-1">
                                        0 Aktivitas
                                    </div>
                                </template>

                                <!-- 2. KASUDIN & SUPERADMIN VIEW (Breakdown Per-Seksi) -->
                                <template v-else-if="['Superadmin', 'Kasudin'].includes(role)">
                                    <!-- Astik -->
                                    <div
                                        v-if="['all', 'validated'].includes(filterType) && cell.astikCount > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">ASTIK</span>
                                        <span class="font-bold">{{ cell.astikCount }}</span>
                                    </div>
                                    <div
                                        v-if="['all', 'pending'].includes(filterType) && cell.astikBelum > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">Menunggu ASTIK</span>
                                        <span class="font-bold">{{ cell.astikBelum }}</span>
                                    </div>

                                    <!-- KIP -->
                                    <div
                                        v-if="['all', 'validated'].includes(filterType) && cell.kipCount > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">KIP</span>
                                        <span class="font-bold">{{ cell.kipCount }}</span>
                                    </div>
                                    <div
                                        v-if="['all', 'pending'].includes(filterType) && cell.kipBelum > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">Menunggu KIP</span>
                                        <span class="font-bold">{{ cell.kipBelum }}</span>
                                    </div>

                                    <!-- ID -->
                                    <div
                                        v-if="['all', 'validated'].includes(filterType) && cell.idCount > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">ID</span>
                                        <span class="font-bold">{{ cell.idCount }}</span>
                                    </div>
                                    <div
                                        v-if="['all', 'pending'].includes(filterType) && cell.idBelum > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">Menunggu ID</span>
                                        <span class="font-bold">{{ cell.idBelum }}</span>
                                    </div>

                                    <!-- TU -->
                                    <div
                                        v-if="['all', 'validated'].includes(filterType) && cell.tuCount > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">Tata Usaha</span>
                                        <span class="font-bold">{{ cell.tuCount }}</span>
                                    </div>
                                    <div
                                        v-if="['all', 'pending'].includes(filterType) && cell.tuBelum > 0"
                                        class="px-1.5 py-0.5 rounded text-[9px] font-semibold bg-rose-50 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300 border border-rose-200/60 truncate flex items-center justify-between">
                                        <span class="truncate">Menunggu TU</span>
                                        <span class="font-bold">{{ cell.tuBelum }}</span>
                                    </div>
                                </template>

                                <!-- 3. BIRTHDAYS (ALL ROLES) -->
                                <template v-if="['all', 'birthday'].includes(filterType)">
                                    <div
                                        v-for="bUser in cell.birthdays"
                                        :key="bUser.id"
                                        @click.stop="openBirthdayModal(bUser)"
                                        class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-purple-50 text-purple-800 dark:bg-purple-950/70 dark:text-purple-300 border border-purple-200/80 dark:border-purple-800/70 hover:bg-purple-100 flex items-center gap-1 shadow-2xs truncate cursor-pointer transition">
                                        <span class="shrink-0">🎂</span>
                                        <span class="truncate">Ultah {{ bUser.nama_lengkap }}</span>
                                    </div>
                                </template>
                            </div>

                            <!-- Bottom helper hint -->
                            <div v-if="cell.isCurrentMonth" class="text-right">
                                <span class="text-[9px] text-slate-400 opacity-0 group-hover:opacity-100 transition">
                                    Detail &rarr;
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Birthday Detail Modal (Foto & Profil Pegawai) -->
            <div
                v-if="activeModalBirthday"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs transition">
                <div
                    class="bg-white dark:bg-slate-900 rounded-3xl max-w-sm w-full p-6 border border-slate-200/90 dark:border-slate-800 shadow-2xl relative overflow-hidden transform transition text-center">
                    <!-- Close button -->
                    <button
                        type="button"
                        @click="closeBirthdayModal"
                        class="absolute top-4 right-4 p-1.5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                        <X class="w-5 h-5" />
                    </button>

                    <!-- Festive Header -->
                    <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-purple-100 text-purple-800 dark:bg-purple-950/70 dark:text-purple-300 text-xs font-bold mb-4">
                        <PartyPopper class="w-3.5 h-3.5" />
                        <span>Hari Ulang Tahun Pegawai</span>
                    </div>

                    <!-- Photo / Avatar -->
                    <div class="relative w-32 h-32 mx-auto mb-4">
                        <img
                            v-if="activeModalBirthday.foto"
                            :src="activeModalBirthday.foto"
                            :alt="activeModalBirthday.nama_lengkap"
                            class="w-full h-full object-cover rounded-2xl ring-4 ring-purple-200 dark:ring-purple-900 shadow-md"
                            @error="(e) => e.target.style.display = 'none'" />
                        <div
                            v-show="!activeModalBirthday.foto"
                            class="w-full h-full rounded-2xl bg-gradient-to-br from-purple-500 to-indigo-600 flex items-center justify-center font-bold text-4xl text-white shadow-md">
                            {{ activeModalBirthday.nama_lengkap.charAt(0) }}
                        </div>
                        <span class="absolute -bottom-2 -right-2 text-2xl p-1 bg-white dark:bg-slate-900 rounded-full shadow-xs">
                            🎂
                        </span>
                    </div>

                    <!-- Info -->
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white">
                        {{ activeModalBirthday.nama_lengkap }}
                    </h3>
                    <p class="text-xs font-semibold text-purple-600 dark:text-purple-400 mt-0.5">
                        {{ activeModalBirthday.seksi }} &bull; {{ activeModalBirthday.posisi_pekerjaan || 'Pegawai PJLP' }}
                    </p>

                    <!-- Details Card -->
                    <div class="mt-4 p-3 rounded-2xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/60 text-xs space-y-1.5 text-left">
                        <div class="flex items-center justify-between text-slate-600 dark:text-slate-300">
                            <span class="text-slate-400">Tanggal Lahir:</span>
                            <span class="font-bold">{{ formatIndoDate(activeModalBirthday.tanggal_lahir) }}</span>
                        </div>
                        <div v-if="activeModalBirthday.umur" class="flex items-center justify-between text-slate-600 dark:text-slate-300">
                            <span class="text-slate-400">Usia saat ini:</span>
                            <span class="font-bold text-purple-600 dark:text-purple-400">{{ activeModalBirthday.umur }} Tahun</span>
                        </div>
                    </div>

                    <!-- Ucapan -->
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-4 italic">
                        "Selamat Ulang Tahun! Semoga senantiasa panjang umur, dilimpahkan kesehatan, kebahagiaan, dan kemudahan dalam melayani masyarakat Jakarta Utara!"
                    </p>

                    <!-- Action buttons -->
                    <div class="mt-5 flex items-center gap-2">
                        <button
                            type="button"
                            @click="closeBirthdayModal"
                            class="flex-1 py-2.5 px-4 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 transition">
                            Tutup
                        </button>
                        <button
                            v-if="activeModalBirthday.no_wa"
                            type="button"
                            @click="sendWaGreeting(activeModalBirthday)"
                            class="flex-1 py-2.5 px-4 rounded-xl text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition flex items-center justify-center gap-1.5">
                            <MessageCircle class="w-4 h-4" />
                            <span>Kirim WA</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Date Detail Modal -->
            <div
                v-if="activeDateDetail"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs transition">
                <div
                    class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full p-6 border border-slate-200/90 dark:border-slate-800 shadow-2xl relative overflow-hidden transform transition">
                    <button
                        type="button"
                        @click="closeDateDetail"
                        class="absolute top-4 right-4 p-1.5 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 transition">
                        <X class="w-5 h-5" />
                    </button>

                    <div class="flex items-center gap-2.5 mb-4">
                        <div class="p-2.5 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400">
                            <CalendarIcon class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">
                                Detail Aktivitas: {{ formatIndoDate(activeDateDetail.date) }}
                            </h3>
                            <p class="text-xs text-slate-500">
                                {{ activeDateDetail.holidayName || (activeDateDetail.isWeekend ? 'Akhir Pekan (Weekend)' : 'Hari Kerja Aktif') }}
                            </p>
                        </div>
                    </div>

                    <!-- Breakdown items -->
                    <div class="space-y-2 text-xs">
                        <div v-for="item in activeDateDetail.leaveRequests" :key="item.id" class="p-2 rounded-lg bg-sky-50 text-sky-800">{{ item.name }} · {{ item.type }} · {{ item.status }}</div>
                        <!-- PJLP/KASI view -->
                        <div v-if="['PJLP', 'Kasi'].includes(role)" class="space-y-2">
                            <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex items-center justify-between">
                                <span class="font-medium text-emerald-800 dark:text-emerald-300">Aktivitas Tervalidasi</span>
                                <span class="text-sm font-bold text-emerald-700 dark:text-emerald-200">{{ activeDateDetail.sudahCount }} Aktivitas</span>
                            </div>
                            <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 flex items-center justify-between">
                                <span class="font-medium text-rose-800 dark:text-rose-300">Aktivitas Belum Divalidasi</span>
                                <span class="text-sm font-bold text-rose-700 dark:text-rose-200">{{ activeDateDetail.belumCount }} Aktivitas</span>
                            </div>
                        </div>

                        <!-- Kasudin/Superadmin view -->
                        <div v-else class="space-y-1.5">
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                                <span class="font-medium text-slate-700 dark:text-slate-200">Astik</span>
                                <span class="font-bold text-slate-900 dark:text-white">{{ activeDateDetail.astikCount }} Selesai &bull; {{ activeDateDetail.astikBelum }} Menunggu</span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                                <span class="font-medium text-slate-700 dark:text-slate-200">KIP</span>
                                <span class="font-bold text-slate-900 dark:text-white">{{ activeDateDetail.kipCount }} Selesai &bull; {{ activeDateDetail.kipBelum }} Menunggu</span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                                <span class="font-medium text-slate-700 dark:text-slate-200">ID</span>
                                <span class="font-bold text-slate-900 dark:text-white">{{ activeDateDetail.idCount }} Selesai &bull; {{ activeDateDetail.idBelum }} Menunggu</span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                                <span class="font-medium text-slate-700 dark:text-slate-200">Tata Usaha</span>
                                <span class="font-bold text-slate-900 dark:text-white">{{ activeDateDetail.tuCount }} Selesai &bull; {{ activeDateDetail.tuBelum }} Menunggu</span>
                            </div>
                        </div>

                        <!-- Birthdays on this date -->
                        <div v-if="activeDateDetail.birthdays && activeDateDetail.birthdays.length > 0" class="pt-2">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-purple-600 dark:text-purple-400 mb-1.5">
                                Ulang Tahun pada Tanggal Ini:
                            </p>
                            <div
                                v-for="bUser in activeDateDetail.birthdays"
                                :key="bUser.id"
                                @click="openBirthdayModal(bUser)"
                                class="p-2 rounded-xl bg-purple-50 dark:bg-purple-950/60 border border-purple-200 dark:border-purple-800 flex items-center justify-between cursor-pointer hover:bg-purple-100 transition mb-1">
                                <div class="flex items-center gap-2">
                                    <span class="text-base">🎂</span>
                                    <span class="font-bold text-purple-900 dark:text-purple-200">{{ bUser.nama_lengkap }}</span>
                                </div>
                                <span class="text-[10px] text-purple-700 dark:text-purple-300 font-semibold">{{ bUser.seksi }}</span>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 flex justify-end">
                        <button
                            type="button"
                            @click="closeDateDetail"
                            class="w-full py-2.5 px-4 rounded-xl text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 dark:bg-slate-800 dark:hover:bg-slate-700 dark:text-slate-200 transition">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

