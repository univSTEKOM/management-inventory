<?php

namespace App\Services;

use App\Models\Campus;
use App\Models\Location;
use App\Support\InventoryConditions;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

class RoomInventoryXlsx
{
    public const HEADER_ROW = 4;

    public function __construct(
        private RoomInventorySummary $summary,
        private InventoryConditions $conditions,
    ) {}

    /** Stream to a filename or php://output using the existing OpenSpout pattern. */
    public function write(string $path, Campus $campus, Location $room, DateTimeInterface $exportedAt): int
    {
        // Keep the batched reads in one transaction (MySQL's configured snapshot isolation).
        return DB::transaction(fn () => $this->writeWorkbook($path, $campus, $room, $exportedAt));
    }

    private function writeWorkbook(string $path, Campus $campus, Location $room, DateTimeInterface $exportedAt): int
    {
        $columns = $this->conditions->columns($this->summary->observedConditions($campus->id, $room->id));
        $columnCount = count($columns) + 4;
        if ($columnCount > 16384) {
            throw new \OverflowException('Jumlah kolom kondisi melebihi batas Excel.');
        }
        $options = new Options;
        $options->DEFAULT_COLUMN_WIDTH = 18;
        for ($row = 1; $row < self::HEADER_ROW; $row++) {
            $options->mergeCells(0, $row, $columnCount - 1, $row);
        }
        $writer = new Writer($options);
        $writer->openToFile($path);
        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Inventaris Ruangan');
            $sheet->setSheetView((new SheetView)->setFreezeRow(self::HEADER_ROW + 1)->setFreezeColumn('C'));
            $sheet->setColumnWidth(32, 1);
            $sheet->setColumnWidth(24, 2);
            $sheet->setColumnWidth(65, $columnCount);
            $sheet->setPrintTitleRows('1:'.self::HEADER_ROW);

            $border = new Border(...array_map(
                fn ($side) => new BorderPart($side, 'CBD5E1', Border::WIDTH_THIN),
                [Border::TOP, Border::BOTTOM, Border::LEFT, Border::RIGHT],
            ));
            $body = (new Style)->setBorder($border)->setShouldWrapText()->setCellVerticalAlignment(CellVerticalAlignment::CENTER);
            $number = (clone $body)->setCellAlignment(CellAlignment::RIGHT)->setFormat('#,##0');
            $header = (clone $body)->setFontBold()->setFontColor('FFFFFF')->setBackgroundColor('1E3A5F');
            $totalStyle = (clone $body)->setFontBold()->setBackgroundColor('E2E8F0');
            $title = (new Style)->setFontBold()->setFontSize(18)->setFontColor('1E3A5F');
            $metadata = (new Style)->setShouldWrapText();

            $writer->addRow($this->row(['Rekapitulasi Inventaris per Ruangan'], $title)->setHeight(26));
            $writer->addRow($this->row(['Gedung: '.$campus->name.'  |  Ruangan: '.$room->name], $metadata)->setHeight(22));
            $writer->addRow($this->row(['Diekspor: '.$exportedAt->format('d/m/Y H:i:s P')], $metadata)->setHeight(18));
            $writer->addRow($this->row(['Nama Barang', 'Merek', ...array_values($columns), 'Total Quantity', 'Keterangan / Catatan'], $header)->setHeight(28));

            $totals = array_fill_keys(array_keys($columns), 0);
            $count = 0;
            $previousNameGroup = null;
            $nameStartRow = self::HEADER_ROW + 1;
            foreach ($this->summary->rows($campus->id, $room->id) as $item) {
                if ($count >= 1048576 - self::HEADER_ROW - 1) {
                    throw new \OverflowException('Jumlah baris ringkasan melebihi batas Excel.');
                }
                $quantities = [];
                foreach ($columns as $key => $label) {
                    $quantity = $item['conditions'][$key] ?? 0;
                    $quantities[] = $quantity;
                    $totals[$key] += $quantity;
                }
                $currentRow = self::HEADER_ROW + $count + 1;
                $sameName = $previousNameGroup === $item['name_group'];
                if (! $sameName) {
                    if ($currentRow - $nameStartRow > 1) {
                        $options->mergeCells(0, $nameStartRow, 0, $currentRow - 1);
                    }
                    $nameStartRow = $currentRow;
                    $previousNameGroup = $item['name_group'];
                }
                $writer->addRow($this->row([
                    $sameName ? '' : $item['name'], $item['brand'], ...$quantities, $item['total'], $item['notes'],
                ], $body, $number));
                $count++;
            }
            if (self::HEADER_ROW + $count > $nameStartRow) {
                $options->mergeCells(0, $nameStartRow, 0, self::HEADER_ROW + $count);
            }
            $sheet->setAutoFilter(new AutoFilter(0, self::HEADER_ROW, $columnCount - 1, self::HEADER_ROW + $count));
            $writer->addRow($this->row(['GRAND TOTAL', '', ...array_values($totals), array_sum($totals), ''], $totalStyle,
                (clone $number)->setFontBold()->setBackgroundColor('E2E8F0')));

            $notesSheet = $writer->addNewSheetAndMakeItCurrent();
            $notesSheet->setName('Catatan Sumber');
            $notesSheet->setColumnWidth(32, 1);
            $notesSheet->setColumnWidth(24, 2);
            $notesSheet->setColumnWidth(85, 4);
            $notesSheet->setSheetView((new SheetView)->setFreezeRow(2));
            $writer->addRow($this->row(['Nama Barang', 'Merek', 'Bagian', 'Catatan'], $header));
            foreach ($this->summary->notes($campus->id, $room->id) as $note) {
                // 15k Unicode characters fit even when every character uses a surrogate pair.
                for ($offset = 0, $part = 1; $offset < mb_strlen($note->notes); $offset += 15000, $part++) {
                    $writer->addRow($this->row([$note->item_name, $note->brand, $part, mb_substr($note->notes, $offset, 15000)], $body, $number));
                }
            }
            $infoSheet = $writer->addNewSheetAndMakeItCurrent();
            $infoSheet->setName('Informasi');
            $infoSheet->setColumnWidth(110, 1);
            $writer->addRow($this->row(['Informasi Ekspor'], $header));
            foreach ([
                'Cakupan: seluruh barang ruangan; aturan Rekapitulasi Barang. Barang individual = 1; BHP = saldo tersimpan. Filter pencarian/klasifikasi tidak diterapkan.',
                'BHP: seluruh kuantitas saldo memakai kondisi saat ini; riwayat kondisi per unit tidak direkonstruksi.',
                'Jumlah mengikuti rekap, termasuk status yang memenuhi syarat. Catatan lengkap ada di sheet Catatan Sumber; beragam satuan/kategori ditandai per baris.',
            ] as $text) {
                $writer->addRow($this->row([$text], $metadata)->setHeight(42));
            }
            $writer->setCurrentSheet($sheet);

            return $count;
        } finally {
            $writer->close();
        }
    }

    /** Explicit cell types prevent user text (including '=…') becoming formulas. */
    private function row(array $values, Style $style, ?Style $numericStyle = null): Row
    {
        return new Row(array_map(
            fn ($value) => is_int($value)
                ? new NumericCell($value, $numericStyle ?? $style)
                : new StringCell((string) $value, $style),
            $values,
        ), $style);
    }
}
