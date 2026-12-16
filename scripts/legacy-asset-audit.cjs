const fs = require('fs');
const path = require('path');
const readline = require('readline');
const counts = { dl_photos: 0, dl_photos_available: 0, activity_attachments: 0, activity_attachments_available: 0 };
const input = readline.createInterface({ input: process.stdin });
input.on('line', line => {
    if (!line) return;
    const { table, row } = JSON.parse(line);
    if (table === 'dinas_luar' && row.foto) {
        counts.dl_photos++;
        const name = path.basename(row.foto.replaceAll('\\', '/'));
        if (fs.existsSync(path.join('public', 'upload', 'dinas_luar', name))) counts.dl_photos_available++;
    }
    if (table === 'aktivitas' && row.lampiran) {
        for (const part of row.lampiran.split(',').map(x => x.trim()).filter(Boolean)) {
            counts.activity_attachments++;
            const name = path.basename(part.replaceAll('\\', '/'));
            if (fs.existsSync(path.join('storage', 'app', 'public', 'lampiran_aktivitas', name)) || fs.existsSync(path.join('public', 'upload', 'lampiran', name))) counts.activity_attachments_available++;
        }
    }
});
input.on('close', () => console.log(JSON.stringify(counts, null, 2)));
