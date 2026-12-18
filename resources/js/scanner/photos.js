const PHOTO_REMOVAL_MODAL = 'scanner-photo-removal';

export function createPhotoControls(lifecycle) {
    let pendingPhotoRemoval = null;

    return {
        photoError: '',
        photoRemovalName: '',

        configurePhotoRemoval(pond) {
            pond.setOptions({
                beforeRemoveFile: file => new Promise(resolve => {
                    this.$dispatch('confirm-scanner-photo-removal', { resolve, name: file.filename });
                }),
            });
        },

        requestPhotoRemoval({ resolve, name }) {
            if (lifecycle.disposed || pendingPhotoRemoval) {
                resolve(false);
                return;
            }
            pendingPhotoRemoval = resolve;
            this.photoRemovalName = name || 'Foto barang';
            this.$dispatch('open-modal', { id: PHOTO_REMOVAL_MODAL });
        },

        finishPhotoRemoval(confirmed = false) {
            if (!pendingPhotoRemoval) return;
            const resolve = pendingPhotoRemoval;
            pendingPhotoRemoval = null;
            resolve(confirmed);
            this.$dispatch('close-modal', { id: PHOTO_REMOVAL_MODAL });
        },

        capturePhotos(event) {
            const input = event.target;
            if (!input.files?.length) return;
            const pondElement = this.$root.querySelector('.fi-fo-file-upload .filepond--root');
            const pond = pondElement && window.FilePond?.find(pondElement);
            if (!pond) {
                this.photoError = 'Komponen upload belum siap. Coba lagi atau gunakan tombol upload foto.';
                input.value = '';
                return;
            }
            this.photoError = '';
            for (const file of input.files) void pond.addFile(file).catch(() => {
                this.photoError = 'Foto gagal ditambahkan. Periksa format, ukuran, dan jumlah foto.';
            });
            input.value = '';
        },
    };
}
