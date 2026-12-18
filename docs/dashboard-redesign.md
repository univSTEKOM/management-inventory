# Redesign Dasbor Asset Haiboss

Perhitungan presentasi grafik dan URL kini berada di presenter tersendiri; view dipecah menjadi komponen lokasi dan grafik. Lihat [dokumentasi refactor](refactor-clean-code.md) untuk struktur terbaru.

Dashboard admin dan inventory menggunakan welcome banner navy, aksen lingkaran kuning, empat kartu statistik, akses cabang, grafik batang, dan donut. Sidebar menggunakan navy dengan menu aktif kuning dan lebar terbuka 272 px. Logo, font Outfit, autentikasi, permission, notifikasi, profil, drawer, dan collapse existing dipertahankan. Styling konten baru hanya berlaku pada dashboard.

## Komponen dan kompatibilitas

- `InventoryDashboard` menggantikan halaman Dashboard bawaan pada kedua panel; URL `/admin`, `/inventory`, dan nama route `filament.{panel}.pages.dashboard` tetap sama.
- `InventoryOverview` adalah widget Livewire lazy dengan skeleton, empty state, error state, dan retry. Data dihitung kembali di server; tidak disimpan sebagai state publik Livewire.
- Blade `dashboard.welcome-banner` dan `dashboard.stat-card` merupakan komponen reusable. Ikon menggunakan Heroicons Filament existing.
- Grafik menggunakan HTML/CSS dan SVG, tanpa dependency baru. Grafik batang memiliki nilai, label, tooltip saat hover/fokus, dan scroll internal untuk banyak cabang. Donut menyertakan legenda nilai dan persentase.
- Welcome lama dan grafik per gedung lama digantikan. Statistik operasional, akses cepat lama, status aset, serta mutasi terbaru tetap mengikuti registrasi dan permission existing masing-masing panel.
- Label metrik lama `Asset::count()` diperjelas menjadi **Unit Barang Terdaftar**, termasuk antrean masuk. Rumusnya tetap sama; metrik ini berbeda dari jumlah unit katalog.

## Sumber data dan definisi

`DashboardInventorySummary` memakai `UnifiedItemResource::getEloquentQuery()` dan satu query agregasi per kampus/klasifikasi untuk seluruh statistik dan grafik baru. Query tambahan mengambil daftar kampus, tanpa query per kartu lokasi.

| Elemen | Sumber / definisi |
| --- | --- |
| Nama, email, role | User sesi autentikasi dan relasi `roles` existing |
| Semua Barang | `SUM(quantity)` katalog UnifiedItem |
| Barang Habis Pakai | `SUM(quantity)` untuk slug `barang-habis-pakai`, mencakup BHP individual dan stok bulk |
| Inventaris | `SUM(quantity)` untuk slug `inventaris` |
| Aset | `SUM(quantity)` untuk slug `aset` |
| Lokasi / Cabang | Model `Campus` aktif; dalam hierarki existing, Campus adalah cabang/gedung dan Location adalah ruangan |
| Grafik per lokasi | Total quantity per campus_id, urutan menurun; barang tanpa kampus tetap masuk sebagai Tanpa lokasi |
| Donut | Klasifikasi saling terpisah dari agregasi yang sama; klasifikasi lain ditampilkan terpisah jika ada |

UnifiedItem menghitung setiap record barang individual sebagai satu unit dan inventory_balances sesuai quantity. Scope existing mengecualikan aset soft deleted serta status `baru_dilaporkan` dan `menunggu_pengecekan`. Angka menggunakan pemisah Indonesia. Tidak ada angka contoh yang dimasukkan ke implementasi produksi.

Widget membutuhkan `dashboard.view`. Akses data katalog/cabang membutuhkan `assets.view` melalui `UnifiedItemResource::canAccess()`. Empat kartu dan donut juga membutuhkan `dashboard.widget.total_assets`. Scanner memakai `AssetScanner::canAccess()` / `asset_scanner.use`. Authorization existing bersifat permission per resource; tidak ditemukan pembatasan kampus per pengguna. Query katalog existing digunakan kembali agar mengikuti scope resource tersebut.

## Routing dan API

- Tidak ada perubahan endpoint API, kontrak API, schema, atau migrasi database.
- Link cabang memakai URL daftar Semua Barang dengan `filters[campus_location][campus_id]`; filter ruangan existing tetap berfungsi.
- Kartu kategori menuju daftar yang sama dengan `filters[classification_slug][value]`. SelectFilter klasifikasi ditambahkan secara minimal agar semua kategori, termasuk BHP individual, memiliki cakupan yang sama dengan statistik.
- Link scanner memakai route panel aktif existing.

## Daftar file

Dibuat:

- `app/Filament/Support/Pages/InventoryDashboard.php`
- `app/Filament/Support/Widgets/InventoryOverview.php`
- `app/Services/DashboardInventorySummary.php`
- `resources/css/filament/dashboard.css`
- `resources/views/components/dashboard/welcome-banner.blade.php`
- `resources/views/components/dashboard/stat-card.blade.php`
- `resources/views/filament/widgets/inventory-overview.blade.php`
- `resources/views/filament/widgets/inventory-overview-skeleton.blade.php`
- `tests/Feature/DashboardRedesignTest.php`
- `docs/dashboard-redesign.md`

Dimodifikasi:

- `app/Providers/Filament/AdminPanelProvider.php`
- `app/Providers/Filament/InventoryPanelProvider.php`
- `app/Filament/Inventory/Resources/UnifiedItemResource.php`
- `app/Filament/Widgets/DashboardStatsOverview.php`
- `app/Filament/Inventory/Widgets/DashboardStatsOverview.php`
- `resources/css/filament/admin/theme.css`
- `resources/css/filament/inventory/theme.css`

## Validasi

- `npm run build`: berhasil. Peringatan existing font tooling: package optional `fontaine` belum terpasang; tidak menghalangi build.
- Laravel Pint `--test` pada seluruh PHP yang berubah: lulus.
- `php artisan view:cache`, pemeriksaan sintaks PHP, dan `git diff --check`: lulus.
- `DashboardRedesignTest` + `ItemRecapitulationTest`: **12 test, 100 assertion lulus**.
- `PermissionSystemTest`: **16 test, 85 assertion lulus**.
- Pengujian mencakup quantity, klasifikasi, BHP individual, stok bulk, pengecualian antrean/deleted, perubahan stok, filter seluruh kartu dan cabang, scanner, kedua route dashboard, role, permission, skeleton, empty, error, retry, serta pemeliharaan widget lama.
- Browser Chromium pada lebar **1440, 1024, 768, 390, 320 px**: tidak ada horizontal overflow halaman. Sidebar navy, menu aktif kuning, grid responsif, collapse desktop, dan drawer mobile terverifikasi.
- Screenshot dan hasil pengukuran lokal berada di `storage/app/dashboard-qa/` (diabaikan Git). Browser menggunakan HTML hasil rendering aplikasi dengan fixture database testing, bukan data operasional. Integrasi interaktif server diuji lewat Livewire/HTTP test; pemeriksaan browser ini berfokus pada layout, collapse, dan drawer.
- Project tidak menyediakan script lint JavaScript atau pemeriksaan tipe terpisah. Tidak ada penambahan dependency untuk itu. Seluruh suite aplikasi di luar scope terkait tidak dijalankan.

## Aset yang masih diperlukan

Foto tim resmi enam orang dengan background transparan belum tersedia. Banner sementara menampilkan lingkaran kuning. Tambahkan file resmi ke `public/images/dashboard-team.png` untuk menampilkannya otomatis; tidak ada image tag jika file belum ada. Font eksternal dan avatar existing membutuhkan jaringan; pengambilan aset eksternal dinonaktifkan saat capture browser lokal.

Tidak dilakukan commit, push, merge, atau deployment.
