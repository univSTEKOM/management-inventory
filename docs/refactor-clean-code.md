# Refactor dashboard dan Scanner Aset

Scope refactor adalah kode dashboard dan scanner yang baru dikerjakan. Perubahan lokal lain dipertahankan. Tidak ada penambahan dependency, route, permission baru, atau perubahan schema.

## Pembagian tanggung jawab

| Bagian | Tanggung jawab |
| --- | --- |
| `app/Filament/Inventory/Pages/AssetScanner.php` | Otorisasi scanner, koordinasi aksi Livewire, state hasil, dan notifikasi |
| `app/Filament/Inventory/Forms/AssetScannerForm.php` | Schema form dan pemetaan data aset ke form; pilihan kondisi didefinisikan sekali |
| `app/Services/AssetScanner/AssetLookup.php` | Pencarian barcode/nomor inventaris dengan normalisasi existing dan eager loading |
| `app/Services/AssetScanner/AssetDetailsUpdater.php` | Penyimpanan detail beserta sinkronisasi foto dalam satu transaksi |
| `resources/js/asset-scanner.js` | Komposisi komponen Alpine dan lifecycle halaman |
| `resources/js/scanner/camera-library.js` | Pemuatan SDK dan pelepasan resource video |
| `resources/js/scanner/camera.js` | State, aktivasi, pembatalan, timeout, dan kontrol kamera |
| `resources/js/scanner/barcode-lookup.js` | Input barcode, deduplikasi, antrean pencarian, dan error request |
| `resources/js/scanner/photos.js` | Integrasi FilePond, pengambilan foto, dan keputusan modal hapus foto |
| `app/Services/DashboardInventorySummary.php` | Agregasi data dashboard existing, tanpa perhitungan layout grafik |
| `app/Filament/Support/Presenters/InventoryOverviewPresenter.php` | Data presentasi: urutan kartu, URL filter, label grafik, tinggi batang, persentase, dan offset donut |
| `resources/views/filament/pages/asset-scanner/*.blade.php` | Partial terpisah untuk panel scan, hasil, form edit, dan modal foto |
| `resources/views/components/dashboard/{location-access,location-chart,composition-chart}.blade.php` | Komponen tampilan dashboard dengan data yang telah disiapkan presenter |

Page scanner tidak lagi membangun field form, menjalankan query pencarian, atau menyinkronkan foto secara langsung. View dashboard tidak lagi membuat URL filter atau menghitung persentase dan geometri grafik. JavaScript yang menghubungkan FilePond ke modal dipindahkan dari string PHP ke modul foto; PHP hanya mendeklarasikan pemanggilan konfigurasinya.

Konfigurasi disk, direktori, batas foto, dan tipe MIME menggunakan konstanta `ItemPhotoService` existing. Proses update massal dari service tersebut tidak dipakai untuk scanner karena memiliki aturan izin berbeda; alur scanner tetap mengikuti `asset_scanner.use` sesuai koreksi pengguna.

## Perilaku yang dipertahankan

- Edit informasi langsung terbuka setelah scan berhasil dan tetap dapat disimpan oleh pemilik izin scanner, tanpa syarat tambahan `assets.update`.
- Foto tidak dihapus sebelum keputusan modal custom. Batal, Esc, dan × mempertahankan foto; Hapus Foto hanya mengubah daftar form sampai Simpan Perubahan.
- Penghapusan foto tetap melalui model sehingga observer audit dan perlindungan file bersama tetap berjalan.
- Detail dan foto disimpan secara atomik. Jika sinkronisasi foto gagal, perubahan metadata dan penghapusan record foto ikut di-rollback.
- Query barcode, normalisasi nomor inventaris, leading zero, format kamera, penanganan deleted/error, deduplikasi, cleanup stream, dan penggunaan ulang setelah back/forward cache tetap sama.
- Urutan kartu dashboard tetap Semua Barang → Total Aset → Total Inventaris → Total Barang Habis Pakai. Foto tim, posisi artwork, token warna, dan layout responsif dipertahankan.
- Route, event modal, nama aksi Livewire, serta state publik scanner tetap kompatibel dengan implementasi sebelumnya.

## Validasi

- Regression suite terkait: 53 test PHP / 278 assertion lulus.
- Test tambahan presenter dan rollback transaksi: 3 test / 14 assertion lulus. Total 56 test PHP terkait / 292 assertion.
- `npm run test:scanner`: 15 test JavaScript lulus, termasuk kontrak Promise FilePond dengan keputusan modal.
- Laravel Pint, sintaks JavaScript, kompilasi Blade, dan `git diff --check` lulus.
- Build produksi berhasil dan tetap mengekspor factory Async Alpine scanner.
- Browser scanner: enam lebar viewport tanpa overflow; pemindaian CODE_128 dengan SDK asli dan video kamera virtual, izin ditolak, Enter USB/manual, error request, serta penghentian stream tetap lulus.
- Browser modal/FilePond asli: Batal, Esc, dan × tidak menghapus foto; Hapus Foto memanggil remove sekali tanpa dialog browser.
- Browser dashboard: grid responsif, drawer mobile, collapse desktop, serta warna sidebar/menu aktif tetap lulus.

Pengujian browser memakai fixture database testing dan kamera virtual. Verifikasi hardware kamera/USB serta upload nyata ke storage produksi tetap memerlukan perangkat pengguna. Tidak ada commit, push, merge, atau deployment.
