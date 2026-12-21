# Rencana implementasi sementara

Stakeholder (Kak Qory) mengonfirmasi penggabungan aset individual dan stok berdasarkan ruangan, kategori, nama, satuan dan merek. Jenis sumber bukan pembeda; masing-masing sumber tetap dihitung dengan aturan existing.

## Arsitektur dan pemetaan

Pertahankan otorisasi dan validasi lokasi pada `ItemRecapitulation`; siapkan data berdasarkan lokasi dalam `RoomInventorySummary`, dan bentuk dokumen dalam `RoomInventoryXlsx`. Aset eligible mewakili satu unit; `inventory_balances.quantity` adalah jumlah stok. Metadata gedung berasal dari `campuses.name`, ruangan dari `locations.name`, waktu dari waktu export aplikasi. Nama dan merek berasal dari `assets` atau `inventory_balances`; unit stok fallback ke unit purchase item terbaru yang tidak dihapus. Catatan dari `notes` masing-masing sumber. Merek kosong ditampilkan sebagai placeholder dan teks dari sumber harus disimpan sebagai string eksplisit.

Kondisi `good`, `minor_damage`, `major_damage`, dan `unchecked` dipetakan persis ke empat kolom; semua nilai lainnya masuk Tidak Teridentifikasi dan diberi catatan pemeriksaan. Jumlah baris menjumlahkan lima kolom dan grand total memakai formula SUM dinamis. Nilai asli database tidak dimodifikasi.

## Pendekatan workbook

OpenSpout existing unggul untuk streaming, namun dokumentasi referensi membutuhkan gambar, formula, print setup dan merge dinamis. PhpSpreadsheet sudah tersedia dan mendukung operasi tersebut, tetapi memuat workbook dalam memori. Template meningkatkan fidelity gambar dan styling namun penambahan baris, merge dan penghapusan data contoh perlu perhatian khusus. Pembentukan programatik memudahkan baris dinamis dan pengujian tanpa risiko data contoh; styling harus direkonstruksi dari spesifikasi. Pilihan sementara: programatik dengan PhpSpreadsheet dan logo yang diekstrak dari referensi, setelah menguji dampak memori dan memastikan tidak ada data contoh. Alternatif streaming tetap perlu dievaluasi bila volume data membuat memori tidak layak.

## Langkah dan pengujian

1. Kelompokkan menurut identitas yang dikonfirmasi; pisahkan satuan dan kategori dan jangan melakukan merge nama lintas identitas.
2. Siapkan agregasi dan preserve catatan lengkap tanpa join yang mengalikan kuantitas.
3. Bentuk header dua tingkat dengan lima kondisi, baris dinamis, formula total, catatan, tanda tangan dan pengaturan A4; teks yang menyerupai formula tetap string.
4. Uji seluruh kondisi dan null, kuantitas stok, lokasi, satuan, otorisasi, empty, long text, formula, file nyata, volume besar dan regresi halaman.
5. Buka hasil memakai pembaca XLSX; bandingkan struktur referensi dan output serta lakukan visual/print preview bila tersedia. Laporkan batasan yang tidak terverifikasi.

File aplikasi yang kemungkinan berubah: `app/Services/RoomInventorySummary.php`, `app/Services/RoomInventoryXlsx.php`, dan `tests/Feature/RoomInventoryExportTest.php`. Tidak diperlukan migrasi atau perubahan modul lain. Kriteria penerimaan mengikuti daftar pada permintaan stakeholder; hasil belum diverifikasi.
