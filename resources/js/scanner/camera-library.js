let libraryPromise;
const LIBRARY_LOAD_TIMEOUT = 15000;

export function loadScannerLibrary() {
    if (window.Html5Qrcode) return Promise.resolve();
    if (libraryPromise) return libraryPromise;

    libraryPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        const timer = window.setTimeout(() => fail(), LIBRARY_LOAD_TIMEOUT);
        const fail = () => {
            window.clearTimeout(timer);
            script.remove();
            libraryPromise = null;
            reject(new Error('scanner-library'));
        };
        script.src = 'https://unpkg.com/html5-qrcode';
        script.onload = () => {
            window.clearTimeout(timer);
            if (window.Html5Qrcode) {
                resolve();
            } else {
                fail();
            }
        };
        script.onerror = fail;
        document.head.appendChild(script);
    });

    return libraryPromise;
}

export async function releaseScanner(scanner, reader) {
    if (!scanner) return;
    const video = reader?.querySelector?.('video');
    if (video && !video.paused && video.readyState >= 2) {
        // The SDK resolves start at "playing", before native play promises settle.
        // Join that playback promise before removing the video during a quick stop.
        await video.play().catch(() => {});
    }
    try {
        await scanner.stop();
    } catch {
        // The SDK can already be stopped or still waiting for camera permission.
    }

    try {
        scanner.clear();
    } catch {
        // A pending start is cleaned up when it resolves.
    }
}
