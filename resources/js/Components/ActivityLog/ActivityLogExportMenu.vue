<script setup>
import { ref, nextTick, onMounted, onUnmounted } from 'vue';
import { ChevronDown, Download, FileSpreadsheet, FileText } from 'lucide-vue-next';

defineProps({
    excelUrl: { type: String, required: true },
    csvSemicolonUrl: { type: String, required: true },
    csvCommaUrl: { type: String, required: true },
    totalCount: { type: Number, default: 0 },
});

const isOpen = ref(false);
const containerRef = ref(null);
const triggerRef = ref(null);

const toggleMenu = () => {
    isOpen.value = !isOpen.value;
};

const closeMenu = async (restoreFocus = false) => {
    if (!isOpen.value) return;
    isOpen.value = false;
    if (restoreFocus) {
        await nextTick();
        triggerRef.value?.focus();
    }
};

const handleOutsideClick = (event) => {
    if (isOpen.value && containerRef.value && !containerRef.value.contains(event.target)) {
        isOpen.value = false;
    }
};

const handleKeydown = (event) => {
    if (event.key === 'Escape' && isOpen.value) {
        event.stopPropagation();
        closeMenu(true);
    }
};

onMounted(() => {
    document.addEventListener('mousedown', handleOutsideClick);
    document.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('mousedown', handleOutsideClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="containerRef" class="relative inline-block text-left">
        <button
            ref="triggerRef"
            type="button"
            @click="toggleMenu"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg text-white bg-slate-900 hover:bg-slate-800 shadow-xs focus:outline-none focus:ring-2 focus:ring-slate-900 focus:ring-offset-1 transition"
        >
            <Download class="w-3.5 h-3.5 shrink-0" />
            <span>Ekspor Data</span>
            <ChevronDown class="w-3.5 h-3.5 text-slate-300 transition-transform" :class="{ 'rotate-180': isOpen }" />
        </button>

        <Transition
            enter-active-class="transition duration-120 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-90 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="isOpen"
                role="menu"
                aria-label="Pilih format ekspor log aktivitas login"
                class="absolute right-0 mt-1.5 w-72 sm:w-80 max-w-[calc(100vw-2rem)] rounded-xl bg-white border border-slate-200 shadow-lg p-1.5 z-40 origin-top-right"
            >
                <div class="px-2.5 py-1.5 border-b border-slate-100 mb-1 flex items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold text-slate-700">Format Ekspor Rapi</span>
                    <span class="text-[10px] font-mono text-slate-500">
                        {{ totalCount.toLocaleString('id-ID') }} log
                    </span>
                </div>

                <a
                    :href="excelUrl"
                    role="menuitem"
                    @click="closeMenu(false)"
                    class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 focus:bg-slate-50 focus:outline-none transition group"
                >
                    <div class="w-7 h-7 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center shrink-0 mt-0.5">
                        <FileSpreadsheet class="w-4 h-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="text-xs font-semibold text-slate-900 group-hover:text-slate-950">Excel Terformat (.xlsx)</span>
                            <span class="px-1.5 py-0.2 rounded text-[9px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                Rapi
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 leading-snug mt-0.5">
                            Kop resmi, kolom terukur, freeze header &amp; warna status spam.
                        </p>
                    </div>
                </a>

                <a
                    :href="csvSemicolonUrl"
                    role="menuitem"
                    @click="closeMenu(false)"
                    class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 focus:bg-slate-50 focus:outline-none transition group"
                >
                    <div class="w-7 h-7 rounded-lg bg-sky-50 border border-sky-200 text-sky-700 flex items-center justify-center shrink-0 mt-0.5">
                        <FileText class="w-4 h-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-semibold text-slate-900">CSV Excel Indonesia (;)</div>
                        <p class="text-[11px] text-slate-500 leading-snug mt-0.5">
                            Pemisah titik koma (;), kolom langsung rapi saat dibuka di Excel Windows.
                        </p>
                    </div>
                </a>

                <a
                    :href="csvCommaUrl"
                    role="menuitem"
                    @click="closeMenu(false)"
                    class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 focus:bg-slate-50 focus:outline-none transition group"
                >
                    <div class="w-7 h-7 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 flex items-center justify-center shrink-0 mt-0.5">
                        <FileText class="w-4 h-4" />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-semibold text-slate-900">CSV Standar (,)</div>
                        <p class="text-[11px] text-slate-500 leading-snug mt-0.5">
                            Pemisah koma (,) standar RFC 4180 untuk Google Sheets &amp; import data.
                        </p>
                    </div>
                </a>
            </div>
        </Transition>
    </div>
</template>
