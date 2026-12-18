import { cameraLabel, createCameraControls } from './scanner/camera.js';
import { createBarcodeLookup } from './scanner/barcode-lookup.js';
import { createPhotoControls } from './scanner/photos.js';

export default function assetScanner(wire) {
    const lifecycle = { disposed: false };
    let teardown;
    let pageHide;

    return {
        ...createCameraControls(lifecycle, function (barcode) {
            void this.submitBarcode(barcode);
        }),
        ...createBarcodeLookup(wire, lifecycle, async function () {
            this.finishPhotoRemoval(false);
            this.photoError = '';
            await this.stopScanner();
        }),
        ...createPhotoControls(lifecycle),

        get cameraLabel() {
            return cameraLabel(this.cameraState);
        },

        init() {
            pageHide = () => {
                this.finishPhotoRemoval(false);
                void this.stopScanner();
            };
            teardown = () => {
                lifecycle.disposed = true;
                pageHide();
            };

            document.addEventListener('livewire:navigating', teardown);
            window.addEventListener('pagehide', pageHide);
        },

        destroy() {
            document.removeEventListener('livewire:navigating', teardown);
            window.removeEventListener('pagehide', pageHide);
            teardown?.();
        },
    };
}
