const xml = value => String(value).replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&apos;' })[char]);

function crc32(bytes) {
    let crc = 0xffffffff;
    for (const byte of bytes) {
        crc ^= byte;
        for (let bit = 0; bit < 8; bit++) crc = (crc >>> 1) ^ (crc & 1 ? 0xedb88320 : 0);
    }
    return (crc ^ 0xffffffff) >>> 0;
}

// Small, uncompressed ZIP container for the XML parts of the workbook.
function zipParts(parts) {
    const encoder = new TextEncoder();
    const files = [];
    const directory = [];
    let offset = 0;
    let directoryLength = 0;

    for (const [fileName, source] of Object.entries(parts)) {
        const name = encoder.encode(fileName);
        const data = encoder.encode(source);
        const crc = crc32(data);
        const file = new Uint8Array(30 + name.length);
        const head = new DataView(file.buffer);
        head.setUint32(0, 0x04034b50, true);
        head.setUint16(4, 20, true);
        head.setUint16(12, 0x21, true);
        head.setUint32(14, crc, true);
        head.setUint32(18, data.length, true);
        head.setUint32(22, data.length, true);
        head.setUint16(26, name.length, true);
        file.set(name, 30);

        const central = new Uint8Array(46 + name.length);
        const index = new DataView(central.buffer);
        index.setUint32(0, 0x02014b50, true);
        index.setUint16(4, 20, true);
        index.setUint16(6, 20, true);
        index.setUint16(14, 0x21, true);
        index.setUint32(16, crc, true);
        index.setUint32(20, data.length, true);
        index.setUint32(24, data.length, true);
        index.setUint16(28, name.length, true);
        index.setUint32(42, offset, true);
        central.set(name, 46);
        files.push(file, data);
        directory.push(central);
        offset += file.length + data.length;
        directoryLength += central.length;
    }

    const end = new Uint8Array(22);
    const trailer = new DataView(end.buffer);
    trailer.setUint32(0, 0x06054b50, true);
    trailer.setUint16(8, directory.length, true);
    trailer.setUint16(10, directory.length, true);
    trailer.setUint32(12, directoryLength, true);
    trailer.setUint32(16, offset, true);
    return [...files, ...directory, end];
}

function buildXlsx(rows) {
    const declaration = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    const spreadsheet = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    const documentRel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    const packageRel = 'http://schemas.openxmlformats.org/package/2006/relationships';
    const content = rows.map((row, rowIndex) => `<row r="${rowIndex + 1}">${row.map((cell, index) => {
        const ref = `${'ABCDEFGH'[index]}${rowIndex + 1}`;
        if (typeof cell === 'number') return `<c r="${ref}"><v>${cell}</v></c>`;
        return `<c r="${ref}" t="inlineStr"><is><t xml:space="preserve">${xml(cell)}</t></is></c>`;
    }).join('')}</row>`).join('');

    return zipParts({
        '[Content_Types].xml': `${declaration}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>`,
        '_rels/.rels': `${declaration}<Relationships xmlns="${packageRel}"><Relationship Id="rId1" Type="${documentRel}/officeDocument" Target="xl/workbook.xml"/></Relationships>`,
        'xl/workbook.xml': `${declaration}<workbook xmlns="${spreadsheet}" xmlns:r="${documentRel}"><sheets><sheet name="گردش حساب" sheetId="1" r:id="rId1"/></sheets></workbook>`,
        'xl/_rels/workbook.xml.rels': `${declaration}<Relationships xmlns="${packageRel}"><Relationship Id="rId1" Type="${documentRel}/worksheet" Target="worksheets/sheet1.xml"/></Relationships>`,
        'xl/worksheets/sheet1.xml': `${declaration}<worksheet xmlns="${spreadsheet}"><sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="2" width="19" customWidth="1"/><col min="3" max="3" width="37" customWidth="1"/><col min="4" max="8" width="21" customWidth="1"/></cols><sheetData>${content}</sheetData></worksheet>`,
    });
}
