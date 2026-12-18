# Redesign Scanner Aset

Struktur implementasi telah dipisahkan berdasarkan tanggung jawab. Lihat [dokumentasi refactor](refactor-clean-code.md) untuk lokasi schema form, service pencarian/penyimpanan, modul JavaScript, dan partial Blade terbaru.

## Hasil implementasi

Halaman Scanner Aset pada panel admin dan inventory menggunakan design token dashboard: navy, golden yellow, surface putih, dan background abu-abu kebiruan. Sidebar global dipakai kembali, dengan Scanner Aset sebagai menu aktif. Tidak ada perubahan desain dashboard atau modul lain dalam pekerjaan ini.

Header navy berisi ikon QR kuning, judul, dan deskripsi. Di bawahnya terdapat tiga kartu panduan dan dua card berproporsi 58:42 pada desktop. Card kiri berisi status kamera, placeholder dashed, preview, tombol aktivasi biru, kontrol kamera/lampu jika didukung perangkat, serta input USB/manual. Card kanan berisi state hasil dan pasangan label/nilai semantik.

Kondisi empty, loading, sukses, tidak ditemukan, barang dihapus, input tidak valid, dan kegagalan pencarian dibedakan. Nilai lama disembunyikan selama pencarian terbaru berlangsung. Semua output nama barang/lokasi di-escape oleh Blade. Nama dan lokasi panjang dapat membungkus.

Fitur existing tetap tersedia: nomor inventaris, nomor seri, PIC, foto melalui viewer bersama, link detail aset, form edit, upload foto, pengambilan foto dari kamera perangkat, dan penyimpanan perubahan. Form **Edit Detail & Foto Fisik** langsung terbuka setelah scan berhasil. Pengguna dengan akses scanner dapat mengedit dan menyimpan sesuai alur existing; link detail mengikuti akses resource view.

Tombol × pada foto upload membuka modal custom Filament melalui hook FilePond `beforeRemoveFile` yang menunggu keputusan pengguna. **Batal**, Esc, dan tombol tutup mempertahankan foto tanpa memanggil proses remove. **Hapus Foto** menghapus foto dari daftar form; database baru berubah saat **Simpan Perubahan**. Tidak ada popup browser. Pengujian FilePond asli membuktikan perilaku tersebut; regression test memastikan foto yang tetap di form tidak terhapus ketika detail lain disimpan. Modal yang belum diputuskan dibatalkan saat navigasi atau pemindaian lain.

## Integrasi dan data

- **Kamera:** tetap menggunakan `html5-qrcode` dari URL existing, dimuat saat aktivasi kamera diperlukan. Format existing dipertahankan: CODE_128, CODE_39, EAN_13, UPC_A, QR_CODE. Kamera belakang diprioritaskan melalui `facingMode: environment`.
- **Status:** kamera baru ditandai aktif setelah SDK dan native video playback benar-benar siap. Kegagalan library, konteks tidak aman/tidak didukung, izin ditolak, perangkat tidak ditemukan, kamera dipakai aplikasi lain, dan timeout memiliki pesan tersendiri. Tidak ada alert atau raw error internal untuk pengguna.
- **Lifecycle:** satu proses start per instance; pembatalan, stop, navigasi Livewire, pagehide, dan destroy menangani cleanup. Stream yang terlambat aktif sesudah pembatalan juga dibersihkan. Penantian native playback memperbaiki race AbortError pada penghentian segera.
- **USB/manual:** input teks dengan Enter, tanpa request per karakter, autofocus paksa, atau ketergantungan pada pemuatan library kamera. Barcode dipertahankan sebagai string, termasuk leading zero dan karakter khusus. Whitespace tepi saja yang dipangkas.
- **Pencarian bersama:** semua sumber memanggil metode Livewire existing `AssetScanner::handleScanResult`. Request diserialisasi; jika kode baru masuk ketika pencarian berlangsung, kode pending terbaru diproses sesudahnya. Kode identik dalam 1,5 detik tidak mengirim request ulang; retry eksplisit tetap tersedia.
- **Sumber data:** query model Asset existing berdasarkan barcode persis, inventory_number persis, atau hasil `InventoryNumberGenerator::normalizeManualInput`. Relasi category, campus, location, pic, dan photos dimuat bersama. Soft deleted dideteksi sebagai barang dihapus, bukan hasil sukses. Cakupan scanner tetap barang individual Asset sebagaimana implementasi sebelumnya; tidak ditambah pencarian stok bulk baru.
- **Authorization:** `asset_scanner.use` diperiksa pada mount, pencarian, dan simpan. Tidak ditambahkan syarat `assets.update` pada alur edit khusus scanner, sesuai perilaku sebelumnya dan koreksi pengguna. Hasil model dan state hasil dikunci melalui Livewire Locked. Tidak ada pembatasan kampus per user yang ditambahkan atau dibypass.
- Tidak ada endpoint API, route, format barcode, schema database, atau dependency package baru. Komunikasi tetap melalui Livewire existing.

## File pekerjaan ini

Dibuat:

- `resources/css/filament/asset-scanner.css`
- `resources/js/asset-scanner.js`
- `tests/Feature/AssetScannerRedesignTest.php`
- `tests/Frontend/asset-scanner.test.mjs`
- `docs/scanner-redesign.md`

Dimodifikasi:

- `app/Filament/Inventory/Pages/AssetScanner.php` — state hasil, error handling, authorization tindakan, eager loading campus, ikon dan heading.
- `resources/views/filament/pages/asset-scanner.blade.php` — layout dan state baru, tetap menggunakan form/viewer existing.
- `resources/css/filament/admin/theme.css` dan `resources/css/filament/inventory/theme.css` — import styling scanner yang hanya berlaku pada halaman scanner.
- `vite.config.js` — entry modul scanner dan preservasi export factory untuk Async Alpine. Factory harus tetap diekspor pada production build agar tidak dihapus tree shaking.
- `package.json` — script `test:scanner` menggunakan test runner bawaan Node, tanpa dependency baru.
- `tests/Feature/DashboardRedesignTest.php` — assertion foto disesuaikan untuk menerima aset foto tim yang sudah ditambahkan pengguna; tampilan/fungsi dashboard tidak diubah.

Perubahan dashboard yang sudah ada di working tree dipertahankan, termasuk posisi artwork banner dan urutan kartu statistik.

## Validasi

- `npm run build`: berhasil, termasuk bundle scanner dengan default export yang dapat diimpor Async Alpine. Peringatan optional package `fontaine` existing tidak menghalangi build.
- Koreksi alur edit: **7 test scanner, 61 assertion lulus**; mencakup form langsung terbuka, penyimpanan oleh pemilik izin scanner tanpa `assets.update`, dan penolakan simpan jika izin scanner dicabut. Build, Pint, dan kompilasi Blade lulus setelah koreksi.
- Laravel Pint `--test` pada PHP yang disentuh: lulus.
- `node --check resources/js/asset-scanner.js`, `php artisan view:cache`, dan `git diff --check`: lulus.
- `php artisan test --compact --filter='AssetScannerRedesignTest|InventoryNumberNormalizeTest|PermissionSystemTest|DashboardRedesignTest'`: **45 test, 217 assertion lulus**.
- `npm run test:scanner`: **14 test lulus**, mencakup deduplikasi, antrean terbaru, string barcode, network failure/retry, kamera error, kesiapan native video, timeout, cleanup stream terlambat, penggunaan ulang setelah back/forward cache, serta keputusan/pembatalan modal penghapusan foto.
- Koreksi modal foto: **8 test scanner, 74 assertion lulus**; browser menguji Batal, Esc, ×, dan Hapus Foto pada FilePond asli tanpa dialog browser. Build, Pint, dan kompilasi Blade lulus.
- Browser Chromium memakai bundle production dan library scanner asli: layout pada **1440, 1280, 1024, 768, 390, 320 px** tanpa horizontal overflow. Header tidak ganda; menu Scanner Aset aktif. Pada **1280 × 640**, konten awal berakhir sekitar y=591 sehingga muat dalam viewport.
- Kamera virtual: start, stop, start ulang, penghentian saat navigasi, dan simulasi permission denied lulus. Track media terverifikasi berakhir setelah stop/navigasi.
- Engine asli berhasil membaca barcode CODE_128 `0000123/A-#` dari video fixture kamera virtual, meneruskan string persis satu kali ke lookup, lalu menghentikan stream. Data fixture hanya untuk pengujian dan tidak dimasukkan ke source produksi/database operasional.
- Browser membuktikan mengetik tidak mengirim request per karakter, Enter mengirim satu lookup, dan network failure menampilkan state error. Pengujian Livewire/HTTP dengan database testing memvalidasi pencarian sukses/tidak ditemukan/deleted, izin, kedua panel, dan alur simpan existing.
- Screenshot, video fixture, salinan library untuk pengujian, serta hasil pengukuran lokal tersimpan di `storage/app/scanner-qa/` dan diabaikan Git. Fixture HTML menggunakan database testing; jaringan eksternal font/avatar dinonaktifkan saat capture.
- Tidak ada script type checking terpisah atau lint JavaScript terkonfigurasi sebelumnya; sintaks JavaScript, build, lint PHP, serta test terkait dijalankan. Suite lain di luar cakupan terkait tidak dijalankan.

## Pengujian perangkat nyata yang masih diperlukan

Environment ini tidak menyediakan kamera fisik atau USB scanner. Validasi akhir pada perangkat pengguna masih diperlukan untuk kualitas fokus/pencahayaan, pemindaian label cetak berbagai format, perilaku izin Safari/Android, lampu kamera perangkat yang mendukungnya, USB keyboard wedge beserta suffix Enter, dan pengambilan foto langsung dari kamera ponsel. Alur dan integrasi upload existing dipertahankan; upload nyata ke storage produksi tidak dijalankan.

Kamera membutuhkan HTTPS/localhost serta akses ke CDN scanner existing. Jika library gagal diakses, input USB/manual tetap tersedia.

Tidak dilakukan commit, push, merge, atau deployment.
