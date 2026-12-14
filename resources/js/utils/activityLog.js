import { Monitor, Smartphone, Tablet, Terminal, Globe } from 'lucide-vue-next';

/**
 * Format timestamp ISO menjadi waktu WIB terstandar.
 */
export function formatWibDateTime(dateStr) {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    if (Number.isNaN(d.getTime())) return String(dateStr);

    const formatted = d.toLocaleDateString('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });

    return `${formatted} WIB`;
}

/**
 * Format jam saja dalam WIB (untuk indikator sinkronisasi realtime).
 */
export function formatWibTimeOnly(dateStr) {
    if (!dateStr) return '-';
    const d = dateStr instanceof Date ? dateStr : new Date(dateStr);
    if (Number.isNaN(d.getTime())) return '-';

    return `${d.toLocaleTimeString('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    })} WIB`;
}

/**
 * Hitung usia waktu relatif dalam bahasa Indonesia secara reaktif.
 */
export function formatRelativeTime(dateStr, nowMs = Date.now()) {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    const ms = d.getTime();
    if (Number.isNaN(ms)) return '-';

    const diffSec = Math.max(0, Math.floor((nowMs - ms) / 1000));

    if (diffSec < 10) return 'Baru saja';
    if (diffSec < 60) return `${diffSec} detik lalu`;

    const diffMin = Math.floor(diffSec / 60);
    if (diffMin < 60) return `${diffMin} menit lalu`;

    const diffHour = Math.floor(diffMin / 60);
    if (diffHour < 24) {
        const remMin = diffMin % 60;
        return remMin > 0 && diffHour < 4
            ? `${diffHour} jam ${remMin} menit lalu`
            : `${diffHour} jam lalu`;
    }

    const diffDay = Math.floor(diffHour / 24);
    if (diffDay === 1) return 'Kemarin';
    if (diffDay < 30) return `${diffDay} hari lalu`;

    return d.toLocaleDateString('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
}

/**
 * Cek apakah log berumur di bawah 2 menit (untuk penanda aktivitas segar).
 */
export function isFreshLog(dateStr, nowMs = Date.now(), thresholdSeconds = 120) {
    if (!dateStr) return false;
    const ms = new Date(dateStr).getTime();
    if (Number.isNaN(ms)) return false;

    const diffSec = (nowMs - ms) / 1000;
    return diffSec >= 0 && diffSec <= thresholdSeconds;
}

/**
 * Label kontekstual waktu kejadian sesuai aksi Login / Log-out / Keamanan.
 */
export function getActionTimeLabel(action) {
    switch (action) {
        case 'LOGIN':
            return 'Waktu Login';
        case 'LOGOUT':
            return 'Waktu Log-out';
        case 'LOGIN_GAGAL':
            return 'Login Gagal';
        case 'SPAM_LOGIN':
            return 'Deteksi Spam';
        default:
            return 'Waktu Kejadian';
    }
}

/**
 * Ambil metadata perangkat yang konsisten dari prop device_info atau fallback UA.
 */
export function resolveDeviceInfo(log) {
    const info = log?.device_info;
    if (info && info.browser && info.os) {
        return info;
    }

    const ua = String(log?.user_agent || '');
    return {
        device_type: ua.includes('Mobile') ? 'Mobile' : (ua ? 'Desktop' : 'Tidak Diketahui'),
        os: ua.includes('Windows') ? 'Windows' : (ua ? 'Lainnya' : 'Tidak Diketahui'),
        browser: ua ? 'Browser Web' : 'Tidak Diketahui',
        device_model: null,
        summary: ua || 'Perangkat Tidak Diketahui',
        raw: ua,
    };
}

/**
 * Ambil metadata koneksi & nama jaringan secara konsisten dari prop network_info atau fallback IP.
 */
export function resolveNetworkInfo(log) {
    if (log?.network_info && log.network_info.name) {
        return log.network_info;
    }

    const ip = log?.ip_address || '-';
    const label = log?.network_label || '-';
    let shortBadge = '-';
    if (label.includes('Localhost')) shortBadge = 'Lokal';
    else if (label.includes('LAN')) shortBadge = 'LAN';
    else if (label.includes('Publik')) shortBadge = 'Publik';

    return {
        ip,
        name: label,
        label,
        short_badge: shortBadge,
        category: shortBadge === 'Lokal' ? 'localhost' : (shortBadge === 'LAN' ? 'lan' : (shortBadge === 'Publik' ? 'public' : 'unknown')),
        connection_type: null,
        connection_label: 'Standar HTTP',
        effective_type: null,
        downlink_mbps: null,
        rtt_ms: null,
        subnet: null,
        host: null,
        country: null,
    };
}

export function getDeviceIcon(deviceType) {
    switch (deviceType) {
        case 'Mobile':
            return Smartphone;
        case 'Tablet':
            return Tablet;
        case 'Bot/CLI':
            return Terminal;
        case 'Desktop':
            return Monitor;
        default:
            return Globe;
    }
}

export function getActionBadgeClass(action) {
    if (!action) return 'bg-slate-100 text-slate-700 border-slate-200';
    if (action === 'SPAM_LOGIN') {
        return 'bg-rose-600 text-white border-rose-700';
    }
    if (action === 'LOGIN_GAGAL') {
        return 'bg-rose-50 text-rose-800 border-rose-200';
    }
    if (action === 'LOGIN') {
        return 'bg-emerald-50 text-emerald-800 border-emerald-200';
    }
    if (action === 'LOGOUT') {
        return 'bg-slate-100 text-slate-700 border-slate-300';
    }
    if (action.includes('LOGIN') || action.includes('LOGOUT')) {
        return 'bg-sky-50 text-sky-800 border-sky-200';
    }
    return 'bg-slate-100 text-slate-700 border-slate-200';
}

export function getRoleBadgeClass(role) {
    switch (role) {
        case 'Superadmin':
            return 'bg-slate-900 text-white border-slate-900';
        case 'Kasudin':
            return 'bg-blue-50 text-blue-800 border-blue-200';
        case 'Kasi':
            return 'bg-teal-50 text-teal-800 border-teal-200';
        case 'Temporary':
            return 'bg-amber-50 text-amber-800 border-amber-200';
        case 'PJLP':
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200';
    }
}

export function getNetworkBadgeClass(input) {
    const val = String(input || '').toLowerCase();
    if (!val || val === '-') return 'bg-slate-100 text-slate-600 border-slate-200';
    if (val.includes('seluler') || val.includes('cellular') || val.includes('publik') || val.includes('public')) {
        return 'bg-amber-50 text-amber-800 border-amber-200';
    }
    if (val.includes('wifi') || val.includes('wi-fi') || val.includes('ethernet') || val.includes('lan')) {
        return 'bg-sky-50 text-sky-700 border-sky-200';
    }
    return 'bg-slate-100 text-slate-600 border-slate-200';
}

export function buildAuditSummaryText(log) {
    if (!log) return '';
    const device = resolveDeviceInfo(log);
    const network = resolveNetworkInfo(log);
    const userName = log.user_name || log.user?.nama_lengkap || 'Sistem';
    const userRole = log.user_role || log.user?.role || '-';
    const seksi = log.user_seksi ? ` • ${log.user_seksi}` : '';
    const timeLabel = getActionTimeLabel(log.action);

    const lines = [
        `[LOG KEAMANAN LOGIN E-PJLP #${log.id}]`,
        `${timeLabel} : ${formatWibDateTime(log.created_at)}`,
        `Pengguna     : ${userName} (${userRole}${seksi})`,
        `Status       : ${log.action}`,
        `Deskripsi    : ${log.description}`,
        `IP & Jaringan: ${network.ip} • ${network.name}`,
        `Koneksi      : ${network.connection_label || '-'}`,
        `Perangkat    : ${device.device_type}${device.device_model ? ` (${device.device_model})` : ''} • ${device.os} • ${device.browser}`,
    ];

    if (log.properties?.durasi_sesi) {
        lines.push(`Durasi Sesi  : ${log.properties.durasi_sesi}`);
    }

    return lines.join('\n');
}
