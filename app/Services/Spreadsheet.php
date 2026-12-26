<?php

namespace App\Services;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\AutoFilter;
use OpenSpout\Writer\XLSX\Entity\SheetView;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Build Excel files with a bold, frozen heading, fitting columns, and real numbers and dates.
 */
class Spreadsheet
{
    private const int MIN_COLUMN_WIDTH = 8;

    private const int MAX_COLUMN_WIDTH = 50;

    /**
     * Send rows as an Excel file. Text is never treated as a formula, whatever it starts with.
     *
     * @param  list<string>  $headings
     * @param  iterable<list<DateTimeInterface|string|int|float|null>>  $rows
     * @param  list<list<string|int>>  $intro  Lines shown above the headings
     * @param  list<string>  $notes  Lines for a second sheet with instructions
     */
    public function download(string $name, array $headings, iterable $rows, array $intro = [], array $notes = []): StreamedResponse
    {
        return response()->streamDownload(
            fn () => $this->write('php://output', $headings, $rows, $intro, $notes),
            $name.'-'.now()->format('Ymd-His').'.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * @param  list<string>  $headings
     * @param  iterable<list<DateTimeInterface|string|int|float|null>>  $rows
     * @param  list<list<string|int>>  $intro
     * @param  list<string>  $notes
     */
    private function write(string $path, array $headings, iterable $rows, array $intro, array $notes): void
    {
        $writer = new Writer;
        $writer->openToFile($path);
        $sheet = $writer->getCurrentSheet()->setName('Data');
        $bold = new Style(fontBold: true);

        foreach ($intro as $index => $line) {
            $writer->addRow($this->row($line, $index === 0 ? $bold : null));
        }
        if ($intro) {
            $writer->addRow(new Row([]));
        }

        $headingRow = $intro ? count($intro) + 2 : 1;
        $writer->addRow($this->row($headings, $bold->withBackgroundColor('E2E8F0')));

        $widths = array_map(mb_strlen(...), $headings);
        $lastRow = $headingRow;
        foreach ($rows as $values) {
            $writer->addRow($this->row($values));
            $lastRow++;
            foreach ($values as $column => $value) {
                $widths[$column] = max($widths[$column], $value instanceof DateTimeInterface ? 16 : mb_strlen((string) $value));
            }
        }

        foreach ($widths as $column => $width) {
            $sheet->setColumnWidth(min(self::MAX_COLUMN_WIDTH, max(self::MIN_COLUMN_WIDTH, $width + 3)), $column + 1);
        }
        $sheet->setSheetView((new SheetView)->withFreezeRow($headingRow + 1));
        $sheet->setAutoFilter(new AutoFilter(0, $headingRow, count($headings) - 1, $lastRow));

        if ($notes) {
            $writer->addNewSheetAndMakeItCurrent()->setName('Petunjuk')->setColumnWidth(110, 1);
            foreach ($notes as $note) {
                $writer->addRow($this->row([$note]));
            }
            $writer->setCurrentSheet($sheet);
        }

        $writer->close();
    }

    /**
     * @param  list<DateTimeInterface|string|int|float|null>  $values
     */
    private function row(array $values, ?Style $style = null): Row
    {
        return new Row(array_map(fn (mixed $value): Cell => match (true) {
            $value === '' => new EmptyCell(null, $style ?? new Style(format: '@')),
            is_string($value) => new StringCell($value, $style ?? new Style(format: '@')),
            $value instanceof DateTimeInterface => Cell::fromValue(
                $value,
                new Style(format: $value->format('His') === '000000' ? 'dd/mm/yyyy' : 'dd/mm/yyyy hh:mm'),
            ),
            default => Cell::fromValue($value, $style),
        }, $values));
    }
}
