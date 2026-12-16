<script setup>
import { Link } from '@inertiajs/vue3';
import { Eye, BellRing, FileText } from 'lucide-vue-next';
import {
    formatWibDateTime,
    formatRelativeTime,
    getActionTimeLabel,
    resolveDeviceInfo,
    resolveNetworkInfo,
    getDeviceIcon,
    getActionBadgeClass,
    getRoleBadgeClass,
    getNetworkBadgeClass,
} from '@/utils/activityLog';

defineProps({
    logs: { type: Object, required: true },
    nowMs: { type: Number, required: true },
    autoLive: { type: Boolean, default: true },
    pendingNewCount: { type: Number, default: 0 },
    freshLogIds: { type: Array, default: () => [] },
    selectedLogId: { type: Number, default: null },
});

const emit = defineEmits(['open-detail', 'load-latest', 'reset-filter']);
</script>

<template>
    <div class="bg-white border border-slate-200 rounded-xl shadow-xs overflow-hidden">
        <!-- Header Tabel & Status Stream -->
        <div class="px-4 py-3 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-900">Daftar Log Aktivitas</h2>
                <p class="text-[11px] text-slate-500">
                    {{ logs.data?.length || 0 }} dari {{ logs.total || 0 }} entri. Klik baris untuk inspeksi detail.
                </p>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <button
                    v-if="pendingNewCount > 0"
                    type="button"
                    @click="emit('load-latest')"
                    aria-live="polite"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold bg-amber-50 text-amber-800 border border-amber-300 hover:bg-amber-100 transition"
                >
                    <BellRing class="w-3.5 h-3.5 text-amber-600" />
                    <span>{{ pendingNewCount }} log baru • Muat sekarang</span>
                </button>

                <span
                    class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[11px] font-medium border"
                    :class="autoLive
                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                        : 'bg-slate-100 text-slate-600 border-slate-200'"
                >
                    <span
                        class="w-1.5 h-1.5 rounded-full"
                        :class="autoLive ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400'"
                        aria-hidden="true"
                    ></span>
                    <span>{{ autoLive ? 'Live Aktif' : 'Live Dijeda' }}</span>
                </span>
            </div>
        </div>

        <!-- Tampilan Mobile Ringkas (< md) tanpa scroll horizontal -->
        <ul v-if="logs.data && logs.data.length > 0" role="list" class="md:hidden divide-y divide-slate-100">
            <li
                v-for="log in logs.data"
                :key="`m-${log.id}`"
                @click="emit('open-detail', log)"
                class="p-3.5 hover:bg-slate-50 active:bg-slate-100 cursor-pointer transition space-y-2"
                :class="{
                    'bg-rose-50/70 border-l-4 border-l-rose-600': log.action === 'SPAM_LOGIN',
                    'bg-emerald-50/40': log.action !== 'SPAM_LOGIN' && freshLogIds.includes(log.id),
                    'bg-slate-100/70': log.action !== 'SPAM_LOGIN' && selectedLogId === log.id,
                }"
            >
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 min-w-0 flex-wrap">
                        <span
                            v-if="log.action === 'SPAM_LOGIN'"
                            class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-rose-600 text-white"
                        >
                            PRIORITAS KEAMANAN
                        </span>
                        <span
                            v-else-if="freshLogIds.includes(log.id)"
                            class="px-1 py-0.2 rounded text-[9px] font-bold bg-emerald-600 text-white"
                        >
                            BARU
                        </span>
                        <span
                            class="px-1.5 py-0.5 rounded text-[10px] font-bold border"
                            :class="getActionBadgeClass(log.action)"
                        >
                            {{ log.action }}
                        </span>
                        <span class="text-[11px] font-medium text-slate-500 truncate">
                            {{ getActionTimeLabel(log.action) }}
                        </span>
                    </div>
                    <div class="text-right shrink-0">
                        <div class="text-[11px] font-semibold text-slate-700">{{ formatRelativeTime(log.created_at, nowMs) }}</div>
                        <div class="font-mono text-[10px] text-slate-500">{{ formatWibDateTime(log.created_at) }}</div>
                    </div>
                </div>

                <p class="text-xs font-medium text-slate-900 leading-snug">
                    {{ log.description }}
                </p>

                <div class="rounded-lg bg-slate-50/80 border border-slate-200/70 px-2.5 py-1.5 space-y-1 text-[11px]">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-mono font-semibold text-slate-800">{{ log.ip_address || '-' }}</span>
                        <span
                            v-if="resolveNetworkInfo(log).short_badge !== '-'"
                            class="px-1.5 py-0.2 rounded text-[9px] font-medium border"
                            :class="getNetworkBadgeClass(resolveNetworkInfo(log).short_badge + ' ' + resolveNetworkInfo(log).label)"
                        >
                            {{ resolveNetworkInfo(log).short_badge }}
                        </span>
                    </div>
                    <div class="text-[10px] text-slate-600 truncate">
                        Jaringan: <span class="font-medium text-slate-800">{{ resolveNetworkInfo(log).name }}</span>
                    </div>
                    <div class="flex items-center gap-1 text-[10px] text-slate-600">
                        <component
                            :is="getDeviceIcon(resolveDeviceInfo(log).device_type)"
                            class="w-3 h-3 text-slate-400 shrink-0"
                        />
                        <span class="truncate">{{ resolveDeviceInfo(log).summary }} ({{ resolveDeviceInfo(log).device_type }})</span>
                    </div>
                </div>

                <div class="flex items-center justify-between gap-2 text-[11px] text-slate-500">
                    <div class="flex items-center gap-1.5 min-w-0 flex-wrap">
                        <span class="font-semibold text-slate-800 truncate">{{ log.user_name || log.user?.nama_lengkap || 'Sistem' }}</span>
                        <span class="px-1.5 py-0.2 rounded text-[9px] font-semibold border shrink-0" :class="getRoleBadgeClass(log.user_role || log.user?.role)">
                            {{ log.user_role || log.user?.role || 'Guest' }}
                        </span>
                        <span
                            v-if="log.user && log.user.status_user !== 'Aktif'"
                            class="px-1.5 py-0.2 rounded text-[9px] font-bold bg-rose-100 text-rose-800 border border-rose-200 shrink-0"
                        >
                            DIBEKUKAN
                        </span>
                    </div>
                    <div class="flex items-center gap-2 shrink-0" @click.stop>
                        <button
                            type="button"
                            @click="emit('open-detail', log)"
                            :aria-label="`Lihat detail log aktivitas #${log.id}`"
                            class="p-1.5 rounded-lg text-slate-500 hover:text-slate-900 hover:bg-slate-200/70"
                        >
                            <Eye class="w-4 h-4" />
                        </button>
                    </div>
                </div>
            </li>
        </ul>

        <!-- Tampilan Desktop & Tablet (>= md) -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50/80 border-b border-slate-200 text-slate-600 font-semibold tracking-wider uppercase text-[10px]">
                        <th class="py-2.5 px-3.5 w-44">Waktu (WIB)</th>
                        <th class="py-2.5 px-3.5 w-44">Pelaku</th>
                        <th class="py-2.5 px-3.5 w-32">Status Login</th>
                        <th class="py-2.5 px-3.5">Uraian Aktivitas</th>
                        <th class="py-2.5 px-3.5 w-56">Koneksi (Jaringan) &amp; Perangkat</th>
                        <th class="py-2.5 px-3.5 w-14 text-center">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700">
                    <tr
                        v-for="log in logs.data"
                        :key="log.id"
                        @click="emit('open-detail', log)"
                        class="hover:bg-slate-50 cursor-pointer transition"
                        :class="{
                            'bg-rose-50/70 border-l-4 border-l-rose-600': log.action === 'SPAM_LOGIN',
                            'bg-emerald-50/40': log.action !== 'SPAM_LOGIN' && freshLogIds.includes(log.id),
                            'bg-slate-100/70': log.action !== 'SPAM_LOGIN' && selectedLogId === log.id,
                        }"
                    >
                        <td class="py-2.5 px-3.5 align-top">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span
                                    v-if="log.action === 'SPAM_LOGIN'"
                                    class="px-1 py-0.2 rounded text-[9px] font-bold bg-rose-600 text-white"
                                >
                                    PERINGATAN
                                </span>
                                <span
                                    v-else-if="freshLogIds.includes(log.id)"
                                    class="px-1 py-0.2 rounded text-[9px] font-bold bg-emerald-600 text-white"
                                >
                                    BARU
                                </span>
                                <span class="text-[11px] font-semibold text-slate-900">
                                    {{ formatRelativeTime(log.created_at, nowMs) }}
                                </span>
                            </div>
                            <div class="font-mono text-[10px] text-slate-600 mt-0.5">
                                {{ formatWibDateTime(log.created_at) }}
                            </div>
                            <div class="text-[10px] text-slate-400 mt-0.5 flex items-center gap-1 flex-wrap">
                                <span>{{ getActionTimeLabel(log.action) }}</span>
                                <span v-if="log.action === 'LOGOUT' && log.properties?.durasi_sesi" class="text-slate-500">
                                    • Durasi {{ log.properties.durasi_sesi }}
                                </span>
                            </div>
                        </td>

                        <td class="py-2.5 px-3.5 align-top">
                            <div class="flex items-start gap-2 min-w-0">
                                <div class="w-6 h-6 rounded bg-slate-900 text-white font-bold text-[10px] flex items-center justify-center shrink-0 mt-0.5">
                                    {{ (log.user_name || 'U').slice(0, 2).toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-900 truncate">
                                        {{ log.user_name || log.user?.nama_lengkap || 'Sistem' }}
                                    </div>
                                    <div class="flex items-center gap-1 mt-0.5 flex-wrap">
                                        <span
                                            class="inline-block px-1.5 py-0.2 rounded text-[9px] font-semibold border"
                                            :class="getRoleBadgeClass(log.user_role || log.user?.role)"
                                        >
                                            {{ log.user_role || log.user?.role || 'Guest' }}
                                        </span>
                                        <span
                                            v-if="log.user && log.user.status_user !== 'Aktif'"
                                            class="inline-block px-1.5 py-0.2 rounded text-[9px] font-bold bg-rose-100 text-rose-800 border border-rose-200"
                                        >
                                            DIBEKUKAN
                                        </span>
                                        <span v-if="log.user_seksi" class="text-[10px] text-slate-400 truncate max-w-[95px]">
                                            {{ log.user_seksi }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </td>

                        <td class="py-2.5 px-3.5 align-top">
                            <div
                                class="inline-block px-1.5 py-0.5 rounded text-[10px] font-bold border tracking-tight"
                                :class="getActionBadgeClass(log.action)"
                            >
                                {{ log.action }}
                            </div>
                            <div class="text-[10px] text-slate-500 font-medium mt-0.5 truncate max-w-[125px]">
                                {{ log.properties?.metode || log.properties?.metode_logout || log.module }}
                            </div>
                        </td>

                        <td class="py-2.5 px-3.5 align-top">
                            <div class="text-xs text-slate-800 leading-snug font-medium">
                                {{ log.description }}
                            </div>
                            <div
                                v-if="log.action === 'LOGOUT' && log.properties?.waktu_login_terakhir"
                                class="mt-0.5 text-[10px] text-slate-500"
                            >
                                Login terakhir: <span class="font-mono">{{ log.properties.waktu_login_terakhir }}</span>
                            </div>
                        </td>

                        <td class="py-2.5 px-3.5 align-top">
                            <div class="flex items-center gap-1 flex-wrap">
                                <span class="font-mono text-[11px] font-semibold text-slate-900">
                                    {{ log.ip_address || '-' }}
                                </span>
                                <span
                                    v-if="resolveNetworkInfo(log).short_badge !== '-'"
                                    class="px-1.5 py-0.2 rounded text-[9px] font-medium border"
                                    :class="getNetworkBadgeClass(resolveNetworkInfo(log).short_badge + ' ' + resolveNetworkInfo(log).label)"
                                >
                                    {{ resolveNetworkInfo(log).short_badge }}
                                </span>
                            </div>
                            <div
                                class="mt-0.5 text-[10px] font-medium text-slate-700 truncate max-w-[215px]"
                                :title="resolveNetworkInfo(log).name"
                            >
                                {{ resolveNetworkInfo(log).name }}
                            </div>
                            <div
                                class="mt-0.5 inline-flex items-center gap-1 text-[10px] text-slate-500 max-w-[215px]"
                                :title="`${resolveDeviceInfo(log).summary} (${resolveDeviceInfo(log).device_type})`"
                            >
                                <component
                                    :is="getDeviceIcon(resolveDeviceInfo(log).device_type)"
                                    class="w-3 h-3 text-slate-400 shrink-0"
                                />
                                <span class="truncate">{{ resolveDeviceInfo(log).summary }} • {{ resolveDeviceInfo(log).device_type }}</span>
                            </div>
                        </td>

                        <td class="py-2.5 px-3.5 align-top text-center" @click.stop>
                            <button
                                @click="emit('open-detail', log)"
                                type="button"
                                :aria-label="`Lihat detail log aktivitas #${log.id}`"
                                title="Lihat Detail Log"
                                class="p-1.5 text-slate-500 hover:text-slate-900 rounded-lg hover:bg-slate-200/70 focus:outline-none focus:ring-2 focus:ring-slate-900 transition"
                            >
                                <Eye class="w-4 h-4" />
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Empty State (Desktop & Mobile) -->
        <div v-if="!logs.data || logs.data.length === 0" class="py-10 px-4 text-center">
            <div class="w-10 h-10 mx-auto rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mb-2.5">
                <FileText class="w-5 h-5" />
            </div>
            <div class="text-sm font-semibold text-slate-800">Tidak ada log login yang cocok</div>
            <div class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
                Ubah kata kunci, rentang waktu, atau filter status login untuk melihat log lainnya.
            </div>
            <button
                @click="emit('reset-filter')"
                type="button"
                class="mt-3 px-3.5 py-1.5 bg-slate-900 text-white rounded-lg text-xs font-medium hover:bg-slate-800 transition"
            >
                Reset Semua Filter
            </button>
        </div>

        <!-- Pagination -->
        <div v-if="logs.links && logs.links.length > 3" class="px-4 py-3 border-t border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 bg-slate-50/50">
            <div class="text-xs text-slate-500">
                <span class="font-semibold text-slate-900">{{ logs.from || 0 }}</span>–<span class="font-semibold text-slate-900">{{ logs.to || 0 }}</span> dari <span class="font-semibold text-slate-900">{{ logs.total || 0 }}</span> log
            </div>
            <div class="flex flex-wrap items-center gap-1">
                <template v-for="(link, i) in logs.links" :key="i">
                    <span
                        v-if="!link.url"
                        v-html="link.label"
                        class="px-2.5 py-1 text-xs rounded border border-slate-200 text-slate-300 bg-white cursor-not-allowed"
                    ></span>
                    <Link
                        v-else
                        :href="link.url"
                        v-html="link.label"
                        class="px-2.5 py-1 text-xs rounded border transition"
                        :class="link.active
                            ? 'bg-slate-900 text-white border-slate-900 font-semibold'
                            : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100'"
                        preserve-scroll
                    />
                </template>
            </div>
        </div>
    </div>
</template>
