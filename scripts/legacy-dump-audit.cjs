const readline = require('readline');
const counts = {};
const invalidDates = {};
const values = {};
const ids = {};
const maxLengths = {};
const relevant = {
    user: ['role', 'status_user', 'jam_masuk', 'jam_pulang'],
    aktivitas: ['status_validasi'],
    dinas_luar: ['tipe', 'status_verifikasi'],
};
const input = readline.createInterface({ input: process.stdin });
input.on('line', line => {
    if (!line) return;
    const { table, row } = JSON.parse(line);
    counts[table] = (counts[table] || 0) + 1;
    if (row.id !== undefined) {
        ids[table] ??= { min: Infinity, max: -Infinity };
        ids[table].min = Math.min(ids[table].min, Number(row.id));
        ids[table].max = Math.max(ids[table].max, Number(row.id));
    }
    for (const [column, value] of Object.entries(row)) {
        if (typeof value === 'string') {
            const key = `${table}.${column}`;
            maxLengths[key] = Math.max(maxLengths[key] || 0, value.length);
        }
        if ((column.includes('tanggal') || column === 'mulai_bekerja' || column === 'waktu' || column.endsWith('_at')) && typeof value === 'string' && value.startsWith('0000-00-00')) {
            invalidDates[`${table}.${column}`] = (invalidDates[`${table}.${column}`] || 0) + 1;
        }
    }
    for (const column of relevant[table] || []) {
        const key = `${table}.${column}`;
        values[key] ??= {};
        values[key][row[column]] = (values[key][row[column]] || 0) + 1;
    }
});
input.on('close', () => console.log(JSON.stringify({ counts, ids, invalidDates, values, maxLengths }, null, 2)));
