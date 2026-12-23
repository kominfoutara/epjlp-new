<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    MapPin,
    Camera,
    Calendar,
    Building2,
    CheckCircle2,
    Clock,
    AlertCircle,
    AlertTriangle,
    Plus,
    X,
    ExternalLink,
    UploadCloud,
    RotateCcw,
    SwitchCamera,
    ShieldCheck,
    RefreshCw,
    Lock,
    Compass,
    Navigation,
    Smartphone,
    Monitor,
    Maximize2,
    User,
    FileText,
    FileSpreadsheet,
    Printer,
    Download,
    ChevronLeft,
    ChevronRight,
} from 'lucide-vue-next';

const page = usePage();
const authUser = computed(() => page.props.auth?.user || {});

const props = defineProps({
    isPjlp: Boolean,
    canVerify: Boolean,
    isKasudin: Boolean,
    isSuperadmin: Boolean,
    list: Object,
    filters: Object,
    seksiList: Array,
    pendingDinasLuarCount: Number,
});

const isKasudin = computed(() => {
    if (typeof props.isKasudin === 'boolean') {
        return props.isKasudin;
    }
    return authUser.value?.role === 'Kasudin';
});

const isSuperadmin = computed(() => {
    if (typeof props.isSuperadmin === 'boolean') {
        return props.isSuperadmin;
    }
    return authUser.value?.role === 'Superadmin';
});

const canVerify = computed(() => {
    if (typeof props.canVerify === 'boolean') {
        return props.canVerify && !isKasudin.value;
    }
    return !props.isPjlp && authUser.value?.role !== 'Superadmin' && authUser.value?.role !== 'Kasudin';
});

const filterMonth = ref(props.filters.bulan === 'all' ? '' : (props.filters.bulan || new Date().toISOString().slice(0, 7)));

const curDateDl = new Date();
const curMonthDefaultDl = String(curDateDl.getMonth() + 1).padStart(2, '0');
const curYearDefaultDl = String(curDateDl.getFullYear());

const selectedDlMonth = ref(filterMonth.value && filterMonth.value.includes('-') ? filterMonth.value.split('-')[1] : (filterMonth.value ? curMonthDefaultDl : ''));
const selectedDlYear = ref(filterMonth.value && filterMonth.value.includes('-') ? filterMonth.value.split('-')[0] : (filterMonth.value ? curYearDefaultDl : ''));

const monthsListDl = [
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
const availableYearsDl = [curDateDl.getFullYear() - 2, curDateDl.getFullYear() - 1, curDateDl.getFullYear(), curDateDl.getFullYear() + 1];

const onDlPeriodChange = () => {
    if (!selectedDlMonth.value) selectedDlMonth.value = curMonthDefaultDl;
    if (!selectedDlYear.value) selectedDlYear.value = curYearDefaultDl;
    filterMonth.value = `${selectedDlYear.value}-${selectedDlMonth.value}`;
    applyFilter();
};

const handleClearPeriod = () => {
    selectedDlMonth.value = '';
    selectedDlYear.value = '';
    clearMonthFilter();
};
const filterStatus = ref(props.filters.status || '');
const filterSeksi = ref(props.filters.seksi_id || '');

// Export Laporan Dinas Luar (Excel & PDF)
const exportDlExcel = () => {
    const params = new URLSearchParams();
    if (filterMonth.value) {
        params.append('bulan', filterMonth.value);
    } else {
        params.append('bulan', 'all');
    }
    if (filterStatus.value) {
        params.append('status', filterStatus.value);
    }
    if (filterSeksi.value) {
        params.append('seksi_id', filterSeksi.value);
    }
    window.location.href = route('dinas-luar.export.excel') + '?' + params.toString();
};

const exportDlPdf = () => {
    const params = new URLSearchParams();
    if (filterMonth.value) {
        params.append('bulan', filterMonth.value);
    } else {
        params.append('bulan', 'all');
    }
    if (filterStatus.value) {
        params.append('status', filterStatus.value);
    }
    if (filterSeksi.value) {
        params.append('seksi_id', filterSeksi.value);
    }
    window.open(route('dinas-luar.export.pdf') + '?' + params.toString(), '_blank');
};

// Form Pengajuan DL
const showModal = ref(false);
const dlForm = useForm({
    tipe: 'DL PENUH',
    waktu: '',
    tanggal_selesai: '',
    keterangan: '',
    latitude: null,
    longitude: null,
    alamat: '',
    foto: null, // Swafoto Kamera (Opsional)
    berkas_pdf: null, // Berkas Dokumen PDF SPT (Opsional)
});
const cutiCalendarDays = computed(() => {
    if (!dlForm.waktu || !dlForm.tanggal_selesai || dlForm.tanggal_selesai < dlForm.waktu) return 0;
    return Math.floor((Date.parse(`${dlForm.tanggal_selesai}T00:00:00Z`) - Date.parse(`${dlForm.waktu}T00:00:00Z`)) / 86400000) + 1;
});
const formatDlPeriod = (dl, dateStyle = 'medium') => {
    if (!dl.waktu) return '-';
    if (dl.tipe === 'CUTI') {
        const start = new Date(`${dl.waktu.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { dateStyle });
        const end = dl.tanggal_selesai
            ? new Date(`${dl.tanggal_selesai.slice(0, 10)}T00:00:00`).toLocaleDateString('id-ID', { dateStyle })
            : start;
        return start === end ? start : `${start} s.d. ${end}`;
    }
    return `${new Date(dl.waktu).toLocaleString('id-ID', { dateStyle, timeStyle: 'short' })} WIB`;
};

// Status kelengkapan swafoto (Opsional)
const hasSwafoto = computed(() => {
    return !!dlForm.foto && typeof dlForm.foto === 'string' && dlForm.foto.length > 0;
});

// Webcam & Realtime GPS State
const useWebcam = ref(false);
const videoRef = ref(null);
const canvasRef = ref(null);
const capturedImage = ref(null);
const facingMode = ref('user'); // Default kamera depan untuk swafoto kehadiran
const isFlipped = ref(true); // Anti-mirror untuk kamera depan
let mediaStream = null;
const photoError = ref('');
const videoActualAspect = ref(16 / 9);

// Interaktivitas Kamera (Tap to Focus & Shutter Flash)
const focusRing = ref({ show: false, x: 0, y: 0 });
let focusTimer = null;
const isShutterFlashing = ref(false);

// Deteksi Adaptif Otomatis Perangkat (Mobile HP vs Desktop/Laptop) & Sensor Kamera
const isMobileDevice = ref(false);
const isScreenPortrait = ref(true);
const availableCameras = ref([]);
const currentCameraLabel = ref('');

const detectDevice = () => {
    if (typeof window === 'undefined') return;
    const matchPortrait = window.matchMedia ? window.matchMedia('(orientation: portrait)').matches : false;
    isScreenPortrait.value = matchPortrait || (window.innerHeight > window.innerWidth);

    const ua = navigator.userAgent || '';
    const isMobileUA = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(ua);
    const hasTouch = (navigator.maxTouchPoints && navigator.maxTouchPoints > 1);
    const isSmallScreen = window.innerWidth <= 1024;

    isMobileDevice.value = isMobileUA || (hasTouch && isSmallScreen);
};

const handleViewfinderClick = (event) => {
    if (!videoRef.value) return;
    const rect = event.currentTarget.getBoundingClientRect();
    const x = event.clientX - rect.left;
    const y = event.clientY - rect.top;

    focusRing.value = { show: true, x, y };

    if (focusTimer) clearTimeout(focusTimer);
    focusTimer = setTimeout(() => {
        focusRing.value.show = false;
    }, 1000);
};

const enumerateCameras = async () => {
    try {
        if (typeof navigator !== 'undefined' && navigator.mediaDevices && navigator.mediaDevices.enumerateDevices) {
            const devices = await navigator.mediaDevices.enumerateDevices();
            availableCameras.value = devices.filter(d => d.kind === 'videoinput');
        }
    } catch (e) {
        console.warn('Gagal membaca perangkat kamera:', e);
    }
};

const hasMultipleCameras = computed(() => {
    return availableCameras.value.length > 1 || isMobileDevice.value;
});

// Otomatis 100% responsif mengikuti orientasi fisik perangkat (HP Tegak / Landscape)
const isDevicePortrait = computed(() => isScreenPortrait.value);

const viewfinderContainerClass = computed(() => {
    if (isDevicePortrait.value) {
        // Mode HP Tegak: aspect ratio 3/4 vertikal proporsional
        return 'aspect-[3/4] max-h-[58vh] sm:max-h-[460px] max-w-[340px] sm:max-w-[380px] w-full mx-auto';
    }
    // Mode Layar Lebar (Desktop / HP Mendatar): aspect ratio 16/9 horizontal
    return 'aspect-video max-h-[48vh] sm:max-h-[380px] max-w-full w-full mx-auto';
});

// Realtime GPS & Clock State (100% Free Resources via HTML5 Geolocation API & OSM Nominatim)
const geoCoords = ref({
    latitude: null,
    longitude: null,
    accuracy: null,
    altitude: null,
});
const geoAddress = ref('');
const geoLoading = ref(false);
const geoError = ref(null);
const currentTime = ref('');
let watchId = null;
let clockTimer = null;
let lastGeocodePos = null;

// Validasi Sensor GPS (Aktif & Koordinat Terkunci Realtime)
const hasGpsLocation = computed(() => {
    return geoCoords.value.latitude !== null && geoCoords.value.longitude !== null;
});

// Unggah Berkas & Auto-Compress State (Khusus Dokumen PDF)
const isUploadedFile = ref(false);
const isUploadedPdf = ref(false);
const uploadedPdfInfo = ref(null);
const compressionNotice = ref('');

// Photo & Document Preview Modal
const previewPhotoUrl = ref(null);

const formatPhotoUrl = (path) => {
    if (!path) return '';
    if (path.startsWith('http://') || path.startsWith('https://') || path.startsWith('data:')) {
        return path;
    }
    let cleanPath = path.replace(/^\/?storage\//, '').replace(/^\//, '');
    if (!cleanPath.startsWith('dinas_luar/')) {
        cleanPath = 'dinas_luar/' + cleanPath;
    }
    return '/storage/' + cleanPath;
};

const handleImgError = (event) => {
    event.target.onerror = null;
    event.target.src = 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 24 24" fill="none" stroke="%2394a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>';
};

const onModalImgError = (event) => {
    event.target.onerror = null;
    event.target.src = 'data:image/svg+xml;utf8,<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 24 24" fill="none" stroke="%2394a3b8" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/></svg>';
};

const openPreview = (photoPath) => {
    if (!photoPath) return;
    const url = formatPhotoUrl(photoPath);
    if (url.toLowerCase().endsWith('.pdf')) {
        window.open(url, '_blank');
        return;
    }
    previewPhotoUrl.value = url;
};

// Bulk Verification State
const selectedIds = ref([]);
const isSubmittingBulk = ref(false);

// Daftar pengajuan pada halaman aktif yang berstatus Menunggu (hanya status ini yang dapat diverifikasi)
const pendingList = computed(() => {
    return (props.list?.data || []).filter(dl => dl.status_verifikasi === 'Menunggu');
});

// Apakah semua pengajuan 'Menunggu' pada halaman aktif telah tercentang
const isAllSelectableSelected = computed(() => {
    if (pendingList.value.length === 0) return false;
    return pendingList.value.every(dl => selectedIds.value.includes(dl.id));
});

// Indeterminate state untuk checkbox pilih semua jika sebagian terpilih
const isSelectAllIndeterminate = computed(() => {
    const selectedPendingCount = pendingList.value.filter(dl => selectedIds.value.includes(dl.id)).length;
    return selectedPendingCount > 0 && selectedPendingCount < pendingList.value.length;
});

const selectAllCheckboxRef = ref(null);
watch([isSelectAllIndeterminate, selectAllCheckboxRef], ([val, el]) => {
    if (el) {
        el.indeterminate = Boolean(val);
    }
});

// Toggle pilih semua hanya untuk item berstatus Menunggu
const toggleSelectAll = (checked) => {
    if (checked) {
        selectedIds.value = pendingList.value.map(dl => dl.id);
    } else {
        selectedIds.value = [];
    }
};

// Reset selectedIds jika data list halaman berubah
watch(() => props.list, () => {
    selectedIds.value = [];
}, { deep: true });

const applyFilter = (pageNumber = 1) => {
    router.get(route('dinas-luar.index'), {
        bulan: filterMonth.value ? filterMonth.value : 'all',
        status: filterStatus.value || undefined,
        seksi_id: filterSeksi.value || undefined,
        page: pageNumber,
    }, { preserveState: true, replace: true });
};

const goToPage = (pageOrUrl) => {
    if (!pageOrUrl) return;

    let targetPage = 1;
    if (typeof pageOrUrl === 'number') {
        targetPage = pageOrUrl;
    } else if (typeof pageOrUrl === 'string') {
        try {
            const parsed = new URL(pageOrUrl, window.location.origin);
            targetPage = parsed.searchParams.get('page') || 1;
        } catch {
            const match = pageOrUrl.match(/page=(\d+)/);
            targetPage = match ? match[1] : 1;
        }
    }

    router.get(route('dinas-luar.index'), {
        bulan: filterMonth.value ? filterMonth.value : 'all',
        status: filterStatus.value || undefined,
        seksi_id: filterSeksi.value || undefined,
        page: targetPage,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const formatPaginationLabel = (label) => {
    if (!label) return '';
    if (label.includes('Previous') || label.includes('&laquo;') || label.includes('pagination.previous')) {
        return '<';
    }
    if (label.includes('Next') || label.includes('&raquo;') || label.includes('pagination.next')) {
        return '>';
    }
    return label;
};

const clearMonthFilter = () => {
    filterMonth.value = '';
    applyFilter();
};

const showAllPending = () => {
    filterMonth.value = '';
    filterStatus.value = 'Menunggu';
    applyFilter();
};

// Deteksi Insecure Context (HTTP vs HTTPS di peramban mobile)
const isInsecureHttp = computed(() => {
    if (typeof window === 'undefined') return false;
    const isLocal = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
    return !window.isSecureContext && !isLocal && window.location.protocol !== 'https:';
});


const switchToHttps = () => {
    if (typeof window === 'undefined') return;
    const port = window.location.port;
    // Jika port 8000 atau port 80, beralih ke port standar HTTPS 443
    const portPart = (port === '8000' || port === '80' || !port) ? '' : ':' + port;
    const targetUrl = 'https://' + window.location.hostname + portPart + window.location.pathname + window.location.search;
    window.location.href = targetUrl;
};

// ============================================================
// REALTIME LOCATION & CLOCK SERVICES (100% FREE & UNLIMITED)
// ============================================================
const updateCurrentTime = () => {
    const now = new Date();
    const options = {
        weekday: 'long',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    };
    currentTime.value = `${now.toLocaleDateString('id-ID', options)} • ${now.toLocaleTimeString('id-ID', { hour12: false })} WIB`;
};

const startRealtimeLocation = () => {
    if (typeof window === 'undefined') return;

    if (!navigator.geolocation) {
        geoError.value = 'Perangkat / peramban Anda tidak mendukung Geolocation.';
        return;
    }

    geoLoading.value = true;
    if (isInsecureHttp.value) {
        geoError.value = 'Koneksi HTTP terdeteksi: Browser HP memblokir GPS pada protokol HTTP. Silakan gunakan tautan HTTPS.';
    } else {
        geoError.value = null;
    }

    updateCurrentTime();
    if (!clockTimer) {
        clockTimer = setInterval(updateCurrentTime, 1000);
    }

    if (watchId !== null) {
        navigator.geolocation.clearWatch(watchId);
        watchId = null;
    }

    // Handler umum ketika koordinat posisi berhasil diterima
    const handleSuccessPosition = (pos, source = 'gps') => {
        geoLoading.value = false;
        geoError.value = null;

        const lat = pos.coords.latitude;
        const lng = pos.coords.longitude;
        const acc = Math.round(pos.coords.accuracy || 0);
        const alt = pos.coords.altitude ? Math.round(pos.coords.altitude) : null;

        geoCoords.value = {
            latitude: lat,
            longitude: lng,
            accuracy: acc,
            altitude: alt,
        };

        dlForm.latitude = Number(lat.toFixed(6));
        dlForm.longitude = Number(lng.toFixed(6));

        // Format koordinat instan agar form dan watermark segera terisi
        if (!dlForm.alamat || dlForm.alamat.startsWith('Mendeteksi')) {
            const coordText = `Lat: ${lat.toFixed(6)}, Long: ${lng.toFixed(6)} (Akurasi: ±${acc}m)`;
            geoAddress.value = coordText;
            dlForm.alamat = coordText;
        }

        // Jalankan pencarian nama jalan/wilayah secara asinkron
        if (shouldGeocode(lat, lng)) {
            fetchReverseGeocode(lat, lng, acc);
        }
    };

    // TIER 1: FAST INSTANT FIX (Low accuracy / cached network location - respon <500ms di HP)
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            handleSuccessPosition(pos, 'fast');
            initHighAccuracyWatcher();
        },
        (err) => {
            console.warn('Fast geolocation fix unavailable, continuing to high accuracy satellite...', err);
            initHighAccuracyWatcher();
        },
        {
            enableHighAccuracy: false,
            maximumAge: 300000, // Gunakan posisi cache hingga 5 menit jika tersedia
            timeout: 6000,
        }
    );

    // TIER 2: HIGH ACCURACY SATELLITE FIX (watchPosition)
    const initHighAccuracyWatcher = () => {
        if (watchId !== null) return;

        watchId = navigator.geolocation.watchPosition(
            (pos) => {
                handleSuccessPosition(pos, 'satellite');
            },
            (err) => {
                // Jika sudah mendapatkan posisi dari Tier 1 (jaringan/Wi-Fi), pertahankan posisi tersebut
                if (geoCoords.value.latitude !== null) {
                    geoLoading.value = false;
                    return;
                }

                geoLoading.value = false;
                let msg = 'Sinyal GPS lemah / belum terdeteksi.';
                if (err.code === err.PERMISSION_DENIED) {
                    if (isInsecureHttp.value) {
                        msg = 'Browser memblokir GPS pada protokol HTTP. Silakan klik tombol "Beralih ke HTTPS" di atas.';
                    } else {
                        msg = 'Izin akses GPS ditolak peramban. Silakan aktifkan izin lokasi di Pengaturan Browser.';
                    }
                } else if (err.code === err.POSITION_UNAVAILABLE) {
                    msg = 'Sensor lokasi perangkat tidak aktif. Pastikan GPS HP Anda menyala.';
                } else if (err.code === err.TIMEOUT) {
                    msg = 'Pencarian satelit GPS memakan waktu lebih lama. Mencoba menggunakan lokasi jaringan seluler...';
                    navigator.geolocation.getCurrentPosition(
                        (p) => handleSuccessPosition(p, 'fallback'),
                        () => {
                            geoError.value = 'Sensor GPS HP belum mendapatkan sinyal satelit. Pastikan Anda berada di area terbuka.';
                        },
                        { enableHighAccuracy: false, timeout: 12000, maximumAge: 600000 }
                    );
                    return;
                }
                geoError.value = msg;
            },
            {
                enableHighAccuracy: true,
                maximumAge: 5000,
                timeout: 20000, // 20 detik toleransi satelit
            }
        );
    };
};

const stopRealtimeLocation = () => {
    if (watchId !== null) {
        navigator.geolocation.clearWatch(watchId);
        watchId = null;
    }
    if (clockTimer) {
        clearInterval(clockTimer);
        clockTimer = null;
    }
};

const shouldGeocode = (lat, lng) => {
    if (!lastGeocodePos) return true;
    const dLat = Math.abs(lat - lastGeocodePos.lat);
    const dLng = Math.abs(lng - lastGeocodePos.lng);
    return (dLat > 0.0004 || dLng > 0.0004);
};

const fetchReverseGeocode = async (lat, lng, acc) => {
    lastGeocodePos = { lat, lng };
    try {
        const controller = new AbortController();
        const timeoutId = setTimeout(() => controller.abort(), 4000); // 4 detik timeout
        const url = `https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&accept-language=id`;
        const res = await fetch(url, {
            headers: { 'Accept': 'application/json' },
            signal: controller.signal
        });
        clearTimeout(timeoutId);

        if (res.ok) {
            const data = await res.json();
            const addr = data.address || {};
            const street = addr.road || addr.pedestrian || addr.suburb || addr.neighbourhood || '';
            const subdistrict = addr.village || addr.suburb || addr.city_district || '';
            const city = addr.city || addr.town || addr.county || 'Kota Jakarta Utara';

            const segments = [data.name || street, subdistrict, city].filter(Boolean);
            const finalAddress = segments.length > 0 ? segments.join(', ') : (data.display_name || '');
            if (finalAddress) {
                geoAddress.value = finalAddress;
                dlForm.alamat = finalAddress;
                return;
            }
        }
    } catch (e) {
        console.warn('OSM Nominatim fallback to coordinate format', e);
    }

    const coordText = `Lat: ${lat.toFixed(6)}, Long: ${lng.toFixed(6)} (Akurasi: ±${acc}m)`;
    geoAddress.value = coordText;
    dlForm.alamat = coordText;
};

// ============================================================
// CAMERA STREAM & GEOTAG WATERMARKING (CLIENT-SIDE FREE & DEVICE-ADAPTIVE)
// ============================================================
const truncateCanvasText = (ctx, text, maxWidth) => {
    if (!text) return '';
    if (ctx.measureText(text).width <= maxWidth) return text;
    let truncated = text;
    while (truncated.length > 0 && ctx.measureText(truncated + '...').width > maxWidth) {
        truncated = truncated.slice(0, -1);
    }
    return truncated ? (truncated + '...') : text;
};

const startCamera = async () => {
    photoError.value = '';

    // Validasi Sensor GPS: Kamera terkunci jika GPS belum aktif atau titik lokasi realtime belum didapatkan
    if (!hasGpsLocation.value) {
        photoError.value = 'Kamera terkunci: Anda wajib menyalakan GPS perangkat dan menunggu koordinat titik lokasi realtime didapatkan sebelum membuka kamera.';
        startRealtimeLocation();
        return;
    }

    useWebcam.value = true;
    startRealtimeLocation();
    detectDevice();
    await enumerateCameras();

    if (typeof navigator === 'undefined' || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        photoError.value = 'Browser atau perangkat ini tidak mendukung akses kamera langsung (getUserMedia API tidak tersedia).';
        useWebcam.value = false;
        return;
    }

    try {
        if (mediaStream) {
            mediaStream.getTracks().forEach(track => track.stop());
            mediaStream = null;
        }

        // Tentukan resolusi ideal otomatis sesuai orientasi perangkat fisik
        const isPortrait = isScreenPortrait.value;
        const widthConstraint = isPortrait ? { ideal: 720, max: 1080 } : { ideal: 1280, max: 1920 };
        const heightConstraint = isPortrait ? { ideal: 1280, max: 1920 } : { ideal: 720, max: 1080 };

        try {
            // Level 1: Constraint optimal sesuai orientasi perangkat
            mediaStream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: { ideal: facingMode.value },
                    width: widthConstraint,
                    height: heightConstraint,
                },
                audio: false,
            });
        } catch (level1Err) {
            console.warn('Level 1 camera constraints failed, falling back to Level 2', level1Err);
            try {
                // Level 2: Fallback ideal facingMode tanpa batasan resolusi
                mediaStream = await navigator.mediaDevices.getUserMedia({
                    video: {
                        facingMode: { ideal: facingMode.value },
                    },
                    audio: false,
                });
            } catch (level2Err) {
                console.warn('Level 2 camera constraints failed, falling back to basic video', level2Err);
                // Level 3: Fallback ke perangkat video default apa pun yang ada
                mediaStream = await navigator.mediaDevices.getUserMedia({
                    video: true,
                    audio: false,
                });
            }
        }

        if (videoRef.value) {
            videoRef.value.srcObject = mediaStream;
        }

        // Baca metadata track aktif
        const videoTrack = mediaStream.getVideoTracks()[0];
        if (videoTrack) {
            currentCameraLabel.value = videoTrack.label || (facingMode.value === 'user' ? 'Kamera Depan' : 'Kamera Belakang');
            const settings = videoTrack.getSettings ? videoTrack.getSettings() : {};
            if (settings.facingMode) {
                facingMode.value = settings.facingMode;
            }
        }

        // Anti-mirror otomatis: HANYA aktif jika kamera depan (user)
        isFlipped.value = (facingMode.value === 'user');

    } catch (err) {
        console.error('Camera access error:', err);
        if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
            photoError.value = 'Izin kamera ditolak oleh browser. Mohon izinkan akses kamera pada pengaturan browser/HP Anda.';
        } else if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
            photoError.value = 'Perangkat kamera tidak ditemukan pada device ini.';
        } else if (err.name === 'NotReadableError' || err.name === 'TrackStartError') {
            photoError.value = 'Kamera sedang digunakan oleh aplikasi lain. Tutup aplikasi lain dan coba lagi.';
        } else {
            photoError.value = 'Gagal mengakses kamera: ' + (err.message || 'Kendala perangkat.');
        }
        useWebcam.value = false;
    }
};

const onVideoMetadata = () => {
    if (videoRef.value && videoRef.value.videoWidth && videoRef.value.videoHeight) {
        videoActualAspect.value = videoRef.value.videoWidth / videoRef.value.videoHeight;
    }
};

const flipCamera = async () => {
    facingMode.value = facingMode.value === 'user' ? 'environment' : 'user';
    isFlipped.value = (facingMode.value === 'user');
    stopCamera(false);
    await startCamera();
};

const stopCamera = (resetUi = true) => {
    if (mediaStream) {
        mediaStream.getTracks().forEach(track => track.stop());
        mediaStream = null;
    }
    if (resetUi) {
        useWebcam.value = false;
    }
};

const retakePhoto = () => {
    capturedImage.value = null;
    dlForm.foto = null;
    photoError.value = '';
    if (hasGpsLocation.value) {
        startCamera();
    }
};

const removePdf = () => {
    isUploadedPdf.value = false;
    uploadedPdfInfo.value = null;
    dlForm.berkas_pdf = null;
    compressionNotice.value = '';
};

// Fungsi pemotong frame simetris proporsional agar hasil foto 100% cocok dengan jendela intip (viewfinder)
const drawVideoToCanvas = (ctx, video, canvasWidth, canvasHeight, mirror) => {
    const vw = video.videoWidth || canvasWidth;
    const vh = video.videoHeight || canvasHeight;
    const targetAspect = canvasWidth / canvasHeight;
    const videoAspect = vw / vh;

    let sx = 0, sy = 0, sw = vw, sh = vh;

    if (videoAspect > targetAspect) {
        // Sensor video lebih lebar -> potong tepi kiri & kanan secara simetris
        sw = Math.round(vh * targetAspect);
        sx = Math.round((vw - sw) / 2);
    } else if (videoAspect < targetAspect) {
        // Sensor video lebih tinggi -> potong tepi atas & bawah secara simetris
        sh = Math.round(vw / targetAspect);
        sy = Math.round((vh - sh) / 2);
    }

    ctx.save();
    if (mirror) {
        ctx.translate(canvasWidth, 0);
        ctx.scale(-1, 1);
    }
    ctx.drawImage(video, sx, sy, sw, sh, 0, 0, canvasWidth, canvasHeight);
    ctx.restore();
};

const capturePhoto = () => {
    if (!videoRef.value || !canvasRef.value) return;

    // Validasi Sensor GPS: Pengambilan foto ditolak jika koordinat realtime belum didapatkan
    if (!hasGpsLocation.value) {
        photoError.value = 'Pengambilan foto gagal: Sinyal GPS satelit belum aktif atau koordinat belum didapatkan.';
        return;
    }

    const canvas = canvasRef.value;
    const video = videoRef.value;

    // Picu efek flash kamera shutter interaktif
    isShutterFlashing.value = true;
    setTimeout(() => {
        isShutterFlashing.value = false;
    }, 220);

    const isPortrait = isDevicePortrait.value;

    // Tentukan dimensi target canvas sesuai orientasi otomatis perangkat
    let canvasWidth, canvasHeight;
    if (isPortrait) {
        // Format Vertikal HP (Rasio 3:4)
        canvasHeight = Math.max(960, Math.min(video.videoHeight || 960, 1440));
        canvasWidth = Math.round(canvasHeight * 0.75);
    } else {
        // Format Horizontal Layar Lebar (Rasio 16:9)
        canvasWidth = Math.max(1280, Math.min(video.videoWidth || 1280, 1920));
        canvasHeight = Math.round(canvasWidth * (9 / 16));
    }

    canvas.width = canvasWidth;
    canvas.height = canvasHeight;

    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    // 1. Gambar frame video dengan crop proporsional sesuai yang dilihat pengguna di viewfinder
    drawVideoToCanvas(ctx, video, canvasWidth, canvasHeight, isFlipped.value && facingMode.value === 'user');

    // 2. Metadata Presensi Geotagging
    const user = authUser.value;
    const namaPegawai = user.nama_lengkap || user.name || 'Pegawai PJLP';
    const identitasPegawai = user.nrk || user.nik || user.pin || user.username || '-';
    const seksiPegawai = user.seksi || 'Sudin Kominfotik Jakarta Utara';
    const lat = geoCoords.value.latitude !== null ? geoCoords.value.latitude.toFixed(6) : (dlForm.latitude ? Number(dlForm.latitude).toFixed(6) : 'N/A');
    const lng = geoCoords.value.longitude !== null ? geoCoords.value.longitude.toFixed(6) : (dlForm.longitude ? Number(dlForm.longitude).toFixed(6) : 'N/A');
    const acc = geoCoords.value.accuracy !== null ? `±${geoCoords.value.accuracy}m` : 'Normal';
    const timeStr = currentTime.value || new Date().toLocaleString('id-ID');
    const alamatStr = dlForm.alamat || geoAddress.value || 'Koordinat Geotagging Lapangan';
    const coordStr = (lat !== 'N/A' && lng !== 'N/A') ? `${lat}, ${lng} (Akurasi: ${acc})` : 'Titik Penugasan Lapangan';

    // 3. Tipografi Adaptif sesuai dimensi canvas
    const baseDimension = Math.min(canvasWidth, canvasHeight);
    const fontPrimary = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';
    const fontSizeHeader = Math.max(12, Math.round(baseDimension * 0.026));
    const fontSizeBody = Math.max(10, Math.round(baseDimension * 0.019));
    const paddingX = Math.max(14, Math.round(canvasWidth * 0.032));
    const lineSpacing = Math.round(fontSizeBody * 0.38);
    const maxTextWidth = canvasWidth - (paddingX * 2);

    // Hitung tinggi banner watermark adaptif
    const numLines = isPortrait ? 7 : 4;
    const totalContentHeight = fontSizeHeader + (numLines - 1) * (fontSizeBody + lineSpacing);
    const bannerHeight = Math.max(isPortrait ? 175 : 110, totalContentHeight + Math.round(baseDimension * 0.08));
    const bannerY = canvasHeight - bannerHeight;

    // Gradien vignette natural gelap di bagian bawah
    const gradient = ctx.createLinearGradient(0, bannerY - 24, 0, canvasHeight);
    gradient.addColorStop(0, 'rgba(0, 0, 0, 0)');
    gradient.addColorStop(0.25, 'rgba(0, 0, 0, 0.70)');
    gradient.addColorStop(1, 'rgba(0, 0, 0, 0.90)');
    ctx.fillStyle = gradient;
    ctx.fillRect(0, bannerY - 24, canvasWidth, bannerHeight + 24);

    ctx.save();
    ctx.shadowColor = 'rgba(0, 0, 0, 0.95)';
    ctx.shadowBlur = 4;
    ctx.shadowOffsetX = 1;
    ctx.shadowOffsetY = 1;

    let textY = bannerY + fontSizeHeader + 8;

    if (isPortrait) {
        // TAMPILAN RESPONSIVE MODE VERTIKAL (PORTRAIT - HANDPHONE)
        // Baris 1: Instansi Resmi
        ctx.font = `bold ${fontSizeHeader}px ${fontPrimary}`;
        ctx.fillStyle = '#ffffff';
        ctx.fillText(truncateCanvasText(ctx, 'PEMERINTAH PROVINSI DKI JAKARTA', maxTextWidth), paddingX, textY);

        textY += fontSizeBody + lineSpacing;
        ctx.font = `bold ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#f8fafc';
        ctx.fillText(truncateCanvasText(ctx, 'SUDIN KOMINFOTIK KOTA ADM. JAKARTA UTARA', maxTextWidth), paddingX, textY);

        // Baris 2: Nama & Identitas Pegawai
        textY += fontSizeBody + lineSpacing + 2;
        ctx.font = `600 ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#ffffff';
        ctx.fillText(truncateCanvasText(ctx, `Pegawai: ${namaPegawai} (${identitasPegawai})`, maxTextWidth), paddingX, textY);

        textY += fontSizeBody + lineSpacing;
        ctx.font = `normal ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#e2e8f0';
        ctx.fillText(truncateCanvasText(ctx, `Unit: ${seksiPegawai}`, maxTextWidth), paddingX, textY);

        // Baris 3: Koordinat Presisi & Waktu
        textY += fontSizeBody + lineSpacing + 2;
        ctx.font = `normal ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#f1f5f9';
        ctx.fillText(truncateCanvasText(ctx, `Koordinat: ${coordStr}`, maxTextWidth), paddingX, textY);

        textY += fontSizeBody + lineSpacing;
        ctx.font = `normal ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#e2e8f0';
        ctx.fillText(truncateCanvasText(ctx, `Waktu: ${timeStr}`, maxTextWidth), paddingX, textY);

        // Baris 4: Alamat Lokasi Nyata
        textY += fontSizeBody + lineSpacing + 2;
        ctx.font = `normal ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#cbd5e1';
        ctx.fillText(truncateCanvasText(ctx, `Lokasi: ${alamatStr}`, maxTextWidth), paddingX, textY);
    } else {
        // TAMPILAN RESPONSIVE MODE HORIZONTAL (LANDSCAPE - LAPTOP / TABLET)
        // Baris 1: Instansi Resmi
        ctx.font = `bold ${fontSizeHeader}px ${fontPrimary}`;
        ctx.fillStyle = '#ffffff';
        ctx.fillText(truncateCanvasText(ctx, 'PEMERINTAH PROVINSI DKI JAKARTA — SUDIN KOMINFOTIK KOTA ADM. JAKARTA UTARA', maxTextWidth), paddingX, textY);

        // Baris 2: Nama & Identitas Pegawai
        textY += fontSizeBody + lineSpacing + 2;
        ctx.font = `600 ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#ffffff';
        ctx.fillText(truncateCanvasText(ctx, `Pegawai: ${namaPegawai} (${identitasPegawai}) • Seksi: ${seksiPegawai}`, maxTextWidth), paddingX, textY);

        // Baris 3: Koordinat Presisi & Waktu
        textY += fontSizeBody + lineSpacing + 1;
        ctx.font = `normal ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#f8fafc';
        ctx.fillText(truncateCanvasText(ctx, `Koordinat: ${coordStr} • Waktu: ${timeStr}`, maxTextWidth), paddingX, textY);

        // Baris 4: Alamat Lokasi Nyata
        textY += fontSizeBody + lineSpacing + 1;
        ctx.font = `normal ${fontSizeBody}px ${fontPrimary}`;
        ctx.fillStyle = '#e2e8f0';
        ctx.fillText(truncateCanvasText(ctx, `Lokasi: ${alamatStr}`, maxTextWidth), paddingX, textY);
    }

    ctx.restore();

    // 4. Export ke DataURL dan simpan ke form (Swafoto Wajib)
    const dataUrl = canvas.toDataURL('image/jpeg', 0.90);
    capturedImage.value = dataUrl;
    dlForm.foto = dataUrl;
    photoError.value = '';
    stopCamera();
};

const handleFileInput = (e) => {
    photoError.value = '';
    compressionNotice.value = '';
    const file = e.target.files?.[0];
    if (!file) return;

    // Ketentuan ketat: hanya dapat mengunggah berkas PDF
    const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
    if (!isPdf) {
        photoError.value = 'Format berkas tidak valid: Anda hanya dapat mengunggah berkas berformat PDF.';
        e.target.value = '';
        return;
    }

    isUploadedPdf.value = true;

    const sizeMb = (file.size / (1024 * 1024)).toFixed(2);
    uploadedPdfInfo.value = {
        name: file.name,
        size: file.size,
        sizeFormatted: `${sizeMb} MB`
    };
    dlForm.berkas_pdf = file;

    // Ketentuan jika di atas 10MB maka sistem akan auto compress
    const TEN_MB = 10 * 1024 * 1024;
    if (file.size > TEN_MB) {
        compressionNotice.value = `Ukuran berkas ${sizeMb} MB (di atas 10MB). Dokumen PDF akan otomatis dikompresi oleh sistem saat disimpan.`;
    }
};

const openDlModal = () => {
    showModal.value = true;
    photoError.value = '';
    detectDevice();
    enumerateCameras();
    startRealtimeLocation();
};

const closeDlModal = () => {
    showModal.value = false;
    photoError.value = '';
    capturedImage.value = null;
    isUploadedPdf.value = false;
    uploadedPdfInfo.value = null;
    compressionNotice.value = '';
    dlForm.reset();
    stopCamera();
    stopRealtimeLocation();
};

const submitDl = () => {
    photoError.value = '';

    // Validasi Wajib: Live Location (Lokasi GPS)
    if (dlForm.tipe !== 'CUTI' && !hasGpsLocation.value) {
        geoError.value = 'Pengajuan Dinas Luar terkunci: Lokasi GPS (Live Location) wajib aktif dan terbaca oleh sistem sebelum mengirim permohonan.';
        return;
    }

    if (!dlForm.keterangan || dlForm.keterangan.trim().length === 0) {
        return;
    }
    if (dlForm.tipe === 'CUTI' && (!dlForm.waktu || !dlForm.tanggal_selesai || dlForm.tanggal_selesai < dlForm.waktu)) {
        dlForm.setError('tanggal_selesai', 'Pilih tanggal selesai yang sama atau setelah tanggal mulai cuti.');
        return;
    }

    // Set koordinat live GPS ke form
    dlForm.latitude = dlForm.tipe === 'CUTI' ? null : geoCoords.value.latitude;
    dlForm.longitude = dlForm.tipe === 'CUTI' ? null : geoCoords.value.longitude;
    dlForm.alamat = dlForm.tipe === 'CUTI' ? '' : (geoAddress.value || dlForm.alamat);
    dlForm.waktu = dlForm.tipe === 'CUTI' ? dlForm.waktu : null;
    dlForm.tanggal_selesai = dlForm.tipe === 'CUTI' ? dlForm.tanggal_selesai : null;
    if (dlForm.tipe === 'CUTI') dlForm.foto = null;

    dlForm.post(route('dinas-luar.store'), {
        forceFormData: true,
        onSuccess: () => {
            closeDlModal();
        }
    });
};

const verifySingle = (id, status) => {
    if (!canVerify.value) return;
    router.patch(route('dinas-luar.verify', id), { status });
};

const verifyBulk = (status) => {
    if (!canVerify.value || selectedIds.value.length === 0) return;
    isSubmittingBulk.value = true;
    router.post(route('dinas-luar.verify-bulk'), {
        ids: selectedIds.value,
        status,
    }, {
        onFinish: () => {
            isSubmittingBulk.value = false;
            selectedIds.value = [];
        }
    });
};

const handleResizeOrOrientation = () => {
    detectDevice();
};

let mediaQueryList = null;

onMounted(() => {
    detectDevice();
    if (typeof window !== 'undefined') {
        window.addEventListener('resize', handleResizeOrOrientation);
        window.addEventListener('orientationchange', handleResizeOrOrientation);
        if (window.matchMedia) {
            mediaQueryList = window.matchMedia('(orientation: portrait)');
            if (mediaQueryList.addEventListener) {
                mediaQueryList.addEventListener('change', handleResizeOrOrientation);
            }
        }
    }
    enumerateCameras();

    // Auto-sync polling every 6 seconds in background
    // Daftar diperbarui lewat tombol header atau setelah aksi pengguna.

    handleDlVisibilityChange = () => {
        if (typeof document !== 'undefined' && document.visibilityState === 'visible') {
            triggerDlRealtimeSync();
        }
    };
    handleDlFocus = () => {
        triggerDlRealtimeSync();
    };
    handleDlNotification = () => {
        triggerDlRealtimeSync();
    };

});

let dlAutoSyncTimer = null;
let handleDlVisibilityChange = null;
let handleDlFocus = null;
let handleDlNotification = null;

const triggerDlRealtimeSync = () => {
    if (showModal.value || previewPhotoUrl.value || dlForm.processing || isSubmittingBulk.value) return;
    router.reload({
        only: ['list'],
        preserveScroll: true,
        preserveState: true,
    });
};

onUnmounted(() => {
    if (dlAutoSyncTimer) clearInterval(dlAutoSyncTimer);
    if (handleDlVisibilityChange) document.removeEventListener('visibilitychange', handleDlVisibilityChange);
    if (handleDlFocus) window.removeEventListener('focus', handleDlFocus);
    if (handleDlNotification) window.removeEventListener('app-notification-received', handleDlNotification);
    if (typeof window !== 'undefined') {
        window.removeEventListener('resize', handleResizeOrOrientation);
        window.removeEventListener('orientationchange', handleResizeOrOrientation);
        if (mediaQueryList && mediaQueryList.removeEventListener) {
            mediaQueryList.removeEventListener('change', handleResizeOrOrientation);
        }
    }
    stopCamera();
    stopRealtimeLocation();
});
</script>

<template>
    <Head title="Dinas Luar & Geotagging Lapangan" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300">
                            Penugasan Lapangan
                        </span>
                        <span class="text-xs text-slate-400">• Geotagging GPS & Swafoto</span>
                        <span v-if="isSuperadmin" class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 border border-slate-200 dark:border-slate-700">
                            Akses Monitoring
                        </span>
                        <span v-else-if="isKasudin" class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-indigo-50 text-indigo-700 dark:bg-indigo-950/60 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                            Pemantauan Eksekutif Kasudin
                        </span>
                    </div>
                    <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-slate-100">
                        {{ isPjlp ? 'Pengajuan Dinas Luar' : (isKasudin ? 'Pemantauan Penugasan Dinas Luar' : (isSuperadmin ? 'Monitoring Dinas Luar' : 'Verifikasi Penugasan Dinas Luar')) }}
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        <template v-if="isPjlp">
                            Pelaporan presensi penugasan lapangan dengan swafoto kehadiran dan geotag lokasi satelit
                        </template>
                        <template v-else-if="isKasudin">
                            Pemantauan titik koordinat GPS dan status dinas luar pegawai lintas seksi (Kasudin berwenang memantau aktivitas tanpa melakukan aksi verifikasi/validasi)
                        </template>
                        <template v-else-if="isSuperadmin">
                            Pemantauan titik koordinat GPS dan permohonan dinas luar seluruh PJLP (Superadmin hanya dapat melihat data)
                        </template>
                        <template v-else>
                            Pemeriksaan titik koordinat GPS dan validasi surat tugas penugasan dinas luar PJLP
                        </template>
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap self-start sm:self-center">
                    <!-- Tombol Export Excel Laporan DL -->
                    <button
                        type="button"
                        @click="exportDlExcel"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-xl text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border border-emerald-200 dark:border-emerald-800 shadow-xs transition active:scale-95 cursor-pointer"
                        title="Unduh laporan rekapitulasi penugasan dinas luar ke Excel"
                    >
                        <FileSpreadsheet class="w-3.5 h-3.5 text-emerald-600" />
                        <span>Export Excel</span>
                    </button>

                    <!-- Tombol Cetak PDF Laporan DL -->
                    <button
                        type="button"
                        @click="exportDlPdf"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-bold rounded-xl text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/60 hover:bg-blue-100 dark:hover:bg-blue-900/60 border border-blue-200 dark:border-blue-800 shadow-xs transition active:scale-95 cursor-pointer"
                        title="Cetak format resmi PDF laporan penugasan dinas luar"
                    >
                        <Printer class="w-3.5 h-3.5 text-blue-600" />
                        <span>Cetak PDF</span>
                    </button>

                    <div v-if="isPjlp">
                        <button
                            type="button"
                            @click="openDlModal"
                            class="inline-flex items-center gap-2 px-4 py-2 text-xs font-bold rounded-xl bg-blue-600 text-white shadow-xs hover:bg-blue-500 transition active:scale-95 cursor-pointer"
                        >
                            <Plus class="w-4 h-4" />
                            <span>Ajukan Dinas Luar</span>
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <div class="max-w-[1600px] mx-auto space-y-6">
            <!-- Filter Bar -->
            <div class="bg-white dark:bg-slate-900 p-4 rounded-xl border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-wrap items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center gap-2">
                        <label class="flex items-center gap-1.5 select-none">
                            <Calendar class="w-4 h-4 text-slate-400" />
                            <span class="text-xs font-bold text-slate-600 dark:text-slate-300">Periode:</span>
                        </label>
                        <select
                            v-model="selectedDlMonth"
                            @change="onDlPeriodChange"
                            class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold text-slate-800 dark:text-slate-200 shadow-xs focus:ring-blue-500 focus:border-blue-500 py-1.5 px-3 cursor-pointer"
                        >
                            <option value="">Pilih Bulan</option>
                            <option v-for="m in monthsListDl" :key="m.value" :value="m.value">{{ m.label }}</option>
                        </select>
                        <select
                            v-model="selectedDlYear"
                            @change="onDlPeriodChange"
                            class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold text-slate-800 dark:text-slate-200 shadow-xs focus:ring-blue-500 focus:border-blue-500 py-1.5 px-3 cursor-pointer"
                        >
                            <option value="">Pilih Tahun</option>
                            <option v-for="y in availableYearsDl" :key="y" :value="String(y)">{{ y }}</option>
                        </select>
                        <button
                            type="button"
                            @click="handleClearPeriod"
                            class="px-2.5 py-1.5 rounded-lg text-xs font-semibold transition border cursor-pointer"
                            :class="!filterMonth ? 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border-blue-300 dark:border-blue-700 font-bold' : 'bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                            title="Tampilkan riwayat semua bulan / tahun"
                        >
                            Semua Periode
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <label class="text-xs font-bold text-slate-600 dark:text-slate-300">Status:</label>
                        <select
                            v-model="filterStatus"
                            @change="applyFilter"
                            class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 py-1.5 px-3"
                        >
                            <option value="">Semua Status</option>
                            <option value="Menunggu">Menunggu</option>
                            <option value="Disetujui">Disetujui</option>
                            <option value="Ditolak">Ditolak</option>
                        </select>
                    </div>

                    <div v-if="!isPjlp" class="flex items-center gap-2">
                        <Building2 class="w-4 h-4 text-slate-400" />
                        <label class="text-xs font-bold text-slate-600 dark:text-slate-300">Seksi:</label>
                        <select
                            v-model="filterSeksi"
                            @change="applyFilter"
                            class="rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 py-1.5 px-3"
                        >
                            <option value="">Semua Seksi</option>
                            <option v-for="s in seksiList" :key="s.id" :value="s.id">{{ s.nama }}</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <!-- Quick Export Buttons in Filter Bar -->
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            @click="exportDlExcel"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-700 dark:text-slate-300 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition cursor-pointer"
                            title="Unduh format Excel sesuai filter saat ini"
                        >
                            <FileSpreadsheet class="w-3.5 h-3.5 text-emerald-600" />
                            <span>Excel</span>
                        </button>
                        <button
                            type="button"
                            @click="exportDlPdf"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-semibold text-slate-700 dark:text-slate-300 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 transition cursor-pointer"
                            title="Cetak format PDF sesuai filter saat ini"
                        >
                            <Printer class="w-3.5 h-3.5 text-blue-600" />
                            <span>PDF</span>
                        </button>
                    </div>

                    <!-- Admin Bulk Buttons (Khusus Supervisor / Kasi) -->
                    <div v-if="canVerify && selectedIds.length > 0" class="flex items-center gap-2">
                        <span class="text-xs font-bold text-slate-700 dark:text-slate-300">
                            {{ selectedIds.length }} terpilih:
                        </span>
                        <button
                            type="button"
                            @click="verifyBulk('Disetujui')"
                            :disabled="isSubmittingBulk"
                            class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-500 text-white rounded-lg text-xs font-bold shadow-xs transition cursor-pointer"
                        >
                            Setujui Semua
                        </button>
                        <button
                            type="button"
                            @click="verifyBulk('Ditolak')"
                            :disabled="isSubmittingBulk"
                            class="px-3 py-1.5 bg-rose-600 hover:bg-rose-500 text-white rounded-lg text-xs font-bold shadow-xs transition cursor-pointer"
                        >
                            Tolak Semua
                        </button>
                    </div>
                </div>
            </div>

            <!-- Notice Banner jika ada pengajuan Dinas Luar Menunggu di luar periode saat ini -->
            <div
                v-if="(props.pendingDinasLuarCount || 0) > 0 && (!list?.data || list.data.length === 0)"
                class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/80 text-amber-900 dark:text-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-xs"
            >
                <div class="flex items-center gap-2.5">
                    <span class="w-2.5 h-2.5 rounded-full bg-amber-500 animate-pulse shrink-0"></span>
                    <span class="text-xs font-medium">
                        Anda memiliki <strong>{{ props.pendingDinasLuarCount }} pengajuan Dinas Luar</strong> berstatus <strong>Menunggu Verifikasi</strong> pada periode sebelumnya.
                    </span>
                </div>
                <button
                    type="button"
                    @click="showAllPending"
                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-bold bg-amber-600 hover:bg-amber-500 text-white shadow-xs transition active:scale-95 shrink-0 cursor-pointer"
                >
                    <span>Lihat Semua Menunggu ({{ props.pendingDinasLuarCount }})</span>
                    <span>→</span>
                </button>
            </div>

            <!-- Tabel & Kartu Riwayat Dinas Luar (Responsive Semua Perangkat) -->
            <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
                <!-- Tampilan Tabel (Desktop & Tablet Lebar: Layar md ke atas) -->
                <div class="hidden md:block overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-100 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 font-bold uppercase tracking-wider">
                                <th v-if="canVerify" class="py-3.5 px-4 w-10 text-center">
                                    <input
                                        ref="selectAllCheckboxRef"
                                        type="checkbox"
                                        :checked="isAllSelectableSelected"
                                        :disabled="pendingList.length === 0"
                                        @change="toggleSelectAll($event.target.checked)"
                                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"
                                        :title="pendingList.length === 0 
                                            ? 'Tidak ada pengajuan berstatus Menunggu untuk dipilih' 
                                            : (isAllSelectableSelected ? 'Batalkan pilihan semua' : 'Pilih semua pengajuan berstatus Menunggu (' + pendingList.length + ' item)')"
                                    />
                                </th>
                                <th class="py-3.5 px-4">Waktu & Tipe Penugasan</th>
                                <th v-if="!isPjlp" class="py-3.5 px-4">Pegawai PJLP</th>
                                <th class="py-3.5 px-4">Titik Geotag / Alamat</th>
                                <th class="py-3.5 px-4">Uraian Penugasan</th>
                                <th class="py-3.5 px-4">Swafoto Lapangan</th>
                                <th class="py-3.5 px-4">Status Verifikasi</th>
                                <th v-if="canVerify" class="py-3.5 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-if="!list.data || list.data.length === 0">
                                <td :colspan="canVerify ? 8 : (!isPjlp ? 6 : 5)" class="py-12 text-center text-slate-400">
                                    <MapPin class="w-8 h-8 mx-auto text-slate-300 mb-2" />
                                    <span>Tidak ada permohonan dinas luar pada periode yang dipilih.</span>
                                    <div v-if="(props.pendingDinasLuarCount || 0) > 0" class="mt-2.5">
                                        <button @click="showAllPending" type="button" class="text-xs font-bold text-amber-600 dark:text-amber-400 hover:underline inline-flex items-center gap-1 cursor-pointer">
                                            <span>Lihat {{ props.pendingDinasLuarCount }} pengajuan dinas luar berstatus Menunggu Verifikasi dari periode lain</span>
                                            <span>→</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr
                                v-for="dl in list.data"
                                :key="dl.id"
                                class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40 transition"
                            >
                                <td v-if="canVerify" class="py-3.5 px-4 text-center">
                                    <input
                                        type="checkbox"
                                        :value="dl.id"
                                        v-model="selectedIds"
                                        :disabled="dl.status_verifikasi !== 'Menunggu'"
                                        class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"
                                        :title="dl.status_verifikasi === 'Menunggu' ? 'Centang untuk memilih pengajuan ini' : 'Pengajuan telah ' + dl.status_verifikasi.toLowerCase() + ', tidak dapat dipilih lagi'"
                                    />
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span
                                        class="inline-block px-2 py-0.5 rounded text-[10px] font-bold"
                                        :class="{
                                            'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300 dark:border-amber-800': dl.tipe === 'SAKIT',
                                            'bg-purple-100 text-purple-800 dark:bg-purple-950 dark:text-purple-300 border border-purple-300 dark:border-purple-800': dl.tipe === 'IZIN',
                                            'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300': !['SAKIT', 'IZIN'].includes(dl.tipe)
                                        }"
                                    >
                                        {{ dl.tipe }}
                                    </span>
                                    <div class="text-[11px] text-slate-500 mt-1">
                                        {{ formatDlPeriod(dl) }}
                                    </div>
                                </td>
                                <td v-if="!isPjlp" class="py-3.5 px-4 whitespace-nowrap font-semibold text-slate-900 dark:text-slate-100">
                                    {{ dl.user?.nama_lengkap }}
                                    <div class="text-[10px] font-normal text-slate-500">
                                        {{ dl.user?.seksi || 'Sudin Kominfotik' }}
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 max-w-xs">
                                    <div class="text-slate-700 dark:text-slate-300 line-clamp-2">
                                        {{ dl.alamat || 'Koordinat tercatat' }}
                                    </div>
                                    <a
                                        v-if="dl.latitude && dl.longitude"
                                        :href="'https://www.google.com/maps?q=' + dl.latitude + ',' + dl.longitude"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-600 hover:text-blue-500 mt-1"
                                    >
                                        <MapPin class="w-3 h-3" />
                                        <span>Buka Peta Satelit</span>
                                        <ExternalLink class="w-3 h-3" />
                                    </a>
                                </td>
                                <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300 max-w-xs">
                                    <p class="line-clamp-2">{{ dl.keterangan || '-' }}</p>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="flex flex-col items-start gap-1.5">
                                        <button
                                            v-if="dl.foto"
                                            type="button"
                                            @click="openPreview(dl.foto)"
                                            class="w-12 h-12 rounded-lg overflow-hidden border border-slate-200 dark:border-slate-700 shadow-xs hover:ring-2 hover:ring-blue-500 hover:opacity-90 transition flex flex-col items-center justify-center bg-slate-50 dark:bg-slate-800 cursor-pointer group relative"
                                            :title="dl.foto.toLowerCase().endsWith('.pdf') ? 'Klik untuk membuka berkas dokumen PDF' : 'Klik untuk melihat foto swafoto ukuran penuh'"
                                        >
                                            <template v-if="dl.foto.toLowerCase().endsWith('.pdf')">
                                                <FileText class="w-5 h-5 text-rose-500 group-hover:scale-110 transition" />
                                                <span class="text-[8px] font-black text-rose-600 dark:text-rose-400 uppercase tracking-tighter">PDF</span>
                                            </template>
                                            <template v-else>
                                                <img :src="formatPhotoUrl(dl.foto)" alt="Selfie Kehadiran" class="w-full h-full object-cover group-hover:scale-110 transition duration-200" @error="handleImgError" />
                                                <div class="absolute inset-0 bg-black/25 flex items-center justify-center opacity-0 group-hover:opacity-100 transition duration-200">
                                                    <Maximize2 class="w-3.5 h-3.5 text-white" />
                                                </div>
                                            </template>
                                        </button>
                                        <span v-else class="text-[11px] text-slate-400 italic">Tanpa foto</span>

                                        <!-- Berkas PDF Pendukung jika ada -->
                                        <a
                                            v-if="dl.berkas_pdf"
                                            :href="formatPhotoUrl(dl.berkas_pdf)"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/60 px-2 py-0.5 rounded-md border border-rose-200 hover:bg-rose-100 transition"
                                            title="Buka dokumen PDF pendukung (Surat Tugas / SPT)"
                                        >
                                            <FileText class="w-3 h-3 text-rose-500" />
                                            <span>Dokumen PDF</span>
                                            <ExternalLink class="w-2.5 h-2.5 ml-0.5 text-rose-400" />
                                        </a>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold"
                                        :class="{
                                            'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border border-emerald-300': dl.status_verifikasi === 'Disetujui',
                                            'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300': dl.status_verifikasi === 'Menunggu',
                                            'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300 border border-rose-300': dl.status_verifikasi === 'Ditolak',
                                        }"
                                    >
                                        <CheckCircle2 v-if="dl.status_verifikasi === 'Disetujui'" class="w-3.5 h-3.5" />
                                        <Clock v-else-if="dl.status_verifikasi === 'Menunggu'" class="w-3.5 h-3.5" />
                                        <AlertCircle v-else class="w-3.5 h-3.5" />
                                        <span>{{ dl.status_verifikasi }}</span>
                                    </span>
                                    <div v-if="dl.verifier" class="text-[10px] text-slate-400 mt-1">
                                        Oleh: {{ dl.verifier.nama_lengkap }}
                                    </div>
                                </td>
                                <td v-if="canVerify" class="py-3.5 px-4 text-right whitespace-nowrap">
                                    <div v-if="dl.status_verifikasi === 'Menunggu'" class="flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="verifySingle(dl.id, 'Disetujui')"
                                            class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-xs transition"
                                        >
                                            Setujui
                                        </button>
                                        <button
                                            type="button"
                                            @click="verifySingle(dl.id, 'Ditolak')"
                                            class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs shadow-xs transition"
                                        >
                                            Tolak
                                        </button>
                                    </div>
                                    <span v-else class="text-xs text-slate-400">-</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Tampilan Kartu Mobile (Layar Handphone: max md) -->
                <div class="block md:hidden divide-y divide-slate-100 dark:divide-slate-800">
                    <!-- Mobile Select All Bar -->
                    <div v-if="canVerify && pendingList.length > 0" class="p-3 bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200/80 dark:border-slate-700 flex items-center justify-between text-xs">
                        <label class="flex items-center gap-2 cursor-pointer font-medium text-slate-700 dark:text-slate-300">
                            <input
                                type="checkbox"
                                :checked="isAllSelectableSelected"
                                @change="toggleSelectAll($event.target.checked)"
                                class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 cursor-pointer"
                            />
                            <span>Pilih Semua Pengajuan Menunggu ({{ pendingList.length }})</span>
                        </label>
                        <span class="text-[11px] font-mono text-slate-500">{{ selectedIds.length }} terpilih</span>
                    </div>

                    <div v-if="!list.data || list.data.length === 0" class="py-10 px-4 text-center text-slate-400">
                        <MapPin class="w-8 h-8 mx-auto text-slate-300 mb-2" />
                        <span class="text-xs">Tidak ada permohonan dinas luar pada periode yang dipilih.</span>
                        <div v-if="(props.pendingDinasLuarCount || 0) > 0" class="mt-2.5">
                            <button @click="showAllPending" type="button" class="text-xs font-bold text-amber-600 dark:text-amber-400 hover:underline inline-flex items-center gap-1 cursor-pointer">
                                <span>Lihat {{ props.pendingDinasLuarCount }} pengajuan menunggu verifikasi dari periode lain</span>
                                <span>→</span>
                            </button>
                        </div>
                    </div>

                    <div
                        v-for="dl in list.data"
                        :key="'mobile-' + dl.id"
                        class="p-4 space-y-3 hover:bg-slate-50/60 dark:hover:bg-slate-800/30 transition"
                    >
                        <!-- Top Row: Tipe DL & Status Verifikasi -->
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span
                                    class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-bold"
                                    :class="{
                                        'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300 dark:border-amber-800': dl.tipe === 'SAKIT',
                                        'bg-purple-100 text-purple-800 dark:bg-purple-950 dark:text-purple-300 border border-purple-300 dark:border-purple-800': dl.tipe === 'IZIN',
                                        'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-blue-300': !['SAKIT', 'IZIN'].includes(dl.tipe)
                                    }"
                                >
                                    {{ dl.tipe }}
                                </span>
                                <span class="text-[11px] text-slate-500 flex items-center gap-1 font-mono">
                                    <Clock class="w-3 h-3 text-slate-400" />
                                    {{ formatDlPeriod(dl, 'short') }}
                                </span>
                            </div>
                            <span
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                                :class="{
                                    'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border border-emerald-300': dl.status_verifikasi === 'Disetujui',
                                    'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300': dl.status_verifikasi === 'Menunggu',
                                    'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-300 border border-rose-300': dl.status_verifikasi === 'Ditolak',
                                }"
                            >
                                <CheckCircle2 v-if="dl.status_verifikasi === 'Disetujui'" class="w-3 h-3" />
                                <Clock v-else-if="dl.status_verifikasi === 'Menunggu'" class="w-3 h-3" />
                                <AlertCircle v-else class="w-3 h-3" />
                                <span>{{ dl.status_verifikasi }}</span>
                            </span>
                        </div>

                        <!-- Info Pegawai (Jika Kasi / Admin / Kasudin) -->
                        <div v-if="!isPjlp" class="flex items-center justify-between text-xs font-semibold text-slate-900 dark:text-slate-100 pt-0.5">
                            <div class="flex items-center gap-2">
                                <input
                                    v-if="canVerify"
                                    type="checkbox"
                                    :value="dl.id"
                                    v-model="selectedIds"
                                    :disabled="dl.status_verifikasi !== 'Menunggu'"
                                    class="rounded border-slate-300 text-blue-600 focus:ring-blue-500 disabled:opacity-30 disabled:cursor-not-allowed cursor-pointer"
                                    :title="dl.status_verifikasi === 'Menunggu' ? 'Centang untuk memilih pengajuan ini' : 'Pengajuan telah ' + dl.status_verifikasi.toLowerCase() + ', tidak dapat dipilih lagi'"
                                />
                                <span>{{ dl.user?.nama_lengkap }}</span>
                            </div>
                            <span class="text-[10px] font-normal text-slate-500">{{ dl.user?.seksi || 'Sudin Kominfotik' }}</span>
                        </div>

                        <!-- Content Row: Swafoto Thumbnail + Geotag & Deskripsi -->
                        <div class="flex items-start gap-3">
                            <!-- Thumbnail Swafoto / Berkas PDF -->
                            <div class="shrink-0 flex flex-col items-center gap-1">
                                <button
                                    v-if="dl.foto"
                                    type="button"
                                    @click="openPreview(dl.foto)"
                                    class="w-16 h-16 rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 shadow-xs relative group flex flex-col items-center justify-center bg-slate-50 dark:bg-slate-800 cursor-pointer hover:ring-2 hover:ring-blue-500 transition"
                                    :title="dl.foto.toLowerCase().endsWith('.pdf') ? 'Klik untuk membuka berkas dokumen PDF' : 'Klik untuk melihat foto swafoto ukuran penuh'"
                                >
                                    <template v-if="dl.foto.toLowerCase().endsWith('.pdf')">
                                        <FileText class="w-7 h-7 text-rose-500 group-hover:scale-110 transition" />
                                        <span class="text-[9px] font-black text-rose-600 dark:text-rose-400 uppercase tracking-tight">PDF</span>
                                    </template>
                                    <template v-else>
                                        <img :src="formatPhotoUrl(dl.foto)" alt="Selfie Lapangan" class="w-full h-full object-cover group-hover:scale-105 transition" @error="handleImgError" />
                                        <div class="absolute inset-0 bg-black/20 flex items-center justify-center opacity-0 group-hover:opacity-100 transition">
                                            <Maximize2 class="w-4 h-4 text-white" />
                                        </div>
                                    </template>
                                </button>
                                <div v-else class="w-16 h-16 rounded-xl bg-slate-100 dark:bg-slate-800 border border-dashed border-slate-300 dark:border-slate-700 flex flex-col items-center justify-center text-slate-400 text-[10px]">
                                    <FileText class="w-4 h-4 mb-0.5 text-slate-300" />
                                    <span>Tanpa foto</span>
                                </div>

                                <!-- Berkas PDF Pendukung jika ada -->
                                <a
                                    v-if="dl.berkas_pdf"
                                    :href="formatPhotoUrl(dl.berkas_pdf)"
                                    target="_blank"
                                    class="inline-flex items-center gap-1 text-[9px] font-bold text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/60 px-1.5 py-0.5 rounded border border-rose-200 hover:bg-rose-100 transition max-w-[70px] truncate"
                                    title="Buka dokumen PDF pendukung (Surat Tugas / SPT)"
                                >
                                    <FileText class="w-2.5 h-2.5 text-rose-500 shrink-0" />
                                    <span class="truncate">PDF</span>
                                    <ExternalLink class="w-2 h-2 text-rose-400 shrink-0" />
                                </a>
                            </div>

                            <!-- Detail Alamat & Keterangan -->
                            <div class="flex-1 min-w-0 space-y-1 text-xs">
                                <div class="text-slate-700 dark:text-slate-300 line-clamp-2 text-[11px] leading-relaxed">
                                    <span class="font-semibold text-slate-900 dark:text-slate-100">Lokasi: </span>
                                    {{ dl.alamat || 'Koordinat tercatat' }}
                                </div>
                                <div v-if="dl.keterangan" class="text-slate-600 dark:text-slate-400 line-clamp-2 text-[11px]">
                                    <span class="font-semibold text-slate-900 dark:text-slate-100">Uraian: </span>
                                    {{ dl.keterangan }}
                                </div>
                                <a
                                    v-if="dl.latitude && dl.longitude"
                                    :href="'https://www.google.com/maps?q=' + dl.latitude + ',' + dl.longitude"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-600 hover:text-blue-500 pt-0.5"
                                >
                                    <MapPin class="w-3 h-3" />
                                    <span>Buka Google Maps</span>
                                    <ExternalLink class="w-3 h-3" />
                                </a>
                            </div>
                        </div>

                        <!-- Verifier Info / Admin Direct Actions -->
                        <div v-if="dl.verifier" class="text-[10px] text-slate-400 pt-1">
                            Diverifikasi oleh: {{ dl.verifier.nama_lengkap }}
                        </div>
                        <div v-if="canVerify && dl.status_verifikasi === 'Menunggu'" class="pt-2 flex items-center justify-end gap-2 border-t border-slate-100 dark:border-slate-800">
                            <button
                                type="button"
                                @click="verifySingle(dl.id, 'Disetujui')"
                                class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-xs transition cursor-pointer"
                            >
                                Setujui
                            </button>
                            <button
                                type="button"
                                @click="verifySingle(dl.id, 'Ditolak')"
                                class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs shadow-xs transition cursor-pointer"
                            >
                                Tolak
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Pagination Footer (10 data per halaman dengan navigasi Previous & Next) -->
                <div
                    v-if="list && list.total > 0"
                    class="px-5 py-3.5 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs"
                >
                    <div class="text-slate-500 dark:text-slate-400 font-medium text-center sm:text-left">
                        Menampilkan <span class="font-bold text-slate-900 dark:text-slate-100">{{ list.from || 0 }}</span> sampai
                        <span class="font-bold text-slate-900 dark:text-slate-100">{{ list.to || 0 }}</span> dari total
                        <span class="font-bold text-slate-900 dark:text-slate-100">{{ list.total || 0 }}</span> permohonan dinas luar
                        <span class="text-slate-400 font-normal">(10 data per halaman)</span>
                    </div>

                    <div v-if="list.links && list.links.length > 3" class="flex items-center gap-1.5 flex-wrap justify-center">
                        <template v-for="(link, idx) in list.links" :key="idx">
                            <span
                                v-if="link.label === '...'"
                                class="min-w-8 h-8 px-2 flex items-center justify-center rounded-lg text-slate-400 font-bold select-none text-xs"
                            >
                                ...
                            </span>
                            <span
                                v-else-if="!link.url"
                                class="min-w-8 h-8 px-2.5 flex items-center justify-center rounded-lg border border-slate-200/60 dark:border-slate-700 bg-slate-100/70 dark:bg-slate-800/50 text-slate-400 dark:text-slate-500 cursor-not-allowed text-xs font-semibold select-none"
                            >
                                <ChevronLeft v-if="idx === 0" class="w-4 h-4" />
                                <ChevronRight v-else-if="idx === list.links.length - 1" class="w-4 h-4" />
                                <span v-else v-html="formatPaginationLabel(link.label)"></span>
                            </span>
                            <button
                                v-else
                                type="button"
                                @click="goToPage(link.url)"
                                class="min-w-8 h-8 px-2.5 flex items-center justify-center rounded-lg text-xs font-bold transition select-none cursor-pointer"
                                :class="link.active
                                    ? 'bg-blue-600 text-white shadow-xs border border-blue-600'
                                    : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 hover:border-slate-300'"
                            >
                                <ChevronLeft v-if="idx === 0" class="w-4 h-4" />
                                <ChevronRight v-else-if="idx === list.links.length - 1" class="w-4 h-4" />
                                <span v-else v-html="formatPaginationLabel(link.label)"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- ============================================================ -->
        <!-- MODAL AJUKAN DINAS LUAR (PJLP)                               -->
        <!-- ============================================================ -->
        <div
            v-if="showModal"
            class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 bg-slate-900/60 backdrop-blur-xs"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-xl w-full p-4 sm:p-6 shadow-2xl border border-slate-200 dark:border-slate-800 space-y-4 max-h-[92vh] overflow-y-auto custom-scrollbar">
                <div class="flex items-center justify-between border-b border-slate-100 dark:border-slate-800 pb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="p-2 rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-950 dark:text-blue-400">
                            <MapPin class="w-5 h-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-slate-100">
                                {{ dlForm.tipe === 'CUTI' ? 'Permohonan Cuti' : 'Permohonan Dinas Luar (DL)' }}
                            </h3>
                            <p class="text-[11px] text-slate-500">
                                {{ dlForm.tipe === 'CUTI' ? 'Pengajuan cuti untuk rentang tanggal terpilih' : 'Geotagging & Presensi Tugas Lapangan PJLP' }}
                            </p>
                        </div>
                    </div>
                    <button @click="closeDlModal" class="p-1 rounded-lg text-slate-400 hover:text-slate-600">
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="submitDl" class="space-y-4 text-xs">
                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">
                            Jenis Pengajuan <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="dlForm.tipe"
                            required
                            class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 py-2 px-3"
                        >
                            <option value="DL AWAL">DL AWAL (Pagi dinas luar, siang/sore hadir di kantor)</option>
                            <option value="DL AKHIR">DL AKHIR (Pagi di kantor, siang/sore dinas luar)</option>
                            <option value="DL PENUH">DL PENUH (Seharian penuh dinas luar di lokasi tugas)</option>
                            <option value="SAKIT">SAKIT (Izin Sakit / Keterangan Dokter)</option>
                            <option value="IZIN">IZIN (Izin Tidak Masuk Kantor)</option>
                            <option value="CUTI">CUTI (Pengajuan Cuti)</option>
                        </select>
                    </div>
                    <div v-if="dlForm.tipe === 'CUTI'">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div><label for="cuti-mulai" class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Mulai Cuti <span class="text-rose-500">*</span></label><input id="cuti-mulai" v-model="dlForm.waktu" type="date" required class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs" /><p v-if="dlForm.errors.waktu" class="mt-1 text-rose-600">{{ dlForm.errors.waktu }}</p></div>
                            <div><label for="cuti-selesai" class="block font-bold text-slate-700 dark:text-slate-300 mb-1">Selesai Cuti <span class="text-rose-500">*</span></label><input id="cuti-selesai" v-model="dlForm.tanggal_selesai" type="date" :min="dlForm.waktu || undefined" required class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs" /><p v-if="dlForm.errors.tanggal_selesai" class="mt-1 text-rose-600">{{ dlForm.errors.tanggal_selesai }}</p></div>
                        </div>
                        <p class="mt-2 text-[11px] text-slate-500">Satu pengajuan berlaku dari tanggal mulai sampai tanggal selesai (inklusif). Pilih tanggal yang sama untuk cuti satu hari. GPS dan swafoto tidak diperlukan.</p>
                        <p v-if="cutiCalendarDays" class="mt-1 text-[11px] font-semibold text-blue-700 dark:text-blue-300">Rentang terpilih: {{ cutiCalendarDays }} hari kalender. Hari libur tidak dihitung sebagai hari kerja dalam rekap.</p>
                    </div>

                    <!-- Warning Jika Diakses Lewat HTTP Biasa di HP -->
                    <div v-if="isInsecureHttp && dlForm.tipe !== 'CUTI'" class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 text-xs space-y-2">
                        <div class="flex items-start gap-2">
                            <AlertTriangle class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                            <div class="space-y-1">
                                <p class="font-bold">Akses HTTP Terdeteksi: Sensor GPS Dibatasi Browser</p>
                                <p class="text-[11px] leading-relaxed text-amber-800 dark:text-amber-300">
                                    Browser HP (Chrome/Safari) secara default memblokir izin GPS satelit jika halaman dibuka lewat HTTP biasa. Silakan beralih ke tautan <strong>HTTPS</strong> berikut agar sensor GPS aktif secara otomatis.
                                </p>
                            </div>
                        </div>
                        <div class="pt-0.5">
                            <button
                                type="button"
                                @click="switchToHttps"
                                class="px-3.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-bold text-xs shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer"
                            >
                                <ShieldCheck class="w-4 h-4" />
                                <span>Beralih ke HTTPS (Aktifkan GPS Satelit)</span>
                            </button>
                        </div>
                    </div>

                    <!-- Realtime GPS Status & Geotag Card -->
                    <div v-if="dlForm.tipe !== 'CUTI'" class="rounded-xl p-3 bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700 text-xs">
                        <div class="flex items-center justify-between mb-2">
                            <div class="flex items-center gap-2">
                                <span class="inline-block w-2.5 h-2.5 rounded-full"
                                    :class="geoCoords.latitude !== null ? 'bg-emerald-500 ring-4 ring-emerald-500/20' : (geoError ? 'bg-rose-500' : 'bg-amber-500 animate-pulse')"></span>
                                <label class="font-bold text-slate-800 dark:text-slate-200">
                                    {{ geoCoords.latitude !== null ? 'Sinyal GPS Terkunci' : 'Sinyal Lokasi GPS (Realtime)' }}
                                </label>
                            </div>
                            <button
                                type="button"
                                @click="startRealtimeLocation"
                                :disabled="geoLoading"
                                class="text-blue-600 hover:text-blue-700 dark:text-blue-400 font-semibold inline-flex items-center gap-1.5 transition disabled:opacity-50 cursor-pointer"
                                title="Sinkronisasi Ulang Titik Satelit"
                            >
                                <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': geoLoading }" />
                                <span>{{ geoLoading ? 'Mencari...' : 'Perbarui Sinyal' }}</span>
                            </button>
                        </div>

                        <!-- Coordinates Row -->
                        <div class="flex items-center justify-between flex-wrap gap-2 text-slate-700 dark:text-slate-300">
                            <div v-if="geoCoords.latitude !== null" class="flex items-center gap-2 font-medium">
                                <span class="font-mono">{{ geoCoords.latitude.toFixed(6) }}, {{ geoCoords.longitude.toFixed(6) }}</span>
                                <span v-if="geoCoords.accuracy !== null" class="text-[11px] text-slate-400">
                                    (Akurasi: ±{{ geoCoords.accuracy }}m)
                                </span>
                            </div>
                            <div v-else class="text-slate-400 italic text-[11px]">
                                {{ geoError || 'Mencari sinyal GPS satelit...' }}
                            </div>
                        </div>

                        <!-- Lokasi Dinas Luar (Terkunci Otomatis dari Sensor GPS Perangkat - Tidak Boleh Diketik Manual) -->
                        <div class="mt-2.5 flex items-start gap-2 p-2.5 rounded-lg bg-slate-100/90 dark:bg-slate-900/80 border border-slate-200 dark:border-slate-700/80 text-slate-700 dark:text-slate-300 select-none">
                            <MapPin class="w-4 h-4 text-blue-500 mt-0.5 shrink-0" />
                            <div class="min-w-0 flex-1 space-y-0.5">
                                <div class="text-[11px] font-medium leading-relaxed break-words text-slate-800 dark:text-slate-200">
                                    {{ dlForm.alamat || geoAddress || 'Mendeteksi titik koordinat satelit...' }}
                                </div>
                                <div class="flex items-center gap-1 text-[10px] text-slate-400 dark:text-slate-500 font-normal">
                                    <Lock class="w-3 h-3 text-slate-400 shrink-0" />
                                    <span>Terkunci otomatis via sensor GPS perangkat (tidak dapat diubah)</span>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" v-model="dlForm.alamat" />

                        <p v-if="geoError" class="text-[11px] text-rose-600 mt-2 flex items-start gap-1 font-medium">
                            <AlertCircle class="w-3.5 h-3.5 flex-shrink-0 mt-0.5" />
                            <span>{{ geoError }}</span>
                        </p>
                    </div>

                    <!-- Kamera & Foto Selfie -->
                    <div v-if="dlForm.tipe !== 'CUTI'">
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block font-bold text-slate-700 dark:text-slate-300">
                                Swafoto Kehadiran Lapangan (Geotagged) <span class="text-[11px] font-normal text-slate-400 dark:text-slate-500">(Opsional)</span>
                            </label>
                            <span v-if="currentTime" class="text-[10px] text-slate-400 font-mono">
                                {{ currentTime }}
                            </span>
                        </div>

                        <!-- Video Stream Viewfinder (100% Otomatis Responsif Mengikuti Device Pengguna) -->
                        <div v-if="useWebcam" class="space-y-2.5">
                            <div
                                @click="handleViewfinderClick"
                                class="relative rounded-2xl overflow-hidden bg-black shadow-xl border border-slate-700/60 transition-all duration-300 cursor-crosshair select-none"
                                :class="viewfinderContainerClass"
                            >
                                <!-- Video feed (Anti-Mirror dengan transform flip horizontal hanya jika kamera depan) -->
                                <video
                                    ref="videoRef"
                                    autoplay
                                    playsinline
                                    muted
                                    @loadedmetadata="onVideoMetadata"
                                    class="w-full h-full object-cover transition-transform duration-150 pointer-events-none"
                                    :class="{ '-scale-x-100': isFlipped && facingMode === 'user' }"
                                ></video>

                                <!-- Shutter Flash Effect saat mengambil foto -->
                                <div
                                    v-if="isShutterFlashing"
                                    class="absolute inset-0 bg-white z-30 transition-opacity duration-200 pointer-events-none"
                                ></div>

                                <!-- Interactive Tap-to-Focus Reticle Indicator -->
                                <div
                                    v-if="focusRing.show"
                                    class="absolute pointer-events-none -translate-x-1/2 -translate-y-1/2 z-20 transition-all duration-150"
                                    :style="{ left: `${focusRing.x}px`, top: `${focusRing.y}px` }"
                                >
                                    <div class="w-12 h-12 rounded-lg border-2 border-amber-400 bg-amber-400/10 shadow-[0_0_12px_rgba(251,191,36,0.6)] animate-ping"></div>
                                    <div class="absolute inset-0 w-12 h-12 rounded-lg border-2 border-amber-400 flex items-center justify-center">
                                        <span class="w-1.5 h-1.5 bg-amber-400 rounded-full"></span>
                                    </div>
                                </div>

                                <!-- Overlay Viewfinder Terkunci jika GPS Belum Aktif -->
                                <div
                                    v-if="!hasGpsLocation"
                                    class="absolute inset-0 bg-black/85 backdrop-blur-xs flex flex-col items-center justify-center p-4 text-center z-25 text-white space-y-2.5 select-none"
                                >
                                    <div class="p-3 rounded-full bg-amber-500/20 text-amber-400 border border-amber-500/30 shadow-lg">
                                        <Lock class="w-6 h-6" />
                                    </div>
                                    <div class="font-bold text-sm text-amber-300">Kamera Terkunci: Menunggu Titik GPS Realtime</div>
                                    <p class="text-[11px] text-slate-300 max-w-xs leading-relaxed">
                                        Sinyal GPS satelit belum terkunci. Aktifkan sensor GPS HP Anda dan tunggu hingga koordinat lokasi didapatkan.
                                    </p>
                                    <button
                                        type="button"
                                        @click.stop="startRealtimeLocation"
                                        class="px-3.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs inline-flex items-center gap-1.5 cursor-pointer shadow-md active:scale-95 transition"
                                    >
                                        <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': geoLoading }" />
                                        <span>Sinkronkan Ulang GPS</span>
                                    </button>
                                </div>

                                <!-- Top Viewfinder Bar: Live Status & Device Sensor Info (Tanpa Pilihan Manual) -->
                                <div class="absolute top-0 inset-x-0 p-2.5 bg-gradient-to-b from-black/80 via-black/40 to-transparent flex items-center justify-between pointer-events-auto">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-black/60 backdrop-blur-xs text-[10px] font-bold text-white border border-white/10">
                                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                                            <span class="tracking-wider uppercase">Live</span>
                                        </div>
                                        <div class="flex items-center gap-1 px-2.5 py-1 rounded-full bg-black/50 backdrop-blur-xs text-[10px] text-slate-200 border border-white/10">
                                            <Smartphone v-if="isDevicePortrait" class="w-3 h-3 text-blue-400" />
                                            <Monitor v-else class="w-3 h-3 text-blue-400" />
                                            <span>{{ isDevicePortrait ? 'Mode HP Tegak' : 'Mode Layar Lebar' }}</span>
                                        </div>
                                    </div>

                                    <!-- Quick Controls: Flip Camera Button (hanya jika multi kamera atau mobile) -->
                                    <div v-if="hasMultipleCameras" class="flex items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click.stop="flipCamera"
                                            class="px-2.5 py-1 rounded-full bg-black/65 hover:bg-black/90 active:scale-95 backdrop-blur-xs text-white border border-white/15 flex items-center gap-1.5 text-[10px] font-semibold transition cursor-pointer"
                                            :title="facingMode === 'user' ? 'Ganti ke Kamera Belakang' : 'Ganti ke Kamera Depan'"
                                        >
                                            <SwitchCamera class="w-3.5 h-3.5 text-blue-400" />
                                            <span>{{ facingMode === 'user' ? 'Ganti Belakang' : 'Ganti Depan' }}</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Authentic Field Survey Camera Timestamp (Warna Natural & Adaptif Responsive) -->
                                <div class="absolute bottom-0 inset-x-0 p-3 bg-gradient-to-t from-black/90 via-black/60 to-transparent text-white pointer-events-none select-none">
                                    <div class="space-y-0.5 text-[10px] sm:text-[11px] font-sans drop-shadow-sm">
                                        <div class="font-bold text-white text-xs truncate">
                                            PEMERINTAH PROVINSI DKI JAKARTA — SUDIN KOMINFOTIK JAKARTA UTARA
                                        </div>
                                        <div class="text-slate-100 font-medium truncate">
                                            Pegawai: {{ authUser.nama_lengkap }} ({{ authUser.nrk || authUser.nik || '-' }}) • Seksi: {{ authUser.seksi || 'KIP' }}
                                        </div>
                                        <div class="text-slate-200 flex items-center gap-1.5 flex-wrap text-[10px]">
                                            <span v-if="geoCoords.latitude !== null">
                                                Koordinat: {{ geoCoords.latitude.toFixed(6) }}, {{ geoCoords.longitude.toFixed(6) }}
                                            </span>
                                            <span v-else class="text-slate-400 italic">
                                                Menghubungkan sinyal satelit GPS...
                                            </span>
                                            <span v-if="geoCoords.accuracy !== null" class="text-slate-300">
                                                (±{{ geoCoords.accuracy }}m)
                                            </span>
                                            <span class="text-slate-400">•</span>
                                            <span>{{ currentTime || 'WIB' }}</span>
                                        </div>
                                        <div class="text-slate-300 truncate max-w-md text-[10px]">
                                            Lokasi: {{ geoAddress || dlForm.alamat || 'Menentukan titik presensi lapangan...' }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Camera Controls Bar -->
                            <div class="flex items-center justify-between gap-2 pt-1">
                                <button
                                    type="button"
                                    @click="stopCamera(true)"
                                    class="px-3 py-2 text-xs text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200 font-semibold transition cursor-pointer"
                                >
                                    Batal Kamera
                                </button>

                                <div class="flex items-center gap-2">
                                    <button
                                        v-if="hasMultipleCameras"
                                        type="button"
                                        @click="flipCamera"
                                        :title="facingMode === 'user' ? 'Ganti ke Kamera Belakang' : 'Ganti ke Kamera Depan'"
                                        class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-50 dark:hover:bg-slate-700/60 shadow-xs flex items-center gap-1.5 transition cursor-pointer active:scale-95"
                                    >
                                        <SwitchCamera class="w-4 h-4 text-blue-500" />
                                        <span>{{ facingMode === 'user' ? 'Kamera Belakang' : 'Kamera Depan' }}</span>
                                    </button>

                                    <button
                                        type="button"
                                        @click="capturePhoto"
                                        :disabled="!hasGpsLocation"
                                        :class="hasGpsLocation ? 'bg-blue-600 hover:bg-blue-500 text-white active:scale-95 cursor-pointer shadow-md hover:shadow-lg' : 'bg-slate-700/80 text-slate-400 cursor-not-allowed border border-slate-600'"
                                        class="px-4 py-2.5 font-bold rounded-xl flex items-center gap-2 transition"
                                    >
                                        <Lock v-if="!hasGpsLocation" class="w-4 h-4 text-amber-400" />
                                        <Camera v-else class="w-4 h-4" />
                                        <span>{{ hasGpsLocation ? 'Ambil Swa Foto' : 'Foto Terkunci (Menunggu GPS)' }}</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Preview Hasil Swafoto Kamera (Wajib) -->
                        <div
                            v-else-if="capturedImage"
                            class="relative rounded-2xl overflow-hidden bg-slate-950 flex flex-col items-center justify-center shadow-md border border-slate-700/60 group mx-auto transition-all duration-300"
                            :class="isDevicePortrait ? 'max-h-[58vh] sm:max-h-[460px] max-w-[340px] sm:max-w-[380px]' : 'max-h-[50vh] sm:max-h-[380px] w-full'"
                        >
                            <img
                                :src="capturedImage"
                                alt="Preview Swafoto Geotag"
                                class="w-full h-full object-contain cursor-pointer hover:opacity-95 transition"
                                @click="openPreview(capturedImage)"
                                title="Klik foto untuk melihat ukuran penuh"
                            />
                            
                            <!-- Geotagged Verified Badge -->
                            <div class="absolute bottom-2 left-2 px-2.5 py-1 rounded-lg bg-black/75 backdrop-blur-xs text-white text-[11px] font-bold flex items-center gap-1.5 border border-white/10 shadow-sm">
                                <CheckCircle2 class="w-3.5 h-3.5 text-emerald-400" />
                                <span>Swafoto Geotagged Terverifikasi</span>
                            </div>

                            <button
                                type="button"
                                @click="retakePhoto"
                                class="absolute top-2.5 right-2.5 bg-black/70 hover:bg-black/90 text-white rounded-full p-2 shadow-lg transition cursor-pointer flex items-center gap-1.5 text-xs font-bold px-3 py-1.5 border border-white/20"
                                title="Ambil Ulang Swa Foto"
                            >
                                <RotateCcw class="w-3.5 h-3.5" />
                                <span>Foto Ulang</span>
                            </button>
                        </div>

                        <!-- Tombol Buka Kamera (Swafoto Wajib) -->
                        <div v-else class="space-y-2.5">
                            <div
                                v-if="!hasGpsLocation"
                                class="p-3 rounded-xl bg-amber-500/10 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 text-xs flex items-start gap-2.5 shadow-2xs"
                            >
                                <Lock class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" />
                                <div class="space-y-1">
                                    <div class="font-bold flex items-center gap-2 text-amber-800 dark:text-amber-300">
                                        <span>Buka Kamera Terkunci — Menunggu Titik GPS Realtime</span>
                                        <span class="px-2 py-0.2 rounded-full text-[10px] font-bold bg-amber-200 text-amber-900 dark:bg-amber-900 dark:text-amber-200">Wajib GPS</span>
                                    </div>
                                    <p class="text-[11px] text-amber-700/90 dark:text-amber-300/80 leading-relaxed">
                                        Kamera dapat dibuka setelah sinyal GPS terdeteksi jika Anda ingin menyertakan swafoto (opsional). Pengajuan Dinas Luar tetap terkunci hingga lokasi GPS aktif dan terbaca.
                                    </p>
                                    <div class="pt-1">
                                        <button
                                            type="button"
                                            @click="startRealtimeLocation"
                                            class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-bold text-[11px] shadow-xs active:scale-95 transition cursor-pointer"
                                        >
                                            <RefreshCw class="w-3 h-3" :class="{ 'animate-spin': geoLoading }" />
                                            <span>{{ geoLoading ? 'Mencari Sinyal GPS...' : 'Aktifkan / Sinkronkan GPS' }}</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <button
                                type="button"
                                @click="startCamera"
                                :disabled="!hasGpsLocation"
                                :class="hasGpsLocation 
                                    ? 'border-blue-400 dark:border-blue-600 text-blue-600 dark:text-blue-400 hover:bg-blue-50 dark:hover:bg-blue-950/40 cursor-pointer shadow-xs group' 
                                    : 'border-slate-300 dark:border-slate-700 text-slate-400 dark:text-slate-500 bg-slate-100/70 dark:bg-slate-800/40 cursor-not-allowed opacity-80'"
                                class="w-full py-3.5 px-4 border-2 border-dashed rounded-2xl font-bold flex items-center justify-center gap-2 transition"
                            >
                                <Lock v-if="!hasGpsLocation" class="w-5 h-5 text-amber-500" />
                                <Camera v-else class="w-5 h-5 group-hover:scale-110 transition" />
                                <span>{{ hasGpsLocation ? 'Buka Kamera Swafoto (Opsional)' : 'Buka Kamera Terkunci (Aktifkan GPS)' }}</span>
                            </button>
                        </div>

                        <!-- Pesan Kesalahan Swafoto -->
                        <div v-if="photoError || dlForm.errors.foto" class="mt-2 p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs flex items-center gap-2 font-semibold">
                            <AlertCircle class="w-4 h-4 text-rose-500 shrink-0" />
                            <span>{{ photoError || dlForm.errors.foto }}</span>
                        </div>

                        <canvas ref="canvasRef" class="hidden"></canvas>
                    </div>

                    <!-- Bagian 2: Unggah Berkas Dokumen SPT / Surat Tugas (PDF) (Opsional) -->
                    <div class="pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block font-bold text-slate-700 dark:text-slate-300 text-xs">
                                Berkas Pendukung (Surat Tugas / SPT) <span class="text-slate-400 font-normal text-[11px]">(Opsional Dokumen PDF)</span>
                            </label>
                        </div>

                        <!-- Jika Berkas PDF Telah Diunggah -->
                        <div
                            v-if="isUploadedPdf"
                            class="p-3.5 rounded-xl bg-slate-900 border border-slate-700/80 shadow-xs flex items-center justify-between gap-3 text-white"
                        >
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-rose-500/20 border border-rose-500/30 flex items-center justify-center text-rose-400 shrink-0">
                                    <FileText class="w-5 h-5" />
                                </div>
                                <div class="min-w-0 space-y-0.5">
                                    <div class="font-bold text-xs truncate max-w-xs" :title="uploadedPdfInfo?.name">
                                        {{ uploadedPdfInfo?.name }}
                                    </div>
                                    <div class="text-[10px] text-slate-300 flex items-center gap-2">
                                        <span class="font-mono">{{ uploadedPdfInfo?.sizeFormatted }}</span>
                                        <span class="text-slate-500">•</span>
                                        <span class="text-emerald-400 font-semibold flex items-center gap-1">
                                            <CheckCircle2 class="w-3 h-3" /> PDF Terlampir
                                        </span>
                                    </div>
                                    <div v-if="compressionNotice" class="text-[10px] text-sky-300">
                                        {{ compressionNotice }}
                                    </div>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="removePdf"
                                class="px-2.5 py-1.5 rounded-lg bg-rose-600/30 hover:bg-rose-600/50 text-rose-200 border border-rose-500/30 text-[11px] font-semibold transition cursor-pointer flex items-center gap-1 shrink-0"
                                title="Hapus Berkas PDF"
                            >
                                <X class="w-3.5 h-3.5" />
                                <span>Hapus</span>
                            </button>
                        </div>

                        <!-- Jika Belum Mengunggah Berkas PDF -->
                        <div v-else>
                            <label
                                class="py-3 px-4 border-2 border-dashed border-slate-300 dark:border-slate-700 hover:border-rose-400 dark:hover:border-rose-500 rounded-xl text-slate-700 dark:text-slate-200 font-bold hover:bg-slate-50 dark:hover:bg-slate-800/60 cursor-pointer flex items-center justify-center gap-2 transition shadow-2xs group"
                            >
                                <FileText class="w-4 h-4 group-hover:scale-110 transition text-rose-500" />
                                <span>Unggah Berkas PDF (Surat Perintah Tugas / SPT)</span>
                                <input
                                    type="file"
                                    accept=".pdf,application/pdf"
                                    @change="handleFileInput"
                                    class="hidden"
                                />
                            </label>
                            <div class="text-[10px] text-slate-400 mt-1">
                                Khusus dokumen berformat PDF (maks. 50MB). Berkas di atas 10MB otomatis dikompresi sistem saat disimpan.
                            </div>
                        </div>

                        <!-- Pesan Kesalahan Berkas PDF -->
                        <div v-if="dlForm.errors.berkas_pdf" class="mt-2 p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs flex items-center gap-2 font-semibold">
                            <AlertCircle class="w-4 h-4 text-rose-500 shrink-0" />
                            <span>{{ dlForm.errors.berkas_pdf }}</span>
                        </div>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-700 dark:text-slate-300 mb-1">
                            {{ dlForm.tipe === 'CUTI' ? 'Alasan Cuti' : 'Keterangan / Nomor Surat Tugas' }} <span class="text-rose-500">*</span>
                        </label>
                        <textarea
                            v-model="dlForm.keterangan"
                            rows="2"
                            :placeholder="dlForm.tipe === 'CUTI' ? 'Tuliskan alasan pengajuan cuti...' : 'Uraikan maksud penugasan, nomor surat perintah tugas (SPT), atau agenda lapangan...'"
                            required
                            class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs shadow-xs focus:ring-blue-500 focus:border-blue-500 p-2.5"
                        ></textarea>
                    </div>

                    <!-- Peringatan Penguncian: Jika Lokasi GPS Belum Aktif / Belum Terbaca -->
                    <div
                        v-if="dlForm.tipe !== 'CUTI' && !hasGpsLocation"
                        class="p-3.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 text-xs flex items-start gap-3 shadow-2xs"
                    >
                        <div class="w-8 h-8 rounded-lg bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 mt-0.5 border border-amber-500/30">
                            <Lock class="w-4 h-4" />
                        </div>
                        <div class="flex-1 space-y-1">
                            <div class="font-bold text-amber-800 dark:text-amber-300 flex items-center gap-2">
                                <span>Pengajuan DL Terkunci: Lokasi GPS Wajib Aktif</span>
                                <span v-if="geoLoading" class="inline-flex items-center gap-1 text-[10px] font-normal text-amber-600 dark:text-amber-400">
                                    <RefreshCw class="w-3 h-3 animate-spin" /> Mendeteksi...
                                </span>
                            </div>
                            <p class="text-[11px] text-amber-700 dark:text-amber-300/90 leading-relaxed">
                                {{ geoError || 'Lokasi GPS (Live Location) belum terbaca. Mohon nyalakan sensor lokasi (GPS) pada perangkat Anda dan izinkan peramban mengakses lokasi agar formulir pengajuan Dinas Luar dapat dikirim.' }}
                            </p>
                            <div class="pt-1">
                                <button
                                    type="button"
                                    @click="startRealtimeLocation"
                                    :disabled="geoLoading"
                                    class="px-3 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-500 text-white font-bold text-[11px] inline-flex items-center gap-1.5 transition shadow-xs cursor-pointer disabled:opacity-50"
                                >
                                    <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': geoLoading }" />
                                    <span>{{ geoLoading ? 'Mendeteksi Titik GPS...' : 'Aktifkan / Sinkronkan Ulang GPS' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button
                            type="button"
                            @click="closeDlModal"
                            class="px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100 dark:text-slate-300 rounded-lg transition cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="dlForm.processing || (dlForm.tipe !== 'CUTI' && !hasGpsLocation)"
                            class="px-5 py-2.5 text-xs font-bold rounded-xl shadow-xs transition flex items-center gap-1.5"
                            :class="(dlForm.tipe === 'CUTI' || hasGpsLocation)
                                ? 'bg-blue-600 hover:bg-blue-500 text-white cursor-pointer active:scale-95 shadow-md'
                                : 'bg-slate-200 dark:bg-slate-800 text-slate-400 dark:text-slate-500 cursor-not-allowed border border-slate-300/60 dark:border-slate-700'"
                        >
                            <CheckCircle2 v-if="dlForm.tipe === 'CUTI' || hasGpsLocation" class="w-4 h-4" />
                            <Lock v-else class="w-4 h-4 text-amber-500" />
                            <span>
                                {{ dlForm.processing
                                    ? 'Mengirim Pengajuan...'
                                    : (dlForm.tipe === 'CUTI'
                                        ? 'Kirim Pengajuan Cuti'
                                        : hasGpsLocation
                                        ? 'Kirim Pengajuan DL'
                                        : (geoLoading ? 'Mencari Lokasi GPS...' : 'Kirim Dikunci (GPS Belum Terbaca)')) }}
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ============================================================ -->
        <!-- MODAL PREVIEW FOTO FULL                                      -->
        <!-- ============================================================ -->
        <!-- ============================================================ -->
        <!-- MODAL PREVIEW FOTO FULL (DAPAT DIKLIK & DIBUKA RESOLUSI ASLI) -->
        <!-- ============================================================ -->
        <div
            v-if="previewPhotoUrl"
            class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-6 bg-black/90 backdrop-blur-md cursor-pointer select-none"
            @click="previewPhotoUrl = null"
        >
            <div class="relative max-w-4xl max-h-[94vh] flex flex-col items-center justify-center" @click.stop>
                <img
                    :src="previewPhotoUrl"
                    alt="Foto Geotag"
                    class="max-w-full max-h-[82vh] object-contain shadow-2xl block rounded-xl border border-white/15"
                    @error="onModalImgError"
                />
                <div class="mt-3 flex items-center gap-2">
                    <a
                        :href="previewPhotoUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="px-4 py-2 rounded-xl bg-white/20 hover:bg-white/30 text-white text-xs font-bold backdrop-blur-xs transition flex items-center gap-1.5 cursor-pointer shadow-md"
                        title="Buka atau unduh file resolusi penuh di tab baru"
                    >
                        <ExternalLink class="w-3.5 h-3.5" />
                        <span>Buka / Unduh Resolusi Asli</span>
                    </a>
                    <button
                        type="button"
                        @click="previewPhotoUrl = null"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold shadow-md transition flex items-center gap-1.5 cursor-pointer"
                    >
                        <X class="w-3.5 h-3.5" />
                        <span>Tutup Pratinjau</span>
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
