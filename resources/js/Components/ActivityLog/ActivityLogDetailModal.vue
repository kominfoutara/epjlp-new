<script setup>
import { ref, computed, watch, nextTick, onUnmounted } from 'vue';
import {
    Copy,
    Check,
    X,
    ChevronLeft,
    ChevronRight,
    ChevronDown,
    Clock,
    Wifi,
    Lock,
    ShieldCheck,
    ShieldAlert,
} from 'lucide-vue-next';
import {
    formatWibDateTime,
    formatRelativeTime,
    isFreshLog,
    getActionTimeLabel,
    resolveDeviceInfo,
    resolveNetworkInfo,
    getDeviceIcon,
    getActionBadgeClass,
    getRoleBadgeClass,
    getNetworkBadgeClass,
    buildAuditSummaryText,
} from '@/utils/activityLog';

const props = defineProps({
    show: { type: Boolean, default: false },
    log: { type: Object, default: null },
    nowMs: { type: Number, default: () => Date.now() },
    hasPrev: { type: Boolean, default: false },
    hasNext: { type: Boolean, default: false },
    positionLabel: { type: String, default: '' },
    currentUserId: { type: Number, default: null },
    lockProcessing: { type: Boolean, default: false },
    lockFeedback: { type: Object, default: null },
});

const emit = defineEmits(['close', 'prev', 'next', 'toggle-account-lock']);

const closeBtnRef = ref(null);
const copiedField = ref(null);
const showRawUa = ref(false);
const confirmingLock = ref(false);
let copyResetTimer = null;
let previouslyFocusedElement = null;

const actorName = computed(() => props.log?.user_name || props.log?.user?.nama_lengkap || 'Sistem');
const actorRole = computed(() => props.log?.user_role || props.log?.user?.role || 'System');
const actorInitials = computed(() => actorName.value.slice(0, 2).toUpperCase());

const deviceInfo = computed(() => resolveDeviceInfo(props.log));
const networkInfo = computed(() => resolveNetworkInfo(props.log));
const timeLabel = computed(() => getActionTimeLabel(props.log?.action));
const deviceIcon = computed(() => getDeviceIcon(deviceInfo.value.device_type));
const relativeAge = computed(() => formatRelativeTime(props.log?.created_at, props.nowMs));
const isFresh = computed(() => isFreshLog(props.log?.created_at, props.nowMs));
const formattedTime = computed(() => formatWibDateTime(props.log?.created_at));

const targetUser = computed(() => props.log?.user || null);
const isSuspiciousEvent = computed(() => ['SPAM_LOGIN', 'LOGIN_GAGAL'].includes(props.log?.action));
const isAccountLocked = computed(() => Boolean(targetUser.value && targetUser.value.status_user !== 'Aktif'));
const isSelfAccount = computed(() => Boolean(targetUser.value && props.currentUserId && Number(targetUser.value.id) === Number(props.currentUserId)));
const showAccountSecuritySection = computed(() => Boolean(targetUser.value || isSuspiciousEvent.value));

const submitLockAction = () => {
    if (!targetUser.value || props.lockProcessing || isSelfAccount.value) return;
    confirmingLock.value = false;
    emit('toggle-account-lock', {
        user: targetUser.value,
        mode: isAccountLocked.value ? 'unlock' : 'lock',
    });
};

const copyText = async (value, field) => {
    if (!value || typeof navigator === 'undefined' || !navigator.clipboard) return;
    try {
        await navigator.clipboard.writeText(value);
        copiedField.value = field;
        if (copyResetTimer) clearTimeout(copyResetTimer);
        copyResetTimer = setTimeout(() => {
            copiedField.value = null;
        }, 1800);
    } catch {
        // Lewati jika clipboard diblokir browser
    }
};

const handleKeydown = (e) => {
    if (!props.show) return;
    if (e.key === 'Escape') {
        emit('close');
    } else if (e.key === 'ArrowLeft' && props.hasPrev) {
        emit('prev');
    } else if (e.key === 'ArrowRight' && props.hasNext) {
        emit('next');
    }
};

watch(
    () => props.show,
    async (isOpen) => {
        copiedField.value = null;
        showRawUa.value = false;
        confirmingLock.value = false;
        if (isOpen) {
            previouslyFocusedElement = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            document.addEventListener('keydown', handleKeydown);
            await nextTick();
            closeBtnRef.value?.focus();
        } else {
            document.removeEventListener('keydown', handleKeydown);
            await nextTick();
            if (previouslyFocusedElement?.isConnected) {
                previouslyFocusedElement.focus();
            }
            previouslyFocusedElement = null;
        }
    }
);

watch(
    () => props.log?.id,
    () => {
        copiedField.value = null;
        showRawUa.value = false;
        confirmingLock.value = false;
    }
);

onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);
    if (copyResetTimer) clearTimeout(copyResetTimer);
});
</script>

<template>
    <Transition
        enter-active-class="transition duration-150 ease-out motion-reduce:transition-none"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-100 ease-in motion-reduce:transition-none"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
    >
        <div
            v-if="show && log"
            class="fixed inset-0 z-50 bg-slate-900/50 flex items-end sm:items-center justify-center p-0 sm:p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="activity-log-detail-title"
            @click.self="emit('close')"
        >
            <div class="bg-white rounded-t-2xl sm:rounded-xl shadow-2xl border border-slate-200 w-full sm:max-w-xl max-h-[92vh] sm:max-h-[85vh] flex flex-col overflow-hidden">
                <!-- Header Ringkas -->
                <div class="px-4 py-3 border-b border-slate-200 bg-slate-50/90 flex items-center justify-between gap-2 shrink-0">
                    <div class="flex items-center gap-2 min-w-0 flex-wrap">
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold border" :class="getActionBadgeClass(log.action)">
                            {{ log.action }}
                        </span>
                        <span class="text-xs font-semibold text-slate-700 truncate">{{ log.module }}</span>
                        <h3 id="activity-log-detail-title" class="text-xs font-mono text-slate-400">
                            #{{ log.id }}
                        </h3>
                        <span
                            v-if="isFresh"
                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200"
                        >
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse" aria-hidden="true"></span>
                            Baru
                        </span>
                    </div>

                    <button
                        ref="closeBtnRef"
                        type="button"
                        aria-label="Tutup dialog detail log"
                        @click="emit('close')"
                        class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-200/80 focus:outline-none focus:ring-2 focus:ring-slate-900 transition shrink-0"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Body Dinamis & Ringkas -->
                <div class="p-4 space-y-3 overflow-y-auto text-xs">
                    <!-- Pelaku & Waktu (Satu baris pada sm+, bertumpuk rapi di mobile) -->
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 pb-3 border-b border-slate-100">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="w-8 h-8 rounded-lg bg-slate-900 text-white font-bold text-[11px] flex items-center justify-center shrink-0">
                                {{ actorInitials }}
                            </div>
                            <div class="min-w-0">
                                <div class="text-sm font-bold text-slate-900 truncate">{{ actorName }}</div>
                                <div class="flex items-center gap-1.5 flex-wrap mt-0.5">
                                    <span class="px-1.5 py-0.2 rounded text-[10px] font-semibold border" :class="getRoleBadgeClass(actorRole)">
                                        {{ actorRole }}
                                    </span>
                                    <span v-if="log.user_seksi" class="text-[11px] text-slate-500 truncate">
                                        {{ log.user_seksi }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div class="sm:text-right shrink-0 pl-10 sm:pl-0">
                            <div class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                                {{ timeLabel }}
                            </div>
                            <div class="text-xs font-mono font-semibold text-slate-900 mt-0.5">{{ formattedTime }}</div>
                            <div class="mt-0.5 inline-flex items-center gap-1 text-[11px]" :class="isFresh ? 'text-emerald-700 font-medium' : 'text-slate-500'">
                                <Clock class="w-3 h-3 shrink-0" />
                                <span>{{ relativeAge }}</span>
                            </div>
                            <div
                                v-if="log.action === 'LOGOUT' && log.properties?.waktu_login_terakhir"
                                class="mt-1 text-[10px] text-slate-500"
                            >
                                Masuk: <span class="font-mono">{{ log.properties.waktu_login_terakhir }}</span>
                                <span v-if="log.properties?.durasi_sesi"> • {{ log.properties.durasi_sesi }}</span>
                            </div>
                            <div
                                v-else-if="log.action === 'LOGIN' && log.properties?.metode"
                                class="mt-1 text-[10px] text-slate-500"
                            >
                                Metode: <span class="font-medium text-slate-700">{{ log.properties.metode }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Uraian Aktivitas (Tanpa kotak & label berlebihan) -->
                    <p class="px-3 py-2.5 rounded-r-lg bg-slate-50 border-l-2 border-slate-900 text-[13px] font-medium text-slate-900 leading-relaxed">
                        {{ log.description }}
                    </p>

                    <!-- Jaringan & Perangkat (Padat, 2 kolom responsif) -->
                    <div class="rounded-lg border border-slate-200 bg-slate-50/50 p-3">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <!-- Koneksi (Nama Jaringan) & IP -->
                            <div class="min-w-0 space-y-1">
                                <div class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Koneksi (Nama Jaringan) &amp; IP</div>
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <Wifi class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                    <span class="font-mono text-xs font-semibold text-slate-900">{{ networkInfo.ip }}</span>
                                    <span
                                        v-if="networkInfo.short_badge && networkInfo.short_badge !== '-'"
                                        :title="networkInfo.label"
                                        class="px-1.5 py-0.2 rounded text-[10px] font-medium border"
                                        :class="getNetworkBadgeClass(networkInfo.short_badge + ' ' + networkInfo.label)"
                                    >
                                        {{ networkInfo.short_badge }}
                                    </span>
                                    <button
                                        v-if="log.ip_address"
                                        type="button"
                                        @click="copyText(log.ip_address, 'ip')"
                                        :aria-label="copiedField === 'ip' ? 'Alamat IP tersalin' : 'Salin alamat IP'"
                                        class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium text-slate-600 hover:text-slate-900 bg-white border border-slate-200 hover:bg-slate-100 transition"
                                    >
                                        <Check v-if="copiedField === 'ip'" class="w-3 h-3 text-emerald-600" />
                                        <Copy v-else class="w-3 h-3" />
                                        <span>{{ copiedField === 'ip' ? 'Tersalin' : 'Salin' }}</span>
                                    </button>
                                </div>
                                <div class="text-xs font-semibold text-slate-800 leading-snug break-words">
                                    {{ networkInfo.name }}
                                </div>
                                <div class="text-[11px] text-slate-500 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span>Koneksi: <strong class="font-medium text-slate-700">{{ networkInfo.connection_label }}</strong></span>
                                    <span v-if="networkInfo.downlink_mbps">• {{ networkInfo.downlink_mbps }} Mbps</span>
                                    <span v-if="networkInfo.rtt_ms != null">• RTT {{ networkInfo.rtt_ms }} ms</span>
                                </div>
                            </div>

                            <!-- Perangkat & Browser -->
                            <div class="min-w-0 space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">Perangkat &amp; Browser</span>
                                    <button
                                        v-if="log.user_agent"
                                        type="button"
                                        @click="showRawUa = !showRawUa"
                                        :aria-expanded="showRawUa"
                                        class="inline-flex items-center gap-0.5 text-[10px] font-medium text-slate-500 hover:text-slate-900 transition"
                                    >
                                        <span>UA</span>
                                        <ChevronDown class="w-3 h-3 transition-transform" :class="{ 'rotate-180': showRawUa }" />
                                    </button>
                                </div>
                                <div class="flex items-center gap-1.5 flex-wrap text-xs font-semibold text-slate-900 leading-snug">
                                    <component :is="deviceIcon" class="w-3.5 h-3.5 text-slate-500 shrink-0" />
                                    <span>{{ deviceInfo.browser }} · {{ deviceInfo.os }}</span>
                                </div>
                                <div class="text-[11px] text-slate-500 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <span>Perangkat: <strong class="font-medium text-slate-700">{{ deviceInfo.device_type }}</strong></span>
                                    <span v-if="deviceInfo.device_model">• Model {{ deviceInfo.device_model }}</span>
                                    <span v-if="log.properties?.client?.screen">• {{ log.properties.client.screen }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- String User-Agent Teknis (Hanya muncul saat diminta) -->
                        <div v-if="showRawUa && log.user_agent" class="mt-2.5 pt-2.5 border-t border-slate-200/80 flex items-start justify-between gap-2">
                            <p class="font-mono text-[11px] text-slate-600 break-all leading-relaxed">{{ log.user_agent }}</p>
                            <button
                                type="button"
                                @click="copyText(log.user_agent, 'ua')"
                                aria-label="Salin User-Agent"
                                class="inline-flex items-center gap-1 px-2 py-1 rounded text-[10px] font-semibold text-slate-600 hover:text-slate-900 bg-white border border-slate-200 hover:bg-slate-100 shrink-0 transition"
                            >
                                <Check v-if="copiedField === 'ua'" class="w-3 h-3 text-emerald-600" />
                                <Copy v-else class="w-3 h-3" />
                                <span>{{ copiedField === 'ua' ? 'Tersalin' : 'Salin' }}</span>
                            </button>
                        </div>

                        <!-- Kontrol Keamanan Akun (Tepat di bawah Perangkat & Browser) -->
                        <div
                            v-if="showAccountSecuritySection"
                            class="mt-3 pt-3 border-t border-slate-200/80 space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <span class="text-[10px] font-semibold text-slate-400 uppercase tracking-wide">
                                    Kontrol Keamanan Akun
                                </span>
                                <span
                                    v-if="targetUser"
                                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                                    :class="isAccountLocked
                                        ? 'bg-rose-100 text-rose-800 border-rose-200'
                                        : 'bg-emerald-50 text-emerald-800 border-emerald-200'"
                                >
                                    <span
                                        class="w-1.5 h-1.5 rounded-full"
                                        :class="isAccountLocked ? 'bg-rose-600' : 'bg-emerald-500'"
                                        aria-hidden="true"
                                    ></span>
                                    <span>{{ isAccountLocked ? `Dibekukan (${targetUser.status_user})` : 'Akun Aktif' }}</span>
                                </span>
                            </div>

                            <!-- Umpan balik live setelah kunci/buka akun -->
                            <div
                                v-if="lockFeedback?.message"
                                role="status"
                                aria-live="polite"
                                class="px-2.5 py-2 rounded-lg text-[11px] font-medium border"
                                :class="lockFeedback.type === 'error'
                                    ? 'bg-rose-50 text-rose-800 border-rose-200'
                                    : 'bg-emerald-50 text-emerald-800 border-emerald-200'"
                            >
                                {{ lockFeedback.message }}
                            </div>

                            <!-- Kondisi tanpa akun tertaut (misal target tidak terdaftar) -->
                            <div
                                v-if="!targetUser"
                                class="px-2.5 py-2 rounded-lg bg-white border border-slate-200 text-[11px] text-slate-600 leading-snug"
                            >
                                Tidak ada akun pengguna tertaut pada log ini (kemungkinan pengenal tidak terdaftar atau akun sementara sudah terhapus), sehingga penguncian akun tidak tersedia.
                            </div>

                            <!-- Kondisi akun target ditemukan -->
                            <div
                                v-else
                                class="rounded-lg border p-2.5 transition"
                                :class="isAccountLocked
                                    ? 'bg-rose-50/70 border-rose-200'
                                    : isSuspiciousEvent
                                        ? 'bg-amber-50/60 border-amber-200'
                                        : 'bg-white border-slate-200'"
                            >
                                <div v-if="!confirmingLock" class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                                    <div class="min-w-0 space-y-0.5">
                                        <div class="text-xs font-semibold text-slate-900 truncate">
                                            {{ targetUser.nama_lengkap || actorName }}
                                            <span class="font-mono text-[11px] font-normal text-slate-500">
                                                (@{{ targetUser.username }})
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-600 leading-snug">
                                            <template v-if="isSelfAccount">
                                                Anda sedang menggunakan akun Superadmin ini sehingga tidak dapat dibekukan dari panel ini.
                                            </template>
                                            <template v-else-if="isAccountLocked">
                                                Akun ini sedang dibekukan dan sesi aktifnya dihentikan. Superadmin dapat membuka kembali akses login akun ini kapan saja.
                                            </template>
                                            <template v-else-if="log.action === 'SPAM_LOGIN'">
                                                Terdeteksi spam login pada akun ini. Kunci/bekukan akun untuk memblokir login dan menghentikan sesi aktif pengguna.
                                            </template>
                                            <template v-else-if="log.action === 'LOGIN_GAGAL'">
                                                Akun target masih aktif. Bekukan akun jika percobaan gagal ini terindikasi upaya peretasan.
                                            </template>
                                            <template v-else>
                                                Akun pengguna berstatus aktif dan dapat dikunci/dibekukan sementara oleh Superadmin jika ditemukan anomali.
                                            </template>
                                        </p>
                                    </div>

                                    <div v-if="!isSelfAccount" class="shrink-0">
                                        <button
                                            v-if="!isAccountLocked"
                                            type="button"
                                            :disabled="lockProcessing"
                                            @click="confirmingLock = true"
                                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold text-white bg-rose-600 hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-rose-600 disabled:opacity-60 transition"
                                        >
                                            <Lock class="w-3.5 h-3.5 shrink-0" />
                                            <span>Kunci / Bekukan Akun</span>
                                        </button>

                                        <button
                                            v-else
                                            type="button"
                                            :disabled="lockProcessing"
                                            @click="confirmingLock = true"
                                            class="w-full sm:w-auto inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-emerald-600 disabled:opacity-60 transition"
                                        >
                                            <ShieldCheck class="w-3.5 h-3.5 shrink-0" />
                                            <span>Buka Kembali Akun</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Konfirmasi Inline Aman -->
                                <div v-else class="space-y-2">
                                    <div class="flex items-start gap-2 text-[11px] font-medium text-slate-800 leading-snug">
                                        <ShieldAlert
                                            class="w-4 h-4 shrink-0 mt-0.5"
                                            :class="isAccountLocked ? 'text-emerald-600' : 'text-rose-600'"
                                        />
                                        <span>
                                            <template v-if="isAccountLocked">
                                                Konfirmasi buka kembali akun <strong>{{ targetUser.nama_lengkap || actorName }}</strong>? Pengguna akan dapat login kembali ke sistem dan pembatasan spam login akan direset.
                                            </template>
                                            <template v-else>
                                                Konfirmasi bekukan akun <strong>{{ targetUser.nama_lengkap || actorName }}</strong>? Akses masuk langsung diblokir dan sesi login aktif segera dihentikan.
                                            </template>
                                        </span>
                                    </div>
                                    <div class="flex items-center justify-end gap-2">
                                        <button
                                            type="button"
                                            :disabled="lockProcessing"
                                            @click="confirmingLock = false"
                                            class="px-2.5 py-1.5 text-xs font-medium rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-50 transition"
                                        >
                                            Batal
                                        </button>
                                        <button
                                            type="button"
                                            :disabled="lockProcessing"
                                            @click="submitLockAction"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg text-white focus:outline-none focus:ring-2 disabled:opacity-60 transition"
                                            :class="isAccountLocked
                                                ? 'bg-emerald-600 hover:bg-emerald-700 focus:ring-emerald-600'
                                                : 'bg-rose-600 hover:bg-rose-700 focus:ring-rose-600'"
                                        >
                                            <ShieldCheck v-if="isAccountLocked" class="w-3.5 h-3.5" />
                                            <Lock v-else class="w-3.5 h-3.5" />
                                            <span>
                                                {{ lockProcessing ? 'Memproses...' : (isAccountLocked ? 'Ya, Buka Kembali' : 'Ya, Bekukan Akun') }}
                                            </span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Footer Responsif -->
                <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50 flex flex-wrap items-center justify-between gap-2 shrink-0">
                    <div class="flex items-center gap-1">
                        <button
                            type="button"
                            :disabled="!hasPrev"
                            @click="emit('prev')"
                            aria-label="Log sebelumnya"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed transition"
                        >
                            <ChevronLeft class="w-3.5 h-3.5" />
                            <span class="hidden sm:inline">Sebelumnya</span>
                        </button>
                        <span v-if="positionLabel" class="px-1.5 text-[11px] font-mono text-slate-500">{{ positionLabel }}</span>
                        <button
                            type="button"
                            :disabled="!hasNext"
                            @click="emit('next')"
                            aria-label="Log berikutnya"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 disabled:opacity-40 disabled:cursor-not-allowed transition"
                        >
                            <span class="hidden sm:inline">Berikutnya</span>
                            <ChevronRight class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <button
                            type="button"
                            @click="copyText(buildAuditSummaryText(log), 'summary')"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-100 focus:outline-none focus:ring-2 focus:ring-slate-900 transition"
                        >
                            <Check v-if="copiedField === 'summary'" class="w-3.5 h-3.5 text-emerald-600" />
                            <Copy v-else class="w-3.5 h-3.5" />
                            <span>{{ copiedField === 'summary' ? 'Tersalin' : 'Salin Bukti' }}</span>
                        </button>
                        <button
                            type="button"
                            @click="emit('close')"
                            class="px-3.5 py-1.5 text-xs font-semibold rounded-lg text-white bg-slate-900 hover:bg-slate-800 focus:outline-none focus:ring-2 focus:ring-slate-900 transition"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Transition>
</template>
