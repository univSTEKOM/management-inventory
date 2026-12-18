const DUPLICATE_SCAN_WINDOW = 1500;

export function createBarcodeLookup(wire, lifecycle, beforeLookup) {
    return {
        barcode: '',
        searching: false,
        requestError: '',
        queuedBarcode: null,
        lastSubmitted: '',
        lastSubmittedAt: 0,

        async submitBarcode(raw = this.barcode, force = false) {
            const code = String(raw ?? '').trim();
            if (!code || lifecycle.disposed) return;
            if (this.searching) {
                if (code !== this.lastSubmitted) this.queuedBarcode = code;
                return;
            }
            if (!force && code === this.lastSubmitted && Date.now() - this.lastSubmittedAt < DUPLICATE_SCAN_WINDOW) return;

            this.searching = true;
            this.requestError = '';
            this.queuedBarcode = code;
            await beforeLookup.call(this);
            // Serialize lookups and keep results hidden until the newest queued barcode is resolved.
            // USB Enter and camera decoding share the exact same server-side lookup.
            while (this.queuedBarcode !== null && !lifecycle.disposed) {
                const next = this.queuedBarcode;
                this.queuedBarcode = null;
                this.lastSubmitted = next;
                this.lastSubmittedAt = Date.now();
                this.requestError = '';
                if (this.barcode.trim() === next) this.barcode = '';
                try {
                    await wire.handleScanResult(next);
                } catch {
                    this.requestError = 'Data aset belum dapat dimuat. Periksa koneksi lalu coba lagi.';
                }
            }
            this.searching = false;
        },
    };
}
