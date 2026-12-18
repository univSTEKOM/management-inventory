import assert from 'node:assert/strict';
import { beforeEach, test } from 'node:test';
import assetScanner from '../../resources/js/asset-scanner.js';

let instances;
let startError;
let startDeferred;
let doc;

function deferred() {
    let resolve;
    let reject;
    const promise = new Promise((yes, no) => { resolve = yes; reject = no; });
    return { promise, resolve, reject };
}

const tick = () => new Promise(resolve => setImmediate(resolve));
async function waitFor(predicate) {
    for (let attempt = 0; attempt < 100; attempt++) {
        if (predicate()) return;
        await new Promise(resolve => setTimeout(resolve, 2));
    }
    assert.fail('Scanner operation did not settle');
}

beforeEach(() => {
    instances = [];
    startError = null;
    startDeferred = null;
    doc = new EventTarget();
    doc.createElement = () => ({ remove() {} });
    doc.head = { appendChild(script) { queueMicrotask(() => script.onerror()); } };
    globalThis.document = doc;
    const browser = new EventTarget();
    Object.assign(browser, {
        setTimeout, clearTimeout, isSecureContext: true,
        Html5QrcodeSupportedFormats: Object.fromEntries(['CODE_128', 'CODE_39', 'EAN_13', 'UPC_A', 'QR_CODE'].map(format => [format, format])),
        Html5Qrcode: class {
            constructor(id, options) { this.options = options; this.stops = 0; this.clears = 0; instances.push(this); }
            start(camera, options, decode) {
                this.camera = camera;
                this.decode = decode;
                if (startError) return Promise.reject(startError);
                return startDeferred?.promise ?? Promise.resolve();
            }
            stop() { this.stops++; return Promise.resolve(); }
            clear() { this.clears++; }
            getRunningTrackCapabilities() { return { torch: true }; }
            applyVideoConstraints(constraints) { this.constraints = constraints; return Promise.resolve(); }
        },
    });
    globalThis.window = browser;
    Object.defineProperty(globalThis, 'navigator', { configurable: true, value: { mediaDevices: { getUserMedia() {} } } });
});

function component(lookup = async () => 'found') {
    const calls = [];
    const events = [];
    const scanner = assetScanner({ handleScanResult(code) { calls.push(code); return lookup(code); } });
    scanner.$nextTick = async () => {};
    scanner.$refs = { reader: { id: 'test-reader' } };
    scanner.$dispatch = (name, detail) => events.push({ name, detail });
    scanner.init();
    return { scanner, calls, events };
}

test('USB/manual preserve strings, skip empty input, deduplicate Enter and permit an explicit retry', async () => {
    const { scanner, calls } = component();
    await scanner.submitBarcode(' ');
    scanner.barcode = '000123/A-#';
    await scanner.submitBarcode();
    await scanner.submitBarcode('000123/A-#');
    assert.deepEqual(calls, ['000123/A-#']);
    assert.equal(scanner.barcode, '');
    await scanner.submitBarcode('000123/A-#', true);
    assert.equal(calls.length, 2);
    scanner.destroy();
});

test('rapid scans are serialized; only the latest pending code runs after the current lookup', async () => {
    const pending = deferred();
    const { scanner, calls } = component(code => code === 'FIRST' ? pending.promise : Promise.resolve('found'));
    const first = scanner.submitBarcode('FIRST');
    await tick();
    await scanner.submitBarcode('SECOND');
    await scanner.submitBarcode('THIRD');
    assert.equal(scanner.searching, true);
    assert.deepEqual(calls, ['FIRST']);
    pending.resolve('found');
    await first;
    assert.deepEqual(calls, ['FIRST', 'THIRD']);
    assert.equal(scanner.searching, false);
    scanner.destroy();
});

test('network failures are distinct and retry recovers', async () => {
    let fail = true;
    const { scanner } = component(async () => { if (fail) throw new Error('network'); return 'found'; });
    await scanner.submitBarcode('RETRY');
    assert.match(scanner.requestError, /Periksa koneksi/);
    assert.equal(scanner.searching, false);
    fail = false;
    await scanner.submitBarcode(scanner.lastSubmitted, true);
    assert.equal(scanner.requestError, '');
    scanner.destroy();
});

test('camera becomes active only after start resolves, preserves formats and stops on decode', async () => {
    startDeferred = deferred();
    const { scanner, calls } = component();
    const start = scanner.startScanner();
    await tick();
    assert.equal(scanner.cameraState, 'loading');
    await scanner.startScanner();
    assert.equal(instances.length, 1);
    startDeferred.resolve();
    await start;
    assert.equal(scanner.cameraState, 'active');
    assert.deepEqual(instances[0].camera, { facingMode: 'environment' });
    assert.equal(instances[0].options.formatsToSupport.length, 5);
    await scanner.toggleTorch();
    assert.deepEqual(instances[0].constraints, { advanced: [{ torch: true }] });
    instances[0].decode('CAMERA-CODE');
    instances[0].decode('CAMERA-CODE');
    await waitFor(() => !scanner.searching);
    assert.deepEqual(calls, ['CAMERA-CODE']);
    assert.equal(scanner.cameraState, 'inactive');
    assert.ok(instances[0].stops > 0);
    scanner.destroy();
});

for (const [name, expected] of [['NotAllowedError', /Izin kamera ditolak/], ['NotFoundError', /tidak ditemukan/], ['NotReadableError', /sedang digunakan/]]) {
    test(`camera handles ${name} and leaves USB input usable`, async () => {
        startError = Object.assign(new Error('camera'), { name });
        const { scanner, calls } = component();
        await scanner.startScanner();
        assert.notEqual(scanner.cameraState, 'active');
        assert.match(scanner.cameraMessage, expected);
        await scanner.submitBarcode('USB-AFTER-ERROR');
        assert.deepEqual(calls, ['USB-AFTER-ERROR']);
        scanner.destroy();
    });
}

test('insecure context and library failure have actionable states without blocking USB', async () => {
    const { scanner, calls } = component();
    window.isSecureContext = false;
    await scanner.startScanner();
    assert.match(scanner.cameraMessage, /HTTPS/);
    window.isSecureContext = true;
    window.Html5Qrcode = undefined;
    await scanner.startScanner();
    assert.match(scanner.cameraMessage, /Library kamera gagal dimuat/);
    await scanner.submitBarcode('OFFLINE-USB');
    assert.deepEqual(calls, ['OFFLINE-USB']);
    scanner.destroy();
});

test('stop, navigation and destruction release camera resources, including a late startup', async () => {
    startDeferred = deferred();
    const { scanner } = component();
    const start = scanner.startScanner();
    await tick();
    doc.dispatchEvent(new Event('livewire:navigating'));
    startDeferred.resolve();
    await start;
    assert.equal(scanner.cameraState, 'inactive');
    assert.ok(instances[0].stops > 0);
    assert.ok(instances[0].clears > 0);
    scanner.destroy();
    await scanner.startScanner();
    assert.equal(instances.length, 1);
});

test('camera remains loading until the native video is playable', async () => {
    const playback = deferred();
    const { scanner } = component();
    scanner.$refs.reader.querySelector = () => ({ play: () => playback.promise });
    const start = scanner.startScanner();
    await tick();
    assert.equal(scanner.cameraState, 'loading');
    playback.resolve();
    await start;
    assert.equal(scanner.cameraState, 'active');
    scanner.destroy();
});

test('pagehide stops the camera while allowing reuse after back/forward cache restoration', async () => {
    const { scanner, calls } = component();
    await scanner.startScanner();
    window.dispatchEvent(new Event('pagehide'));
    await waitFor(() => !scanner.stopping);
    assert.equal(scanner.cameraState, 'inactive');
    assert.ok(instances[0].stops > 0);
    await scanner.startScanner();
    assert.equal(scanner.cameraState, 'active');
    await scanner.submitBarcode('AFTER-BACK');
    assert.deepEqual(calls, ['AFTER-BACK']);
    scanner.destroy();
});

test('camera timeout is actionable and a late stream is released before another start is allowed', async () => {
    startDeferred = deferred();
    const { scanner } = component();
    window.setTimeout = (callback, delay) => {
        if (delay === 20000) { queueMicrotask(callback); return 0; }
        return setTimeout(callback, delay);
    };
    await scanner.startScanner();
    assert.equal(scanner.cameraState, 'error');
    assert.match(scanner.cameraMessage, /belum merespons/);
    assert.equal(scanner.cameraStartPending, true);
    await scanner.startScanner();
    assert.equal(instances.length, 1);
    startDeferred.resolve();
    await waitFor(() => !scanner.cameraStartPending);
    assert.ok(instances[0].stops > 0);
    scanner.destroy();
});

test('photo removal waits for the custom modal decision and only resolves once', () => {
    const { scanner, events } = component();
    const decisions = [];
    scanner.requestPhotoRemoval({ resolve: value => decisions.push(value), name: 'Foto barang.png' });
    assert.deepEqual(decisions, []);
    assert.equal(scanner.photoRemovalName, 'Foto barang.png');
    assert.equal(events[0].name, 'open-modal');
    scanner.finishPhotoRemoval(false);
    scanner.finishPhotoRemoval(true);
    assert.deepEqual(decisions, [false]);
    scanner.requestPhotoRemoval({ resolve: value => decisions.push(value), name: 'Foto kedua.png' });
    scanner.finishPhotoRemoval(true);
    assert.deepEqual(decisions, [false, true]);
    scanner.destroy();
});

test('a duplicate photo removal request is rejected and navigation cancels the pending decision', () => {
    const { scanner } = component();
    const decisions = [];
    scanner.requestPhotoRemoval({ resolve: value => decisions.push(['first', value]) });
    scanner.requestPhotoRemoval({ resolve: value => decisions.push(['second', value]) });
    assert.deepEqual(decisions, [['second', false]]);
    doc.dispatchEvent(new Event('livewire:navigating'));
    assert.deepEqual(decisions, [['second', false], ['first', false]]);
    scanner.destroy();
});

test('FilePond removal remains pending until the modal confirms its promise', async () => {
    const { scanner, events } = component();
    let beforeRemoveFile;
    scanner.configurePhotoRemoval({ setOptions(options) { beforeRemoveFile = options.beforeRemoveFile; } });
    const decision = beforeRemoveFile({ filename: 'test-photo.png' });
    assert.equal(events[0].name, 'confirm-scanner-photo-removal');
    scanner.requestPhotoRemoval(events[0].detail);
    scanner.finishPhotoRemoval(true);
    assert.equal(await decision, true);
    scanner.destroy();
});
