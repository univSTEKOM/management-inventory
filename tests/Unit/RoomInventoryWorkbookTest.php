<?php

namespace Tests\Unit;

use App\Models\Campus;
use App\Models\Location;
use App\Services\RoomInventorySummary;
use App\Services\RoomInventoryXlsx;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class RoomInventoryWorkbookTest extends TestCase
{
    public function test_workbook_preserves_all_condition_quantities_and_safe_text(): void
    {
        $summary = \Mockery::mock(RoomInventorySummary::class);
        $summary->shouldReceive('rows')->once()->with(1, 2)->andReturn(collect([
            ['name'=>'=Keyboard', 'brand'=>'+A', 'unit'=>'Unit', 'name_group'=>1, 'notes'=>'@note',
                'conditions'=>['good'=>2, 'minor_damage'=>3, 'major_damage'=>4, 'unchecked'=>5, ''=>6, 'unknown'=>7]],
            ['name'=>'=Keyboard', 'brand'=>'B', 'unit'=>'Unit', 'name_group'=>1, 'notes'=>'',
                'conditions'=>['good'=>1]],
        ])->lazy());
        $summary->shouldReceive('notes')->once()->with(1, 2)->andReturn(collect()->lazy());
        DB::shouldReceive('transaction')->once()->andReturnUsing(fn ($callback) => $callback());
        $campus = new Campus; $campus->id = 1; $campus->name = 'Gedung';
        $room = new Location; $room->id = 2; $room->name = 'Ruangan';
        $path = tempnam(sys_get_temp_dir(), 'recap-');
        try {
            $this->assertSame(2, (new RoomInventoryXlsx($summary))->write($path, $campus, $room, now()));
            $book = IOFactory::load($path);
            $sheet = $book->getSheet(0);
            $this->assertSame([2, 3, 4, 5, 13], array_map('intval', $sheet->rangeToArray('E15:I15')[0]));
            $this->assertSame('=SUM(E15:I15)', $sheet->getCell('J15')->getValue());
            $this->assertSame('=SUM(I15:I16)', $sheet->getCell('I17')->getValue());
            $this->assertSame(28, (int) $sheet->getCell('J17')->getCalculatedValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C15')->getDataType());
            $this->assertSame('=Keyboard', $sheet->getCell('C15')->getValue());
            $this->assertSame('@note', $sheet->getCell('L15')->getValue());
            $this->assertSame('', (string) $sheet->getCell('L16')->getValue());
            $this->assertSame('FFE3101C', $sheet->getStyle('B4')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FFFFD500', $sheet->getStyle('B5')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FF1F7A3A', $sheet->getStyle('E14')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FFE3101C', $sheet->getStyle('F14')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FF7A0A12', $sheet->getStyle('G14')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FFFFD500', $sheet->getStyle('H14')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FF1B1B7A', $sheet->getStyle('H14')->getFont()->getColor()->getARGB());
            $this->assertSame('FF6B21A8', $sheet->getStyle('I14')->getFill()->getStartColor()->getARGB());
            $this->assertEquals(10, $sheet->getStyle('I14')->getFont()->getSize());
            $this->assertContains('C15:C16', $sheet->getMergeCells());
            foreach (['B15', 'E15', 'F15', 'G15', 'H15', 'I15', 'J15', 'K15', 'E17', 'J17'] as $centeredCell) {
                $this->assertSame('center', $sheet->getStyle($centeredCell)->getAlignment()->getHorizontal());
                $this->assertSame('center', $sheet->getStyle($centeredCell)->getAlignment()->getVertical());
            }
            $this->assertCount(1, $sheet->getDrawingCollection());
            $this->assertFileExists(resource_path('images/stekom-reference.png'));
            $book->disconnectWorksheets();
        } finally {
            @unlink($path);
        }
    }
}
