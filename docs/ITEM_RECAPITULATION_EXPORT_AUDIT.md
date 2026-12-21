# Audit awal export rekapitulasi ruangan

Audit ini belum lengkap dan implementasi belum dilakukan. Temuan pemetaan kondisi di bawah memerlukan keputusan stakeholder.

- Branch aktif `development`; `docs/references/` tidak terlacak dan merupakan data existing yang tidak diubah.
- PHP ^8.3, Laravel ^13.8, Filament 5.7.3; dependency meliputi OpenSpout dan PhpSpreadsheet.
- `ItemRecapitulation::exportRoomInventory()` memeriksa izin `reports.rekapitulasi.view` dan `reports.export`, memvalidasi hubungan campus-room melalui `locations()`, lalu stream XLSX melalui `RoomInventoryXlsx`.
- `RoomInventorySummary` menggunakan aset eligible dengan quantity 1 dan saldo `inventory_balances` dengan quantity tersimpan; query dibatasi campus dan location, tanpa join riwayat yang mengalikan jumlah. Export tidak menerapkan search/type halaman dan tidak terbatas pada pagination halaman.
- Ringkasan existing mengelompokkan nama dan merek, bukan identitas barang atau satuan; satuan/kategori berbeda ditandai, tetapi tetap digabungkan. Perubahan grouping perlu pengujian rekonsiliasi.
- Export existing mempertahankan seluruh kondisi sebagai kolom dinamis, catatan lengkap pada sheet tersendiri, dan membaca data dalam transaksi. Sel teks ditulis sebagai StringCell.
- **Diselesaikan:** stakeholder menetapkan lima kolom: `good`, `minor_damage`, `major_damage`, `unchecked`, serta Tidak Teridentifikasi untuk null, kosong, dan nilai lain. Total menjumlahkan kelimanya; data sumber tidak diubah dan kondisi tidak dikenal tidak menghalangi export.
- **Diselesaikan oleh stakeholder (Kak Qory):** gabungkan aset dan stok apabila ruangan, kategori, nama, satuan dan merek sama; jenis sumber bukan pembeda. Aset tetap dihitung satu per unit dan stok berdasarkan quantity aktual. Nama sama dengan kategori atau satuan berbeda tetap terpisah.
- Referensi dibaca langsung; rincian cell, style, merge, gambar dan page setup ada di spesifikasi referensi. Visual print preview dan pengujian belum dilakukan.

## Gap awal

| Komponen | Existing | Target | Prioritas |
|---|---|---|---|
| Endpoint, filter dan izin | Livewire, validasi relasi dan dua permission | Pertahankan | Tinggi |
| Sumber dan jumlah | Aset satu per baris; saldo memakai quantity | Pertahankan cakupan dan rekonsiliasi | Tinggi |
| Kelompok dan satuan | Nama dan merek; campuran satuan hanya diperingatkan | Kelompokkan berdasarkan lokasi, kategori, nama, satuan dan merek | Tinggi |
| Kondisi | Kolom dinamis termasuk kondisi asli tidak dikenal | Lima kolom tetap; seluruh jumlah dipertahankan | Tinggi |
| Kop, judul dan metadata | Tiga baris teks | Kop, logo dan metadata sesuai referensi | Sedang |
| Tabel, total, catatan, tanda tangan | Satu baris header dan total numerik; catatan pada sheet terpisah | Header dua tingkat, formula, catatan dan tanda tangan dinamis | Tinggi |
| Styling dan cetak | OpenSpout, format ringkas | Referensi A4 portrait dengan dua kolom tambahan | Sedang |
| Nama file dan kosong | ID ruangan/tanggal; header dan total kosong | Aman dan valid, dokumen tetap tersedia | Sedang |
| Performa | Query batch dan streaming dalam transaksi | Hindari N+1 dan ukur dampak workbook yang lebih kompleks | Tinggi |

File referensi memuat gambar logo STEKOM pada B1 (99 × 100 px); `public/logo.png` merupakan logo aplikasi dengan bingkai tambahan dan berbeda dari gambar referensi. Memakai gambar asli referensi dapat menjaga kesesuaian identitas tanpa mengambil aset eksternal.

```mermaid
flowchart LR
 UI[Filament: campus dan room] --> A[Livewire exportRoomInventory]
 A --> P[Validasi izin dan relasi lokasi]
 P --> X[RoomInventoryXlsx]
 X --> S[RoomInventorySummary]
 S --> D[(Aset eligible dan saldo inventaris)]
 X --> O[Streaming XLSX dan audit log]
```
