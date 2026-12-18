import { loadScannerLibrary, releaseScanner } from './camera-library.js';

const CAMERA_START_TIMEOUT = 20000;
const SUPPORTED_FORMATS = ['CODE_128', 'CODE_39', 'EAN_13', 'UPC_A', 'QR_CODE'];
const CAMERA_LABELS = {
    inactive: 'Kamera tidak aktif',
    loading: 'Membuka kamera...',
    active: 'Kamera aktif',
    denied: 'Akses kamera ditolak',
    error: 'Kamera tidak tersedia',
};

export function cameraLabel(state) {
    return CAMERA_LABELS[state] ?? CAMERA_LABELS.inactive;
}

export function createCameraControls(lifecycle, onDecoded) {
    // Media and SDK instances must stay outside Alpine's reactive proxy.
    let scanner = null;
    let generation = 0;
    let reader;

    return {
        cameraState: 'inactive',
        cameraMessage: '',
        cameraStartPending: false,
        stopping: false,
        torchSupported: false,
        torchOn: false,

        async startScanner() {
            if (lifecycle.disposed || this.cameraStartPending || this.stopping || this.cameraState === 'active') return;
            this.cameraMessage = '';
            if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
                this.cameraState = 'error';
                this.cameraMessage = 'Kamera memerlukan browser yang mendukung akses kamera melalui HTTPS atau localhost. Gunakan pemindai USB atau input manual.';
                return;
            }

            const current = ++generation;
            this.cameraState = 'loading';
            this.cameraStartPending = true;
            let timeout;
            let startPromise;
            let settledStart;
            try {
                await loadScannerLibrary();
                if (lifecycle.disposed || current !== generation) return;
                await this.$nextTick();
                reader = this.$refs.reader;
                const instance = new window.Html5Qrcode(reader.id, {
                    formatsToSupport: SUPPORTED_FORMATS
                        .map(format => window.Html5QrcodeSupportedFormats[format]),
                    verbose: false,
                });
                scanner = instance;
                startPromise = instance.start(
                    { facingMode: 'environment' },
                    { fps: 10, aspectRatio: 16 / 9 },
                    decoded => {
                        if (this.cameraState === 'active' && !lifecycle.disposed) onDecoded.call(this, decoded);
                    },
                    () => {},
                );
                // If navigation, cancellation or timeout happens while permission is pending,
                // a late camera stream must still be stopped immediately.
                settledStart = startPromise.then(async () => {
                    // Some SDK versions resolve start before the native video is playable.
                    // Await actual playback before exposing an active camera or tearing it down.
                    const video = reader?.querySelector?.('video');
                    if (video) await video.play();
                    if (lifecycle.disposed || current !== generation) await releaseScanner(instance, reader);
                });
                await Promise.race([
                    settledStart,
                    new Promise((_, reject) => {
                        timeout = window.setTimeout(() => reject(new Error('camera-timeout')), CAMERA_START_TIMEOUT);
                    }),
                ]);
                if (lifecycle.disposed || current !== generation) return;
                this.cameraState = 'active';
                try { this.torchSupported = Boolean(instance.getRunningTrackCapabilities?.().torch); } catch { this.torchSupported = false; }
            } catch (error) {
                if (lifecycle.disposed || current !== generation) {
                    await releaseScanner(scanner, reader);
                    return;
                }
                generation++;
                const message = String(error?.name || '') + ' ' + String(error?.message || error);
                this.cameraState = /NotAllowed|PermissionDenied|permission denied|Permission denied/i.test(message) ? 'denied' : 'error';
                if (this.cameraState === 'denied') {
                    this.cameraMessage = 'Izin kamera ditolak. Izinkan akses kamera di pengaturan browser, lalu coba lagi. Anda tetap dapat memakai USB atau input manual.';
                } else if (/NotFound|DevicesNotFound/i.test(message)) {
                    this.cameraMessage = 'Kamera tidak ditemukan pada perangkat ini. Gunakan pemindai USB atau input manual.';
                } else if (/NotReadable|TrackStart|in use/i.test(message)) {
                    this.cameraMessage = 'Kamera sedang digunakan atau tidak dapat dibuka. Tutup aplikasi lain yang memakai kamera, lalu coba lagi.';
                } else if (/camera-timeout/.test(message)) {
                    this.cameraMessage = 'Kamera belum merespons. Selesaikan permintaan izin browser sebelum mencoba lagi, atau gunakan input USB/manual.';
                } else if (/scanner-library/.test(message)) {
                    this.cameraMessage = 'Library kamera gagal dimuat. Periksa koneksi lalu coba lagi. Input USB dan manual tetap dapat digunakan.';
                } else {
                    this.cameraMessage = 'Kamera gagal diaktifkan. Periksa izin dan perangkat kamera, lalu coba lagi atau gunakan USB/manual.';
                }
                await releaseScanner(scanner, reader);
            } finally {
                window.clearTimeout(timeout);
                // Do not open a second stream while a native permission prompt is unresolved.
                if (settledStart) {
                    void settledStart.finally(() => { this.cameraStartPending = false; }).catch(() => {});
                } else {
                    this.cameraStartPending = false;
                }
            }
        },

        async stopScanner() {
            generation++;
            this.cameraState = 'inactive';
            this.torchOn = false;
            this.torchSupported = false;
            this.stopping = true;
            const instance = scanner;
            // Startup owns late stream cleanup until native playback/permission settles.
            if (!this.cameraStartPending) {
                scanner = null;
                await releaseScanner(instance, reader);
            }
            this.stopping = false;
        },

        async toggleTorch() {
            if (!scanner || !this.torchSupported) return;
            try {
                await scanner.applyVideoConstraints({ advanced: [{ torch: !this.torchOn }] });
                this.torchOn = !this.torchOn;
            } catch {
                this.cameraMessage = 'Lampu kamera tidak dapat diubah pada perangkat ini.';
            }
        },
    };
}
