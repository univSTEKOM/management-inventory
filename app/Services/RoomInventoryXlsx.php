<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\Location;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class RoomInventoryXlsx
{
    public const HEADER_ROW = 13;

    public function __construct(private RoomInventorySummary $summary) {}

    public function write(string $path, Campus $campus, Location $room, DateTimeInterface $exportedAt): int
    {
        return DB::transaction(fn () => $this->writeWorkbook($path, $campus, $room, $exportedAt));
    }

    private function writeWorkbook(string $path, Campus $campus, Location $room, DateTimeInterface $exportedAt): int
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Inventaris Ruangan');
        $book->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        foreach (['A'=>3, 'B'=>5, 'C'=>23, 'D'=>25, 'E'=>9, 'F'=>10, 'G'=>10, 'H'=>10, 'I'=>13, 'J'=>10, 'K'=>10, 'L'=>28] as $column => $width) {
            $sheet->getColumnDimension($column)->setWidth($width);
        }
        foreach (['B1:L1', 'B2:L2', 'B3:L3', 'B7:L7', 'B8:L8', 'B10:C10', 'D10:F10', 'G10:I10', 'J10:L10', 'B11:C11', 'D11:F11', 'G11:I11', 'J11:L11', 'B13:B14', 'C13:C14', 'D13:D14', 'E13:I13', 'J13:J14', 'K13:K14', 'L13:L14'] as $range) {
            $sheet->mergeCells($range);
        }
        $date = \Carbon\Carbon::instance(\DateTime::createFromInterface($exportedAt))->locale('id')->translatedFormat('j F Y');
        foreach ([
            'B1'=>'UNIVERSITAS SAINS DAN TEKNOLOGI KOMPUTER (STEKOM)',
            'B2'=>'Jl. Siliwangi No. 359, Krapyak, Kec. Semarang Barat, Kota Semarang, Jawa Tengah 50246',
            'B3'=>'PMB : 0-8888-9999-10     Gmail : info@stekom.ac.id',
            'B7'=>'DAFTAR INVENTARIS BARANG', 'B8'=>'(REGISTER ASET TINGKAT RUANGAN)',
            'B10'=>'Gedung', 'D10'=>$campus->name, 'G10'=>'Keadaan per Tanggal', 'J10'=>$date,
            'B11'=>'Ruangan', 'D11'=>$room->name, 'G11'=>'Keterangan', 'J11'=>'-',
            'B13'=>'No', 'C13'=>'Nama Barang', 'D13'=>'Merek / Tipe', 'E13'=>'KONDISI',
            'E14'=>'Baik', 'F14'=>'Rusak Ringan', 'G14'=>'Rusak Berat', 'H14'=>'Belum Dicek',
            'I14'=>'Tidak Teridentifikasi', 'J13'=>'Jumlah', 'K13'=>'Satuan', 'L13'=>'Keterangan',
        ] as $cell => $value) {
            $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
        }
        $sheet->getStyle('B1:L9')->getFill()->setFillType('solid')->getStartColor()->setRGB('FFFDF2');
        $sheet->getStyle('B12:L12')->getFill()->setFillType('solid')->getStartColor()->setRGB('FFFDF2');
        $sheet->getStyle('B4:L4')->getFill()->setFillType('solid')->getStartColor()->setRGB('E3101C');
        $sheet->getStyle('B5:L5')->getFill()->setFillType('solid')->getStartColor()->setRGB('FFD500');
        $sheet->getStyle('B1:L8')->getAlignment()->setHorizontal('center')->setVertical('center')->setWrapText(true);
        $sheet->getStyle('B1')->getAlignment()->setVertical('bottom');
        $sheet->getStyle('B2:B3')->getAlignment()->setVertical('top');
        $sheet->getStyle('B8')->getAlignment()->setVertical('bottom');
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB('1B1B7A');
        $sheet->getStyle('B2')->getFont()->setBold(true)->setSize(9)->getColor()->setRGB('111111');
        $sheet->getStyle('B3')->getFont()->setSize(8)->getColor()->setRGB('111111');
        $sheet->getStyle('B7')->getFont()->setBold(true)->setSize(14)->getColor()->setRGB('1B1B7A');
        $sheet->getStyle('B8')->getFont()->setBold(true)->setSize(10)->getColor()->setRGB('E3101C');
        foreach (['B10:C10', 'G10:I10', 'B11:C11', 'G11:I11'] as $metaLabel) {
            $sheet->getStyle($metaLabel)->applyFromArray([
                'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '1B1B7A']],
                'alignment' => ['horizontal' => 'left', 'vertical' => 'center'],
            ]);
        }
        foreach (['D10:F10', 'J10:L10', 'D11:F11', 'J11:L11'] as $metaValue) {
            $sheet->getStyle($metaValue)->applyFromArray([
                'font' => ['size' => 12, 'color' => ['rgb' => '111111']],
                'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFFFFF']],
                'alignment' => ['horizontal' => 'left', 'vertical' => 'center'],
            ]);
        }
        $sheet->getStyle('B10:L11')->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('9AA0C8');
        $sheet->getRowDimension(1)->setRowHeight(46.5);
        $sheet->getRowDimension(2)->setRowHeight(15.5);
        $sheet->getRowDimension(3)->setRowHeight(12);
        $sheet->getRowDimension(4)->setRowHeight(6.5);
        $sheet->getRowDimension(5)->setRowHeight(3);
        $sheet->getRowDimension(7)->setRowHeight(18);
        foreach ([10, 11, 12, 13] as $r) {
            $sheet->getRowDimension($r)->setRowHeight(15.5);
        }
        $sheet->getRowDimension(14)->setRowHeight(34);
        $logo = new Drawing;
        $logo->setPath(resource_path('images/stekom-reference.png'));
        $logo->setCoordinates('B1')->setWidthAndHeight(99, 100)->setOffsetX(28)->setOffsetY(3);
        $logo->setWorksheet($sheet);
        $sheet->getStyle('B13:L14')->applyFromArray([
            'font'=>['bold'=>true, 'size'=>12, 'color'=>['rgb'=>'FFFFFF']],
            'fill'=>['fillType'=>'solid', 'startColor'=>['rgb'=>'1B1B7A']],
            'alignment'=>['horizontal'=>'center', 'vertical'=>'center', 'wrapText'=>true],
        ]);
        $sheet->getStyle('E14')->getFill()->setFillType('solid')->getStartColor()->setRGB('1F7A3A');
        $sheet->getStyle('F14')->getFill()->setFillType('solid')->getStartColor()->setRGB('E3101C');
        $sheet->getStyle('G14')->getFill()->setFillType('solid')->getStartColor()->setRGB('7A0A12');
        $sheet->getStyle('H14')->getFill()->setFillType('solid')->getStartColor()->setRGB('FFD500');
        $sheet->getStyle('H14')->getFont()->getColor()->setRGB('1B1B7A');
        $sheet->getStyle('I14')->getFill()->setFillType('solid')->getStartColor()->setRGB('6B21A8');
        $sheet->getStyle('I14')->getFont()->setSize(10);

        $row = 15;
        $previous = null;
        $groupStart = 15;
        $count = 0;
        foreach ($this->summary->rows($campus->id, $room->id) as $item) {
            if ($row >= 1048570) {
                throw new \OverflowException('Jumlah baris ringkasan melebihi batas Excel.');
            }
            $same = $previous === $item['name_group'];
            if (! $same) {
                if ($row - $groupStart > 1) {
                    $sheet->mergeCells('C'.$groupStart.':C'.($row - 1));
                }
                $groupStart = $row;
                $previous = $item['name_group'];
            }
            $amounts = array_fill_keys(['good', 'minor_damage', 'major_damage', 'unchecked', 'unidentified'], 0);
            foreach ($item['conditions'] as $key => $quantity) {
                $bucket = in_array($key, ['good', 'minor_damage', 'major_damage', 'unchecked'], true) ? $key : 'unidentified';
                $amounts[$bucket] += $quantity;
            }
            $sheet->setCellValue('B'.$row, ++$count);
            foreach (['C'=> $same ? '' : $item['name'], 'D'=>$item['brand'] ?: '-', 'K'=>$item['unit'], 'L'=>$item['notes']] as $column => $value) {
                $sheet->setCellValueExplicit($column.$row, (string) $value, DataType::TYPE_STRING);
            }
            foreach (array_values($amounts) as $index => $value) {
                $sheet->setCellValue(chr(ord('E') + $index).$row, $value);
            }
            $sheet->setCellValue('J'.$row, '=SUM(E'.$row.':I'.$row.')');
            if ($count % 2 === 1) {
                $sheet->getStyle('B'.$row.':L'.$row)->getFill()->setFillType('solid')->getStartColor()->setRGB('E8EAF7');
            }
            $row++;
        }
        if ($row - $groupStart > 1) {
            $sheet->mergeCells('C'.$groupStart.':C'.($row - 1));
        }
        $total = $row++;
        $sheet->mergeCells('B'.$total.':D'.$total)->setCellValueExplicit('B'.$total, 'GRAND TOTAL', DataType::TYPE_STRING);
        foreach (range('E', 'J') as $column) {
            $formula = $count ? '=SUM('.$column.'15:'.$column.($total - 1).')' : '=SUM(0)';
            $sheet->setCellValue($column.$total, $formula);
        }
        if ($count > 0) {
            $sheet->getStyle('B15:L'.($total - 1))->getFont()->setSize(12)->getColor()->setRGB('111111');
            $sheet->getStyle('J15:J'.($total - 1))->getFont()->setBold(true);
            $sheet->getStyle('B15:B'.($total - 1))->getAlignment()->setHorizontal('center');
        }
        $sheet->getStyle('B'.$total.':L'.$total)->getFill()->setFillType('solid')->getStartColor()->setRGB('FFD500');
        $sheet->getStyle('B'.$total.':L'.$total)->getFont()->setBold(true)->setSize(11)->getColor()->setRGB('1B1B7A');
        $sheet->getStyle('B'.$total.':D'.$total)->getAlignment()->setHorizontal('center');
        $sheet->getStyle('B13:L'.$total)->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('9AA0C8');
        $sheet->getStyle('B15:L'.$total)->getAlignment()->setVertical('center')->setWrapText(true);
        $sheet->getStyle('E15:K'.$total)->getAlignment()->setHorizontal('center');
        $sheet->getStyle('E15:J'.$total)->getNumberFormat()->setFormatCode('0;\\-0;"-"');
        $notes = $total + 2;
        $sheet->mergeCells('B'.$notes.':L'.($notes + 1));
        $sheet->setCellValueExplicit('B'.$notes, 'Kondisi: Baik = barang berfungsi baik; Rusak Ringan = rusak ringan, masih dapat diperbaiki; Rusak Berat = rusak berat, tidak dapat digunakan; Belum Dicek = kondisi belum diperiksa; Tidak Teridentifikasi = kondisi kosong atau tidak dikenal, perlu diverifikasi. Jumlah = seluruh kategori kondisi.', DataType::TYPE_STRING);
        $sheet->getStyle('B'.$notes.':L'.($notes + 1))->getAlignment()->setHorizontal('center')->setWrapText(true)->setVertical('center');
        $sheet->getStyle('B'.$notes.':L'.($notes + 1))->getFill()->setFillType('solid')->getStartColor()->setRGB('FFF6C2');
        $sheet->getStyle('B'.$notes.':L'.($notes + 1))->getBorders()->getAllBorders()->setBorderStyle('thin')->getColor()->setRGB('9AA0C8');
        $sheet->getRowDimension($notes)->setRowHeight(35);
        $signature = $notes + 3;
        foreach (['B'.$signature.':F'.$signature, 'H'.$signature.':L'.$signature, 'B'.($signature+2).':F'.($signature+2), 'H'.($signature+2).':L'.($signature+2)] as $range) {
            $sheet->mergeCells($range);
        }
        $sheet->setCellValueExplicit('B'.$signature, "Mengetahui,\nKepala / Penanggung Jawab", DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('H'.$signature, "Semarang, ".$date."\nPengurus Barang / Penyusun", DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B'.($signature+2), '(................................................)', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('H'.($signature+2), '(................................................)', DataType::TYPE_STRING);
        $sheet->getStyle('B'.$signature.':L'.($signature+2))->getAlignment()->setHorizontal('center')->setWrapText(true);
        $sheet->getRowDimension($signature)->setRowHeight(32);
        $sheet->getRowDimension($signature+1)->setRowHeight(55);
        $setup = $sheet->getPageSetup();
        $setup->setPaperSize(PageSetup::PAPERSIZE_A4)->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(13, 14)->setPrintArea('B1:L'.($signature+2));
        $sheet->getPageMargins()->setLeft(0.3)->setRight(0.3);

        $source = $book->createSheet()->setTitle('Catatan Sumber');
        foreach (['A1'=>'Nama Barang', 'B1'=>'Merek', 'C1'=>'Bagian', 'D1'=>'Catatan'] as $cell => $value) {
            $source->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
        }
        $noteRow = 2;
        foreach ($this->summary->notes($campus->id, $room->id) as $note) {
            for ($offset = 0, $part = 1; $offset < mb_strlen($note->notes); $offset += 15000, $part++) {
                foreach (['A'=>$note->item_name, 'B'=>$note->brand, 'C'=>(string) $part, 'D'=>mb_substr($note->notes, $offset, 15000)] as $column => $value) {
                    $source->setCellValueExplicit($column.$noteRow, (string) $value, DataType::TYPE_STRING);
                }
                $noteRow++;
            }
        }
        $book->setActiveSheetIndex(0);
        try {
            (new Xlsx($book))->save($path);
        } finally {
            $book->disconnectWorksheets();
        }

        return $count;
    }
}
