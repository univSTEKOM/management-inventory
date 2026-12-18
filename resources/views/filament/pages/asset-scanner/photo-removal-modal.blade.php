<x-filament::modal id="scanner-photo-removal" width="md" icon="heroicon-o-trash" icon-color="warning"
    heading="Hapus foto ini?" class="ha-photo-remove-modal">
    <p class="ha-photo-remove-name" x-text="photoRemovalName"></p>
    <p class="ha-photo-remove-description">Foto akan dihapus dari daftar. Penghapusan baru tersimpan setelah Anda menekan <strong>Simpan Perubahan</strong>.</p>
    <x-slot name="footer">
        <div class="ha-photo-remove-actions">
            <x-filament::button color="gray" @click="finishPhotoRemoval(false)">Batal</x-filament::button>
            <x-filament::button color="danger" icon="heroicon-o-trash" @click="finishPhotoRemoval(true)">Hapus Foto</x-filament::button>
        </div>
    </x-slot>
</x-filament::modal>
