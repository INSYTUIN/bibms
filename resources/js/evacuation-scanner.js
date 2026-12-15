import { BrowserMultiFormatReader } from '@zxing/browser';

export function attendanceCode(text) {
    let code = text.trim();
    if (/^https?:\/\//i.test(code)) {
        try {
            code = new URL(code).searchParams.get('code') || '';
        } catch {
            return null;
        }
    }
    return /^EV-[0-9]{4,19}-(IN|OUT)-[A-F0-9]{20}$/i.test(code) ? code.toUpperCase() : null;
}

function connectScanner(section) {
    const form = section.querySelector('[data-scan-form]');
    const start = section.querySelector('[data-scan-start]');
    const stop = section.querySelector('[data-scan-stop]');
    const photo = section.querySelector('[data-scan-photo]');
    const video = section.querySelector('[data-scan-video]');
    const status = section.querySelector('[data-scan-status]');
    const reader = new BrowserMultiFormatReader();
    let cameraRunning = false;
    let starting = false;
    let controls = null;

    function stopCamera() {
        cameraRunning = false;
        controls?.stop();
        controls = null;
        video.hidden = true;
        start.disabled = starting;
        stop.hidden = true;
    }

    function accept(text) {
        const code = attendanceCode(text);
        if (code === null) {
            status.textContent = 'Use an evacuation attendance QR or barcode from the center.';
            return false;
        }
        stopCamera();
        form.elements.namedItem('code').value = code;
        form.requestSubmit();
        return true;
    }

    start.addEventListener('click', async () => {
        if (starting || cameraRunning) return;
        starting = true;
        cameraRunning = true;
        start.disabled = true;
        stop.hidden = false;
        video.hidden = false;
        status.textContent = 'Point the camera at the center’s QR code or barcode.';
        try {
            const scanner = await reader.decodeFromConstraints(
                { audio: false, video: { facingMode: { ideal: 'environment' } } },
                video,
                result => {
                    if (result && cameraRunning) accept(result.getText());
                },
            );
            if (cameraRunning) controls = scanner;
            else scanner.stop();
        } catch {
            if (cameraRunning) status.textContent = 'Camera access failed. Choose a barcode photo or enter the code manually.';
            stopCamera();
        } finally {
            starting = false;
            start.disabled = cameraRunning;
        }
    });

    stop.addEventListener('click', () => {
        stopCamera();
        status.textContent = '';
    });

    photo.addEventListener('change', async () => {
        const file = photo.files[0];
        if (!file) return;
        stopCamera();
        photo.value = '';
        status.textContent = 'Reading the barcode photo…';
        const objectUrl = URL.createObjectURL(file);
        try {
            const result = await reader.decodeFromImageUrl(objectUrl);
            accept(result.getText());
        } catch {
            status.textContent = 'No readable barcode was found. Try a clearer photo or enter the code manually.';
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
    });

    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        start.hidden = true;
        status.textContent = 'Live camera scanning uses HTTPS. Choose a barcode photo or enter the code manually.';
    }

    section.querySelector('.evacuation-scan-controls').hidden = false;
    window.addEventListener('pagehide', stopCamera);
}

if (typeof document !== 'undefined') {
    document.querySelectorAll('[data-evacuation-scanner]').forEach(connectScanner);
}
