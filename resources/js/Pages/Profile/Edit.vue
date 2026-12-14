<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import DeleteUserForm from './Partials/DeleteUserForm.vue';
import UpdatePasswordForm from './Partials/UpdatePasswordForm.vue';
import { Head, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed, onMounted, watch } from 'vue';
import {
    User,
    Camera,
    UploadCloud,
    CheckCircle2,
    AlertCircle,
    KeyRound,
    Building2,
    Calendar,
    Briefcase,
    Shield,
    Fingerprint,
    Clock,
    Phone,
    Mail,
    CreditCard,
    GraduationCap,
    MapPin,
    Info,
    Save,
    ChevronDown,
    ChevronUp,
} from 'lucide-vue-next';

const props = defineProps({
    mustVerifyEmail: {
        type: Boolean,
        default: false,
    },
    status: {
        type: String,
        default: null,
    },
    userData: {
        type: Object,
        default: () => ({}),
    },
});

const page = usePage();
const user = computed(() => {
    return Object.keys(props.userData || {}).length > 0
        ? props.userData
        : (page.props.auth?.user || {});
});

// File input and preview handling
const fileInput = ref(null);
const selectedFileName = ref('');
const previewUrl = ref(null);
const uploadError = ref('');
const isUploading = ref(false);

// Notification modal state
const swalModal = ref({
    show: false,
    type: 'success', // 'success' | 'error' | 'info'
    title: '',
    message: '',
});

const showSwal = (title, message, type = 'success') => {
    swalModal.value = {
        show: true,
        type,
        title,
        message,
    };
};

const closeSwal = () => {
    swalModal.value.show = false;
};

const checkFlashMessage = () => {
    const flashSuccess = page.props.flash?.success;
    const flashError = page.props.flash?.error;
    if (flashSuccess) {
        showSwal('Berhasil', flashSuccess, 'success');
    } else if (flashError) {
        showSwal('Kesalahan', flashError, 'error');
    }
};

onMounted(() => {
    checkFlashMessage();
});

watch(
    () => page.props.flash,
    () => {
        checkFlashMessage();
    },
    { deep: true }
);

// Photo upload form
const photoForm = useForm({
    foto: null,
    fotoLama: user.value.foto || '',
});

// Form data profil (NIK, No WA & Email)
const profileForm = useForm({
    nik: user.value.nik || '',
    no_wa: user.value.no_wa || '',
    email: user.value.email || '',
});

watch(
    () => user.value,
    (newVal) => {
        if (!profileForm.isDirty) {
            profileForm.nik = newVal.nik || '';
            profileForm.no_wa = newVal.no_wa || '';
            profileForm.email = newVal.email || '';
        }
        photoForm.fotoLama = newVal.foto || '';
    },
    { deep: true, immediate: true }
);

const submitProfile = () => {
    profileForm.patch(route('profile.update'), {
        preserveScroll: true,
        onSuccess: () => {
            showSwal('Berhasil', 'Data profil berhasil diperbarui.', 'success');
        },
        onError: (errors) => {
            const firstMsg = Object.values(errors)[0] || 'Gagal memperbarui data profil.';
            showSwal('Kesalahan', firstMsg, 'error');
        },
    });
};

const triggerFileInput = () => {
    if (fileInput.value) {
        fileInput.value.click();
    }
};

const cancelPhotoPreview = () => {
    previewUrl.value = null;
    selectedFileName.value = '';
    uploadError.value = '';
    photoForm.reset('foto');
    if (fileInput.value) fileInput.value.value = '';
};

const handleFileChange = (e) => {
    uploadError.value = '';
    const file = e.target.files?.[0];
    if (!file) return;

    const allowedExtensions = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
    const fileName = file.name;
    const fileSizeKb = Math.round(file.size / 1024);

    if (fileSizeKb > 2048) {
        uploadError.value = 'Tidak bisa mengunggah foto, maksimal ukuran 2 MB.';
        showSwal('Kesalahan', 'Tidak bisa mengunggah foto, maksimal ukuran 2 MB.', 'error');
        fileInput.value.value = '';
        return;
    }

    const extMatch = fileName.match(/\.([0-9a-z]+)(?:[\?#]|$)/i);
    const ext = extMatch ? extMatch[1].toLowerCase() : '';
    const validExtensions = ['jpg', 'jpeg', 'png', 'webp'];

    if (!validExtensions.includes(ext) && !allowedExtensions.includes(file.type)) {
        uploadError.value = 'Format foto hanya .png / .jpg / .jpeg / .webp.';
        showSwal('Kesalahan', 'Format foto hanya .png / .jpg / .jpeg / .webp.', 'error');
        fileInput.value.value = '';
        return;
    }

    selectedFileName.value = fileName;
    photoForm.foto = file;

    const reader = new FileReader();
    reader.onload = (event) => {
        previewUrl.value = event.target.result;
    };
    reader.readAsDataURL(file);
};

const submitPhoto = () => {
    if (!photoForm.foto) {
        uploadError.value = 'Silakan pilih berkas foto terlebih dahulu.';
        showSwal('Peringatan', 'Silakan pilih berkas foto terlebih dahulu sebelum menekan tombol Simpan Foto.', 'error');
        return;
    }

    isUploading.value = true;
    photoForm.post(route('profile.photo.update'), {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            isUploading.value = false;
            photoForm.reset('foto');
            previewUrl.value = null;
            selectedFileName.value = '';
            if (fileInput.value) fileInput.value.value = '';
            showSwal('Berhasil', 'Foto profil berhasil diperbarui.', 'success');
        },
        onError: (errors) => {
            isUploading.value = false;
            const errMsg = errors.foto || 'Gagal mengunggah foto profil.';
            uploadError.value = errMsg;
            showSwal('Kesalahan', errMsg, 'error');
        },
    });
};

// Safe date formatter for <input type="date"> without UTC day shift
const formatDate = (dateStr) => {
    if (!dateStr) return '';
    try {
        if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
            return dateStr.slice(0, 10);
        }
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return '';
        const year = d.getFullYear();
        const month = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${year}-${month}-${day}`;
    } catch {
        return '';
    }
};

const formatIndoDate = (dateStr) => {
    const iso = formatDate(dateStr);
    if (!iso) return '-';
    const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    const [y, m, d] = iso.split('-');
    return `${parseInt(d, 10)} ${months[parseInt(m, 10) - 1] || ''} ${y}`;
};

const currentPhotoSrc = computed(() => {
    if (previewUrl.value) return previewUrl.value;
    if (user.value.foto_url) return user.value.foto_url;
    if (user.value.foto) return `/upload/foto/${user.value.foto}`;
    return '/upload/foto/default.png';
});

const onImageError = (e) => {
    e.target.src = '/upload/foto/default.png';
};

const workHoursLabel = computed(() => {
    const masuk = user.value.jam_masuk ? String(user.value.jam_masuk).slice(0, 5) : '07:30';
    const pulang = user.value.jam_pulang ? String(user.value.jam_pulang).slice(0, 5) : '16:00';
    return `${masuk} – ${pulang} WIB`;
});

const roleBadgeClass = computed(() => {
    switch (user.value.role) {
        case 'Superadmin':
            return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800/60';
        case 'Kasudin':
            return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800/60';
        case 'Kasi':
            return 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800/60';
        default:
            return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800/60';
    }
});

// Collapsible sections
const showPasswordSection = ref(false);
const showDangerZone = ref(false);
</script>

<template>
    <Head :title="'Profil ' + (user.nama_lengkap || user.name || 'Pegawai')" />

    <AuthenticatedLayout>
        <div class="space-y-6 pb-12">
            <!-- ============================================================ -->
            <!-- HEADER PAGE CARD (Selaras dengan Reminder / Dashboard / DL)  -->
            <!-- ============================================================ -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-white dark:bg-slate-900 p-5 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="p-2.5 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 border border-blue-100 dark:border-blue-900/50 shrink-0">
                        <User class="w-5 h-5" />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-white">
                                Profil Saya
                            </h1>
                            <span
                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border"
                                :class="roleBadgeClass"
                            >
                                {{ user.role || 'Pegawai' }}
                            </span>
                            <span
                                v-if="user.status_user"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/60"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                {{ user.status_user }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Kelola foto profil, informasi kontak, biodata kepegawaian, dan keamanan akun e-Kinerja Sudin Kominfotik Jakarta Utara.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-medium">
                        <Building2 class="w-3.5 h-3.5 text-slate-400" />
                        <span>{{ user.seksi || 'Sudin Kominfotik Jakarta Utara' }}</span>
                    </div>
                    <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700 text-slate-600 dark:text-slate-300 font-medium">
                        <Clock class="w-3.5 h-3.5 text-slate-400" />
                        <span>{{ workHoursLabel }}</span>
                    </div>
                </div>
            </div>

            <!-- ============================================================ -->
            <!-- MAIN 2-COLUMN GRID                                           -->
            <!-- ============================================================ -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                <!-- LEFT COLUMN: IDENTITY SUMMARY & PHOTO UPLOAD -->
                <div class="lg:col-span-4 space-y-6 lg:sticky lg:top-6">
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
                        <!-- Subtle Brand Banner -->
                        <div class="h-24 bg-gradient-to-br from-slate-900 via-blue-900 to-blue-600 relative overflow-hidden">
                            <div class="absolute -right-8 -top-8 w-32 h-32 rounded-full bg-white/10 blur-xl"></div>
                            <div class="absolute left-6 bottom-3 text-[10px] font-bold uppercase tracking-widest text-blue-100/80">
                                Kartu Identitas Pegawai
                            </div>
                        </div>

                        <div class="px-6 pb-6">
                            <!-- Overlapping Avatar -->
                            <div class="-mt-14 flex flex-col items-center text-center">
                                <div class="relative group">
                                    <img
                                        :src="currentPhotoSrc"
                                        @error="onImageError"
                                        alt="Foto Profil"
                                        class="w-28 h-28 rounded-full object-cover ring-4 ring-white dark:ring-slate-900 shadow-md bg-slate-100 dark:bg-slate-800 transition group-hover:brightness-95"
                                    />
                                    <button
                                        type="button"
                                        @click="triggerFileInput"
                                        class="absolute bottom-0.5 right-0.5 w-9 h-9 rounded-full bg-blue-600 hover:bg-blue-700 text-white flex items-center justify-center ring-3 ring-white dark:ring-slate-900 shadow-sm transition cursor-pointer"
                                        title="Ganti Foto Profil"
                                    >
                                        <Camera class="w-4 h-4" />
                                    </button>
                                    <span
                                        v-if="previewUrl"
                                        class="absolute -top-1 -left-2 px-2 py-0.5 bg-emerald-600 text-white text-[10px] font-bold rounded-full shadow-xs"
                                    >
                                        Pratinjau
                                    </span>
                                </div>

                                <h2 class="mt-3.5 text-base font-bold text-slate-900 dark:text-white leading-snug">
                                    {{ user.nama_lengkap || user.name }}
                                </h2>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                    {{ user.posisi_pekerjaan || user.role || 'Pegawai' }}
                                </p>

                                <!-- Quick Metadata Pills -->
                                <div class="mt-4 w-full grid grid-cols-2 gap-2 text-left">
                                    <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200/70 dark:border-slate-700/70">
                                        <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                            PIN Absensi
                                        </span>
                                        <span class="mt-0.5 flex items-center gap-1 text-xs font-mono font-bold text-emerald-700 dark:text-emerald-400">
                                            <Fingerprint class="w-3.5 h-3.5 shrink-0" />
                                            {{ user.pin || '-' }}
                                        </span>
                                    </div>
                                    <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200/70 dark:border-slate-700/70">
                                        <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                            Mulai Kerja
                                        </span>
                                        <span class="mt-0.5 block text-xs font-semibold text-slate-700 dark:text-slate-200 truncate">
                                            {{ formatIndoDate(user.mulai_bekerja) }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Photo Upload Form -->
                            <form @submit.prevent="submitPhoto" class="mt-5 pt-5 border-t border-slate-100 dark:border-slate-800 space-y-3.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                        <Camera class="w-3.5 h-3.5 text-blue-600 dark:text-blue-400" />
                                        Pembaruan Foto Profil
                                    </span>
                                    <span class="text-[10px] font-medium text-slate-400">Maks. 2 MB</span>
                                </div>

                                <input
                                    ref="fileInput"
                                    type="file"
                                    accept="image/png, image/jpeg, image/jpg, image/webp"
                                    class="hidden"
                                    @change="handleFileChange"
                                />

                                <div
                                    @click="triggerFileInput"
                                    class="p-3 rounded-xl border border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/40 hover:bg-blue-50/50 dark:hover:bg-blue-950/30 hover:border-blue-300 dark:hover:border-blue-700 transition cursor-pointer flex items-center gap-2.5"
                                >
                                    <div class="w-8 h-8 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 flex items-center justify-center text-blue-600 dark:text-blue-400 shrink-0">
                                        <UploadCloud class="w-4 h-4" />
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-xs font-semibold text-slate-700 dark:text-slate-200 truncate">
                                            {{ selectedFileName || 'Pilih berkas foto baru...' }}
                                        </p>
                                        <p class="text-[10px] text-slate-400">
                                            PNG, JPG, JPEG, atau WebP
                                        </p>
                                    </div>
                                </div>

                                <p v-if="uploadError" class="text-xs font-semibold text-rose-600 dark:text-rose-400 flex items-center gap-1.5">
                                    <AlertCircle class="w-3.5 h-3.5 shrink-0" />
                                    <span>{{ uploadError }}</span>
                                </p>

                                <div class="flex items-center gap-2">
                                    <button
                                        type="submit"
                                        :disabled="isUploading || !photoForm.foto"
                                        class="flex-1 inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 active:bg-blue-800 disabled:opacity-50 disabled:cursor-not-allowed shadow-xs transition"
                                    >
                                        <UploadCloud class="w-3.5 h-3.5" />
                                        <span>{{ isUploading ? 'Mengunggah...' : 'Simpan Foto' }}</span>
                                    </button>
                                    <button
                                        v-if="previewUrl"
                                        type="button"
                                        @click="cancelPhotoPreview"
                                        class="px-3 py-2 rounded-xl text-xs font-semibold text-slate-600 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 transition"
                                    >
                                        Batal
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- RIGHT COLUMN: BIODATA, PEKERJAAN, KEAMANAN -->
                <div class="lg:col-span-8 space-y-6">

                    <!-- ============================================================ -->
                    <!-- 1. INFORMASI PRIBADI & KONTAK                                -->
                    <!-- ============================================================ -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
                        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 border border-blue-100 dark:border-blue-900/50">
                                    <User class="w-4 h-4" />
                                </div>
                                <div>
                                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                                        Informasi Pribadi & Kontak
                                    </h2>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        Anda dapat memperbarui NIK, Nomor WhatsApp, dan Email secara mandiri.
                                    </p>
                                </div>
                            </div>
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[10px] font-bold bg-blue-50 text-blue-700 border border-blue-200/80 dark:bg-blue-950/50 dark:text-blue-300 dark:border-blue-800/60">
                                Kontak Dapat Diubah
                            </span>
                        </div>

                        <form @submit.prevent="submitProfile" class="p-6 space-y-6">
                            <!-- Editable Fields Highlight Group -->
                            <div class="p-4 rounded-xl bg-blue-50/40 dark:bg-blue-950/20 border border-blue-100/80 dark:border-blue-900/40 space-y-4">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                                    <!-- NIK -->
                                    <div>
                                        <label class="flex items-center gap-1.5 font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                            <CreditCard class="w-3.5 h-3.5 text-blue-600 dark:text-blue-400" />
                                            <span>NIK (16 Digit)</span>
                                        </label>
                                        <input
                                            type="text"
                                            v-model="profileForm.nik"
                                            maxlength="16"
                                            inputmode="numeric"
                                            @input="profileForm.nik = profileForm.nik.replace(/\D/g, '').slice(0, 16)"
                                            placeholder="Isi 16 digit NIK..."
                                            class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-slate-100 text-xs font-mono focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition shadow-2xs"
                                            :class="{ 'border-rose-500 focus:border-rose-500 focus:ring-rose-500/20': profileForm.errors.nik }"
                                        />
                                        <p v-if="profileForm.errors.nik" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium">
                                            {{ profileForm.errors.nik }}
                                        </p>
                                    </div>

                                    <!-- No WhatsApp -->
                                    <div>
                                        <label class="flex items-center gap-1.5 font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                            <Phone class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" />
                                            <span>No. WhatsApp</span>
                                        </label>
                                        <input
                                            type="text"
                                            v-model="profileForm.no_wa"
                                            placeholder="08123456789"
                                            class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-slate-100 text-xs focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition shadow-2xs"
                                            :class="{ 'border-rose-500 focus:border-rose-500 focus:ring-rose-500/20': profileForm.errors.no_wa }"
                                        />
                                        <p v-if="profileForm.errors.no_wa" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium">
                                            {{ profileForm.errors.no_wa }}
                                        </p>
                                    </div>

                                    <!-- Email -->
                                    <div>
                                        <label class="flex items-center gap-1.5 font-bold text-slate-700 dark:text-slate-200 mb-1.5">
                                            <Mail class="w-3.5 h-3.5 text-blue-600 dark:text-blue-400" />
                                            <span>Email</span>
                                        </label>
                                        <input
                                            type="email"
                                            v-model="profileForm.email"
                                            placeholder="nama@email.com"
                                            class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-slate-100 text-xs focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition shadow-2xs"
                                            :class="{ 'border-rose-500 focus:border-rose-500 focus:ring-rose-500/20': profileForm.errors.email }"
                                        />
                                        <p v-if="profileForm.errors.email" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium">
                                            {{ profileForm.errors.email }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-blue-100/80 dark:border-blue-900/40">
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        Pastikan nomor WhatsApp dan email aktif untuk notifikasi sistem.
                                    </p>
                                    <button
                                        type="submit"
                                        :disabled="profileForm.processing"
                                        class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 active:bg-blue-800 disabled:opacity-50 disabled:cursor-not-allowed shadow-xs transition"
                                    >
                                        <Save class="w-3.5 h-3.5" />
                                        <span>{{ profileForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
                                    </button>
                                </div>
                            </div>

                            <!-- Read-Only Master Biodata -->
                            <div>
                                <div class="flex items-center justify-between mb-3">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                        Data Kepegawaian Terpusat (Read-Only)
                                    </span>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                    <!-- Nama Lengkap -->
                                    <div>
                                        <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                            Nama Lengkap
                                        </label>
                                        <input
                                            type="text"
                                            :value="user.nama_lengkap || user.name || '-'"
                                            disabled
                                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 font-medium cursor-not-allowed text-xs"
                                        />
                                    </div>

                                    <!-- Pendidikan Terakhir -->
                                    <div>
                                        <label class="flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                            <GraduationCap class="w-3.5 h-3.5 text-slate-400" />
                                            <span>Pendidikan Terakhir</span>
                                        </label>
                                        <input
                                            type="text"
                                            :value="user.pendidikan_terakhir || '-'"
                                            disabled
                                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                        />
                                    </div>

                                    <!-- Tempat Lahir -->
                                    <div>
                                        <label class="flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                            <MapPin class="w-3.5 h-3.5 text-slate-400" />
                                            <span>Tempat Lahir</span>
                                        </label>
                                        <input
                                            type="text"
                                            :value="user.tempat_lahir || '-'"
                                            disabled
                                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                        />
                                    </div>

                                    <!-- Tanggal Lahir -->
                                    <div>
                                        <label class="flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                            <Calendar class="w-3.5 h-3.5 text-slate-400" />
                                            <span>Tanggal Lahir</span>
                                        </label>
                                        <input
                                            type="text"
                                            :value="formatIndoDate(user.tanggal_lahir)"
                                            disabled
                                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                        />
                                    </div>

                                    <!-- Jenis Kelamin -->
                                    <div>
                                        <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                            Jenis Kelamin
                                        </label>
                                        <input
                                            type="text"
                                            :value="user.jenis_kelamin || '-'"
                                            disabled
                                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                        />
                                    </div>

                                    <!-- Status Pernikahan -->
                                    <div>
                                        <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                            Status Pernikahan
                                        </label>
                                        <input
                                            type="text"
                                            :value="user.status_pernikahan || '-'"
                                            disabled
                                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                        />
                                    </div>

                                    <!-- Nama Instansi -->
                                    <div class="md:col-span-2">
                                        <label class="flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                            <Building2 class="w-3.5 h-3.5 text-slate-400" />
                                            <span>Nama Instansi</span>
                                        </label>
                                        <input
                                            type="text"
                                            :value="user.nama_instansi || 'SUKU DINAS KOMINFOTIK KOTA ADMINISTRASI JAKARTA UTARA'"
                                            disabled
                                            class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                        />
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- ============================================================ -->
                    <!-- 2. PEKERJAAN & KEDINASAN                                     -->
                    <!-- ============================================================ -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
                        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-900/50">
                                    <Briefcase class="w-4 h-4" />
                                </div>
                                <div>
                                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                                        Pekerjaan & Penempatan
                                    </h2>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        Informasi seksi, posisi tugas, jam kerja, dan identitas mesin presensi.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="p-6">
                            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 text-xs">
                                <!-- Seksi -->
                                <div class="md:col-span-5">
                                    <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        Seksi / Unit Kerja
                                    </label>
                                    <input
                                        type="text"
                                        :value="user.seksi || '-'"
                                        disabled
                                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-800 dark:text-slate-200 font-semibold cursor-not-allowed text-xs"
                                    />
                                </div>

                                <!-- Posisi Pekerjaan -->
                                <div class="md:col-span-7">
                                    <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        Posisi Pekerjaan
                                    </label>
                                    <input
                                        type="text"
                                        :value="user.posisi_pekerjaan || user.role || '-'"
                                        disabled
                                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-800 dark:text-slate-200 font-semibold cursor-not-allowed text-xs"
                                    />
                                </div>

                                <!-- Mulai Bekerja -->
                                <div class="md:col-span-4">
                                    <label class="flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        <Calendar class="w-3.5 h-3.5 text-slate-400" />
                                        <span>Mulai Bekerja</span>
                                    </label>
                                    <input
                                        type="text"
                                        :value="formatIndoDate(user.mulai_bekerja)"
                                        disabled
                                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                    />
                                </div>

                                <!-- Jam Kerja -->
                                <div class="md:col-span-4">
                                    <label class="flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        <Clock class="w-3.5 h-3.5 text-slate-400" />
                                        <span>Jam Kerja Kedinasan</span>
                                    </label>
                                    <input
                                        type="text"
                                        :value="workHoursLabel"
                                        disabled
                                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                    />
                                </div>

                                <!-- PIN Fingerprint -->
                                <div class="md:col-span-4" v-if="user.pin">
                                    <label class="flex items-center gap-1 font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        <Fingerprint class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" />
                                        <span>PIN Fingerprint</span>
                                    </label>
                                    <input
                                        type="text"
                                        :value="user.pin"
                                        disabled
                                        class="w-full px-3 py-2 bg-emerald-50/70 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800/60 rounded-xl font-mono text-emerald-800 dark:text-emerald-300 font-bold cursor-not-allowed text-xs"
                                    />
                                </div>

                                <!-- NRK / NIP -->
                                <div class="md:col-span-4" v-if="user.nrk">
                                    <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        NRK / NIP
                                    </label>
                                    <input
                                        type="text"
                                        :value="user.nrk"
                                        disabled
                                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl font-mono text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ============================================================ -->
                    <!-- 3. KEAMANAN & AKUN                                           -->
                    <!-- ============================================================ -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
                        <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <div class="p-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 border border-indigo-100 dark:border-indigo-900/50">
                                    <Shield class="w-4 h-4" />
                                </div>
                                <div>
                                    <h2 class="text-sm font-bold text-slate-900 dark:text-white">
                                        Keamanan & Akun
                                    </h2>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        Kredensial masuk portal e-Kinerja dan pembaruan kata sandi.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="p-6 space-y-5">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                                <!-- Username -->
                                <div>
                                    <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        Username Login
                                    </label>
                                    <input
                                        type="text"
                                        :value="user.username || user.nik || '-'"
                                        disabled
                                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl font-mono text-slate-700 dark:text-slate-300 cursor-not-allowed text-xs"
                                    />
                                </div>

                                <!-- Password -->
                                <div>
                                    <label class="block font-semibold text-slate-600 dark:text-slate-400 mb-1">
                                        Kata Sandi
                                    </label>
                                    <input
                                        type="password"
                                        value="********"
                                        disabled
                                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl text-slate-500 dark:text-slate-400 cursor-not-allowed text-xs"
                                    />
                                </div>
                            </div>

                            <!-- Info Callout -->
                            <div class="p-3.5 bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/80 rounded-xl flex items-start gap-2.5">
                                <Info class="w-4 h-4 text-blue-600 dark:text-blue-400 shrink-0 mt-0.5" />
                                <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                                    Data biodata utama dan penempatan seksi dikelola terpusat oleh Suku Dinas Kominfotik Kota Administrasi Jakarta Utara. Jika terdapat perbedaan data, silakan hubungi Admin Kepegawaian.
                                </p>
                            </div>

                            <!-- Toggle Ubah Kata Sandi Mandiri -->
                            <div class="pt-1 flex flex-wrap items-center justify-between gap-3">
                                <button
                                    type="button"
                                    @click="showPasswordSection = !showPasswordSection"
                                    class="inline-flex items-center gap-2 px-4 py-2 text-xs font-semibold rounded-xl bg-blue-50 hover:bg-blue-100 dark:bg-blue-950/50 dark:hover:bg-blue-950/80 text-blue-700 dark:text-blue-300 border border-blue-200/80 dark:border-blue-800/60 transition"
                                >
                                    <KeyRound class="w-4 h-4 text-blue-600 dark:text-blue-400" />
                                    <span>{{ showPasswordSection ? 'Sembunyikan Formulir Kata Sandi' : 'Ubah Kata Sandi Mandiri' }}</span>
                                    <component :is="showPasswordSection ? ChevronUp : ChevronDown" class="w-3.5 h-3.5" />
                                </button>

                                <button
                                    type="button"
                                    @click="showDangerZone = !showDangerZone"
                                    class="text-[11px] text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 font-medium transition"
                                >
                                    {{ showDangerZone ? 'Tutup Pengaturan Lanjutan' : 'Pengaturan Lanjutan' }}
                                </button>
                            </div>

                            <div v-if="showPasswordSection" class="p-5 bg-slate-50/80 dark:bg-slate-800/50 border border-slate-200/80 dark:border-slate-700/80 rounded-2xl">
                                <UpdatePasswordForm />
                            </div>

                            <div v-if="showDangerZone" class="p-5 bg-rose-50/40 dark:bg-rose-950/20 border border-rose-200/80 dark:border-rose-900/50 rounded-2xl">
                                <DeleteUserForm />
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>

        <!-- ============================================================ -->
        <!-- FEEDBACK MODAL DIALOG (Selaras dengan Palet Aplikasi)        -->
        <!-- ============================================================ -->
        <transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition ease-in duration-150"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div
                v-if="swalModal.show"
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-xs"
                @click.self="closeSwal"
            >
                <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-sm w-full p-6 text-center shadow-xl border border-slate-200/80 dark:border-slate-800 transform transition-all">
                    <div class="mx-auto flex items-center justify-center mb-4">
                        <div
                            v-if="swalModal.type === 'success'"
                            class="w-14 h-14 rounded-2xl bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-800 text-emerald-600 dark:text-emerald-400 flex items-center justify-center"
                        >
                            <CheckCircle2 class="w-7 h-7" />
                        </div>
                        <div
                            v-else-if="swalModal.type === 'error'"
                            class="w-14 h-14 rounded-2xl bg-rose-50 dark:bg-rose-950/60 border border-rose-200 dark:border-rose-800 text-rose-600 dark:text-rose-400 flex items-center justify-center"
                        >
                            <AlertCircle class="w-7 h-7" />
                        </div>
                        <div
                            v-else
                            class="w-14 h-14 rounded-2xl bg-blue-50 dark:bg-blue-950/60 border border-blue-200 dark:border-blue-800 text-blue-600 dark:text-blue-400 flex items-center justify-center"
                        >
                            <Info class="w-7 h-7" />
                        </div>
                    </div>

                    <h3 class="text-base font-bold text-slate-900 dark:text-white mb-1">
                        {{ swalModal.title }}
                    </h3>
                    <p class="text-xs text-slate-600 dark:text-slate-300 mb-5 leading-relaxed">
                        {{ swalModal.message }}
                    </p>

                    <button
                        type="button"
                        @click="closeSwal"
                        :class="[
                            'w-full py-2.5 rounded-xl text-xs font-bold text-white shadow-xs transition',
                            swalModal.type === 'error'
                                ? 'bg-rose-600 hover:bg-rose-700'
                                : 'bg-blue-600 hover:bg-blue-700'
                        ]"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </transition>
    </AuthenticatedLayout>
</template>
