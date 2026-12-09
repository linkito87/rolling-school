<?php

namespace App\Support;

use DateTimeInterface;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Exportación a Excel (.xlsx). Los textos nunca se escriben como fórmulas. */
class Xlsx
{
    /**
     * @param  array<string,string>  $columns  clave => título (el orden es el de las columnas)
     * @param  iterable<array>  $rows  filas con las mismas claves
     */
    public static function download(string $name, array $columns, iterable $rows): BinaryFileResponse
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $options = new Options;
        $options->setColumnWidthForRange(18, 1, max(1, count($columns)));
        $writer = new Writer($options);
        $writer->openToFile($tmp);
        $head = (new Style)->setFontBold()->setBackgroundColor('F2A900');
        $writer->addRow(new Row(array_map(fn ($t) => new Cell\StringCell((string) $t, null), array_values($columns)), $head));
        $date = (new Style)->setFormat('dd/mm/yyyy');
        $euro = (new Style)->setFormat('#,##0.00 €');
        foreach ($rows as $r) {
            $cells = [];
            foreach (array_keys($columns) as $k) {
                $cells[] = static::cell($r[$k] ?? null, $date, $euro, str_ends_with($k, '_eur'));
            }
            $writer->addRow(new Row($cells));
        }
        $writer->close();

        $file = $name.'-'.now()->format('Y-m-d').'.xlsx';

        return response()->download($tmp, $file, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private static function cell(mixed $v, Style $date, Style $euro, bool $money): Cell
    {
        return match (true) {
            $v === null || $v === '' => new Cell\EmptyCell(null, null),
            $v instanceof DateTimeInterface => new Cell\DateTimeCell($v, $date),
            is_bool($v) => new Cell\StringCell($v ? 'Sí' : 'No', null),
            is_int($v) || is_float($v) => new Cell\NumericCell($v, $money ? $euro : null),
            default => new Cell\StringCell((string) $v, null),
        };
    }
}
