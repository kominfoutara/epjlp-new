// Emit one JSON object per row from the six application tables in a MySQL dump.
// No SQL from the dump is executed.
const fs = require('fs');
const file = process.argv[2];
if (!file) throw new Error('Usage: node scripts/legacy-dump-rows.cjs <dump.sql>');
const source = fs.readFileSync(file, 'utf8');
const allowed = new Set(['user', 'absensi', 'aktivitas', 'dinas_luar', 'kategori_aktivitas', 'laporan_bulanan_aktivitas']);

function parseValues(body) {
    const rows = [];
    let index = 0;
    const skip = () => { while (/\s/.test(body[index] || '') && index < body.length) index++; };
    while (index < body.length) {
        skip();
        if (body[index] === ',') { index++; continue; }
        if (index >= body.length) break;
        if (body[index++] !== '(') throw new Error(`Expected tuple at ${index}`);
        const row = [];
        while (index < body.length) {
            skip();
            let value;
            if (body[index] === "'") {
                index++;
                let result = '';
                let closed = false;
                while (index < body.length) {
                    const char = body[index++];
                    if (char === '\\') {
                        const escaped = body[index++];
                        result += ({ '0': '\0', n: '\n', r: '\r', t: '\t', b: '\b', Z: '\x1a' })[escaped] ?? escaped;
                    } else if (char === "'" && body[index] === "'") {
                        result += "'"; index++;
                    } else if (char === "'") {
                        closed = true; break;
                    } else result += char;
                }
                if (!closed) throw new Error('Unclosed SQL string');
                value = result;
            } else {
                const start = index;
                while (index < body.length && body[index] !== ',' && body[index] !== ')') index++;
                const raw = body.slice(start, index).trim();
                value = raw.toUpperCase() === 'NULL' ? null : raw;
            }
            row.push(value);
            skip();
            if (body[index] === ',') { index++; continue; }
            if (body[index] === ')') { index++; break; }
            throw new Error(`Expected tuple separator at ${index}`);
        }
        rows.push(row);
    }
    return rows;
}

const statement = /INSERT INTO `([a-z_]+)` \(([^\r\n]+)\) VALUES\s*/g;
let match;
while ((match = statement.exec(source))) {
    const table = match[1];
    let cursor = statement.lastIndex;
    let quoted = false;
    while (cursor < source.length) {
        const char = source[cursor];
        if (quoted && char === '\\') { cursor += 2; continue; }
        if (char === "'") {
            if (quoted && source[cursor + 1] === "'") { cursor += 2; continue; }
            quoted = !quoted;
        }
        if (!quoted && char === ';') break;
        cursor++;
    }
    if (cursor >= source.length) throw new Error(`Unterminated INSERT for ${table}`);
    if (allowed.has(table)) {
        const columns = [...match[2].matchAll(/`([^`]+)`/g)].map(item => item[1]);
        for (const values of parseValues(source.slice(statement.lastIndex, cursor))) {
            if (values.length !== columns.length) throw new Error(`Column count mismatch in ${table}`);
            process.stdout.write(JSON.stringify({ table, row: Object.fromEntries(columns.map((column, i) => [column, values[i]])) }) + '\n');
        }
    }
    statement.lastIndex = cursor + 1;
}
