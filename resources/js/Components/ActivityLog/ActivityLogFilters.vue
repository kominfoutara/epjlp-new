<script setup>
import { ref, computed } from 'vue';
import { LogIn, LogOut, Search, ShieldAlert, SlidersHorizontal, X } from 'lucide-vue-next';

const props = defineProps({
    search: { type: String, default: '' },
    role: { type: String, default: 'all' },
    action: { type: String, default: 'all' },
    period: { type: String, default: 'all' },
    dateFrom: { type: String, default: '' },
    dateTo: { type: String, default: '' },
    sensitive: { type: Boolean, default: false },
    availableRoles: { type: Array, default: () => [] },
    availableActions: { type: Array, default: () => [] },
});

const emit = defineEmits([
    'update:search',
    'update:role',
    'update:action',
    'update:dateFrom',
    'update:dateTo',
    'update:sensitive',
    'toggle-login',
    'toggle-logout',
    'toggle-sensitive',
    'select-period',
    'apply',
    'reset',
]);

const showMobileSelects = ref(false);

const periodPills = [
    { key: 'all', label: 'Semua' },
    { key: 'last_hour', label: '1 Jam' },
    { key: 'today', label: 'Hari Ini' },
    { key: 'yesterday', label: 'Kemarin' },
    { key: '7_days', label: '7 Hari' },
    { key: 'this_month', label: 'Bulan Ini' },
    { key: 'custom', label: 'Kustom' },
];

const periodLabels = {
    last_hour: '1 Jam Terakhir',
    today: 'Hari Ini',
    yesterday: 'Kemarin',
    '7_days': '7 Hari Terakhir',
    this_month: 'Bulan Ini',
    custom: 'Tanggal Kustom',
};

const dropdownFilterCount = computed(() => {
    let count = 0;
    if (props.role !== 'all') count += 1;
    if (props.action !== 'all') count += 1;
    return count;
});

const activeChips = computed(() => {
    const chips = [];
    if (props.search) chips.push({ key: 'search', label: `Cari: "${props.search}"` });
    if (props.role !== 'all') chips.push({ key: 'role', label: `Role: ${props.role}` });
    if (props.action !== 'all') chips.push({ key: 'action', label: `Aksi: ${props.action}` });
    if (props.period !== 'all') chips.push({ key: 'period', label: `Rentang: ${periodLabels[props.period] || props.period}` });
    if (props.dateFrom || props.dateTo) chips.push({ key: 'dates', label: `${props.dateFrom || '...'} s/d ${props.dateTo || '...'}` });
    if (props.sensitive) chips.push({ key: 'sensitive', label: 'Login Mencurigakan' });
    return chips;
});

const removeChip = (key) => {
    if (key === 'search') emit('update:search', '');
    if (key === 'role') emit('update:role', 'all');
    if (key === 'action') emit('update:action', 'all');
    if (key === 'period') emit('select-period', 'all');
    if (key === 'dates') {
        emit('update:dateFrom', '');
        emit('update:dateTo', '');
    }
    if (key === 'sensitive') emit('update:sensitive', false);
    if (key !== 'period') emit('apply');
};
</script>

<template>
    <div class="bg-white border border-slate-200 rounded-xl shadow-xs p-3.5 sm:p-4 space-y-2.5">
        <!-- Quick Period Pills + Sensitive Toggle -->
        <div class="flex items-center justify-between gap-2 pb-2.5 border-b border-slate-100">
            <div class="flex items-center gap-1 overflow-x-auto pb-0.5 min-w-0">
                <button
                    v-for="pill in periodPills"
                    :key="pill.key"
                    @click="emit('select-period', pill.key)"
                    type="button"
                    class="px-2.5 py-1 text-xs rounded-lg font-medium whitespace-nowrap transition shrink-0"
                    :class="period === pill.key
                        ? 'bg-slate-900 text-white'
                        : 'bg-slate-100 text-slate-600 hover:bg-slate-200/80 hover:text-slate-900'"
                >
                    {{ pill.label }}
                </button>
            </div>

            <div class="flex items-center gap-1.5 shrink-0">
                <button
                    type="button"
                    @click="emit('toggle-login')"
                    :aria-pressed="action === 'LOGIN' && !sensitive"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium border whitespace-nowrap transition"
                    :class="action === 'LOGIN' && !sensitive
                        ? 'bg-emerald-50 text-emerald-800 border-emerald-300'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                >
                    <LogIn class="w-3.5 h-3.5" :class="action === 'LOGIN' && !sensitive ? 'text-emerald-600' : 'text-slate-400'" />
                    <span>Login</span>
                </button>

                <button
                    type="button"
                    @click="emit('toggle-logout')"
                    :aria-pressed="action === 'LOGOUT' && !sensitive"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium border whitespace-nowrap transition"
                    :class="action === 'LOGOUT' && !sensitive
                        ? 'bg-sky-50 text-sky-800 border-sky-300'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                >
                    <LogOut class="w-3.5 h-3.5" :class="action === 'LOGOUT' && !sensitive ? 'text-sky-600' : 'text-slate-400'" />
                    <span>Log-out</span>
                </button>

                <button
                    type="button"
                    @click="emit('toggle-sensitive')"
                    :aria-pressed="sensitive"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium border whitespace-nowrap transition"
                    :class="sensitive
                        ? 'bg-rose-50 text-rose-800 border-rose-300'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'"
                >
                    <ShieldAlert class="w-3.5 h-3.5" :class="sensitive ? 'text-rose-600' : 'text-slate-400'" />
                    <span>Sensitif</span>
                </button>
            </div>
        </div>

        <!-- Custom Date Range Picker -->
        <div v-if="period === 'custom' || dateFrom || dateTo" class="flex flex-wrap items-center gap-2 pb-0.5">
            <input
                :value="dateFrom"
                @input="emit('update:dateFrom', $event.target.value)"
                type="date"
                aria-label="Tanggal mulai"
                class="text-xs px-2.5 py-1.5 rounded-lg border-slate-200 text-slate-700 focus:ring-slate-900 focus:border-slate-900"
            />
            <span class="text-xs text-slate-400">s/d</span>
            <input
                :value="dateTo"
                @input="emit('update:dateTo', $event.target.value)"
                type="date"
                aria-label="Tanggal akhir"
                class="text-xs px-2.5 py-1.5 rounded-lg border-slate-200 text-slate-700 focus:ring-slate-900 focus:border-slate-900"
            />
            <button
                @click="emit('apply')"
                type="button"
                class="px-3 py-1.5 bg-slate-900 text-white text-xs font-semibold rounded-lg hover:bg-slate-800 transition"
            >
                Terapkan
            </button>
        </div>

        <!-- Baris Pencarian & Filter Dinamis -->
        <div class="grid grid-cols-1 md:grid-cols-12 gap-2 items-center">
            <div class="md:col-span-5 flex items-center gap-2">
                <div class="relative flex-1">
                    <Search class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                    <input
                        :value="search"
                        @input="emit('update:search', $event.target.value)"
                        @keydown.enter="emit('apply')"
                        type="text"
                        aria-label="Cari log aktivitas login"
                        placeholder="Cari user, IP, jaringan (Wi-Fi/LAN), perangkat, browser..."
                        class="block w-full pl-8 pr-7 py-1.5 text-xs border border-slate-200 rounded-lg bg-slate-50/50 text-slate-800 placeholder-slate-400 focus:bg-white focus:ring-1 focus:ring-slate-900 focus:border-slate-900"
                    />
                    <button
                        v-if="search"
                        type="button"
                        aria-label="Hapus kata kunci pencarian"
                        @click="emit('update:search', ''); emit('apply')"
                        class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700"
                    >
                        <X class="w-3.5 h-3.5" />
                    </button>
                </div>

                <!-- Toggle Filter Dropdown di Mobile -->
                <button
                    type="button"
                    @click="showMobileSelects = !showMobileSelects"
                    :aria-expanded="showMobileSelects"
                    class="md:hidden inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium rounded-lg border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 shrink-0"
                >
                    <SlidersHorizontal class="w-3.5 h-3.5 text-slate-500" />
                    <span>Filter</span>
                    <span v-if="dropdownFilterCount > 0" class="px-1 rounded bg-slate-900 text-white text-[10px]">
                        {{ dropdownFilterCount }}
                    </span>
                </button>
            </div>

            <!-- Select Controls (selalu tampil di md+, toggleable di mobile) -->
            <div
                class="md:col-span-5 grid-cols-1 sm:grid-cols-2 gap-2"
                :class="showMobileSelects ? 'grid' : 'hidden md:grid'"
            >
                <select
                    :value="role"
                    @change="emit('update:role', $event.target.value); emit('apply')"
                    aria-label="Filter berdasarkan role pengguna"
                    class="block w-full py-1.5 px-2.5 text-xs border border-slate-200 rounded-lg bg-white text-slate-700 focus:ring-slate-900 focus:border-slate-900"
                >
                    <option value="all">Semua Role</option>
                    <option v-for="r in availableRoles" :key="r" :value="r">{{ r }}</option>
                </select>

                <select
                    :value="action"
                    @change="emit('update:action', $event.target.value); emit('apply')"
                    aria-label="Filter berdasarkan status login"
                    class="block w-full py-1.5 px-2.5 text-xs border border-slate-200 rounded-lg bg-white text-slate-700 focus:ring-slate-900 focus:border-slate-900"
                >
                    <option value="all">Semua Aksi Login</option>
                    <option v-for="act in availableActions" :key="act" :value="act">{{ act }}</option>
                </select>
            </div>

            <div class="md:col-span-2 flex items-center gap-2" :class="showMobileSelects || activeChips.length > 0 ? 'flex' : 'hidden md:flex'">
                <button
                    @click="emit('apply')"
                    type="button"
                    class="flex-1 py-1.5 px-3 text-xs font-semibold rounded-lg text-white bg-slate-900 hover:bg-slate-800 transition text-center"
                >
                    Cari
                </button>
                <button
                    @click="emit('reset')"
                    type="button"
                    class="py-1.5 px-2.5 text-xs font-medium rounded-lg text-slate-600 bg-slate-100 hover:bg-slate-200 transition"
                >
                    Reset
                </button>
            </div>
        </div>

        <!-- Active Filter Chips -->
        <div v-if="activeChips.length > 0" class="flex flex-wrap items-center gap-1.5 pt-0.5">
            <span class="text-[11px] text-slate-400 mr-0.5">Aktif:</span>
            <button
                v-for="chip in activeChips"
                :key="chip.key"
                type="button"
                @click="removeChip(chip.key)"
                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium bg-slate-100 text-slate-700 hover:bg-slate-200 border border-slate-200 transition"
            >
                <span>{{ chip.label }}</span>
                <X class="w-3 h-3 text-slate-500" />
            </button>
        </div>
    </div>
</template>
