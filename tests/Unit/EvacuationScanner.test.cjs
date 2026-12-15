const { test } = require('node:test');
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { BrowserMultiFormatReader } = require('@zxing/browser');
const { RGBLuminanceSource, HybridBinarizer, BinaryBitmap } = require('@zxing/library');

test('attendance scanner accepts signed code shapes and extracts codes without navigating to unknown hosts', async () => {
    const { attendanceCode } = await import('../../resources/js/evacuation-scanner.js');
    const code = 'EV-0001-IN-0123456789ABCDEF0123';
    assert.equal(attendanceCode(' ' + code.toLowerCase() + ' '), code);
    assert.equal(attendanceCode('http://192.168.100.11:8000/portal/evacuations/review?code=' + code), code);
    assert.equal(attendanceCode('https://unknown.example/no-code'), null);
    assert.equal(attendanceCode('javascript:alert(1)'), null);
    assert.equal(attendanceCode('EV-0001-IN-invalid'), null);
});

test('the scanner decodes both generated attendance QR signs', async () => {
    const { attendanceCode } = await import('../../resources/js/evacuation-scanner.js');
    for (const action of ['IN', 'OUT']) {
        const code = 'EV-0001-' + action + '-0123456789ABCDEF0123';
        const url = 'http://192.168.100.11:8000/portal/evacuations/review?code=' + code;
        const image = execFileSync('php', ['-r', "require 'vendor/autoload.php'; echo App\\RegistrationQrCode::image($argv[1], true);", url], { encoding: 'utf8' });
        const svg = Buffer.from(image.split(',')[1], 'base64').toString('utf8');
        const modules = Number(svg.match(/viewBox="0 0 (\d+) /)[1]);
        const scale = 5;
        const size = modules * scale;
        const pixels = new Uint8ClampedArray(size * size).fill(255);
        for (const [, x, y] of svg.matchAll(/M(\d+) (\d+)h1v1h-1z/g)) {
            for (let row = 0; row < scale; row++) {
                const offset = (Number(y) * scale + row) * size + Number(x) * scale;
                pixels.fill(0, offset, offset + scale);
            }
        }
        const bitmap = new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(pixels, size, size)));
        const result = new BrowserMultiFormatReader().decodeBitmap(bitmap);
        assert.equal(result.getText(), url);
        assert.equal(attendanceCode(result.getText()), code);
    }
});
