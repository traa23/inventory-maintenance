<?php

namespace Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

trait ReadsSpreadsheets
{
    /**
     * Read the first sheet of a downloaded Excel file.
     *
     * @return list<list<mixed>>
     */
    protected function sheet(TestResponse $response): array
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();
        unlink($path);

        return $rows;
    }

    /**
     * Every text of the first sheet, to look for a value anywhere in it.
     */
    protected function sheetText(TestResponse $response): string
    {
        return json_encode($this->sheet($response), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  list<list<mixed>>  $rows
     */
    protected function workbook(array $rows, string $name = 'opname.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRows(array_map(fn (array $row) => new Row(array_map(
            fn (mixed $value) => $value instanceof Cell ? $value : Cell::fromValue($value, $value instanceof \DateTimeInterface ? new Style(format: 'dd/mm/yyyy') : null),
            $row,
        )), $rows));
        $writer->close();

        return new UploadedFile($path, $name, test: true);
    }
}
