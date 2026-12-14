/**
 * Kembalikan tanggal lokal browser dalam format YYYY-MM-DD tanpa konversi UTC.
 */
export function getLocalDateString(date = new Date()) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

/**
 * Kembalikan bulan lokal browser dalam format YYYY-MM tanpa konversi UTC.
 */
export function getLocalMonthString(date = new Date()) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');

    return `${year}-${month}`;
}
