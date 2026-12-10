<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Level;
use App\Services\StudentImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Throwable;

/** Importar alumnos desde un Excel con la plantilla: subir → revisar → importar. No envía emails. */
class ImportController extends Controller
{
    public function form()
    {
        return view('admin.students.import', ['columns' => StudentImporter::COLUMNS, 'levels' => Level::orderBy('position')->pluck('name')]);
    }

    public function preview(Request $request, StudentImporter $importer)
    {
        $request->validate(['file' => ['required', 'file', 'max:5120', 'mimes:xlsx']], [
            'file.required' => 'Elige el Excel que quieres importar.',
            'file.mimes' => 'Tiene que ser un Excel (.xlsx). Si lo tienes en otro formato, ábrelo y guárdalo como .xlsx.',
        ]);
        try {
            $rows = $importer->fromTemplate(StudentImporter::readXlsx($request->file('file')->getRealPath()));
        } catch (Throwable) {
            return back()->withErrors(['file' => 'No he podido leer ese Excel. Usa la plantilla y guárdalo como .xlsx.']);
        }
        if (! $rows) {
            return back()->withErrors(['file' => 'El Excel no tiene filas con alumnos.']);
        }
        if (count($rows) > 1000) {
            return back()->withErrors(['file' => 'Como mucho 1.000 alumnos por Excel.']);
        }

        $id = (string) Str::uuid();
        Storage::put("imports/{$id}.json", json_encode(['user' => $request->user()->id, 'name' => $request->file('file')->getClientOriginalName(), 'rows' => $rows]));

        return view('admin.students.import-preview', [
            'id' => $id, 'rows' => $rows, 'file' => $request->file('file')->getClientOriginalName(),
            'ok' => count(array_filter($rows, fn ($r) => ! $r['errors'])),
        ]);
    }

    public function store(Request $request, StudentImporter $importer)
    {
        $id = (string) $request->input('id');
        $path = "imports/{$id}.json";
        if (! Str::isUuid($id) || ! Storage::exists($path)) {
            return redirect('/admin/alumnos/importar')->withErrors(['file' => 'La revisión ha caducado. Sube el Excel otra vez.']);
        }
        $saved = json_decode(Storage::get($path), true);
        Storage::delete($path);
        if (($saved['user'] ?? null) !== $request->user()->id) {
            abort(403);
        }

        $result = $importer->import($saved['rows'], $request->user(), 'Excel «'.$saved['name'].'»');
        $msg = $result['created'] === 1 ? '1 alumno importado' : $result['created'].' alumnos importados';

        return redirect('/admin/alumnos?estado=todos&etiqueta='.urlencode(StudentImporter::TAG))
            ->with('ok', $msg.'. No se ha enviado ningún email.')
            ->with('import_skipped', $result['skipped']);
    }

    /** Plantilla .xlsx: hoja «Alumnos» con dos ejemplos y hoja «Instrucciones». */
    public function template()
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $options = new Options;
        $options->setColumnWidthForRange(20, 1, count(StudentImporter::COLUMNS));
        $writer = new Writer($options);
        $writer->openToFile($tmp);
        $writer->getCurrentSheet()->setName('Alumnos');

        $req = (new Style)->setFontBold()->setBackgroundColor('F2A900');
        $opt = (new Style)->setFontBold()->setBackgroundColor('F3EFE6');
        $writer->addRow(new Row(array_map(fn ($c) => new Cell\StringCell($c[0], $c[1] ? $req : $opt), array_values(StudentImporter::COLUMNS))));
        $level = Level::orderBy('position')->value('name') ?? '';
        $examples = [
            ['Lucía', 'García Pérez', '14/03/2014', 'Femenino', 'DNI', '12345678Z', 'madre.garcia@example.com', '600111222', 'C/ Mayor 1, Madrid', 'Clásico', $level, '01/09/2026', 'Activo', '1', 'Mensual', '50', '05/01/2027', '', 'Manual', 'Ana', 'Pérez López', '600111222', ''],
            ['Pablo', 'García Pérez', '02/11/2016', 'Masculino', '', '', 'madre.garcia@example.com', '600111222', '', 'En línea', '', '15/10/2026', 'Activo', '1', 'Trimestral', '138', '30/03/2027', '', 'Manual', 'Ana', 'Pérez López', '600111222', 'Hermano de Lucía: misma cuenta'],
        ];
        foreach ($examples as $e) {
            $writer->addRow(new Row(array_map(fn ($v) => $v === '' ? new Cell\EmptyCell(null, null) : new Cell\StringCell($v, null), $e)));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Instrucciones');
        $bold = (new Style)->setFontBold();
        $lines = [
            ['Cómo rellenar la plantilla', ''],
            ['', ''],
            ['• Una fila por alumno. Borra las dos filas de ejemplo antes de importar.', ''],
            ['• No cambies los títulos de la primera fila. Puedes quitar columnas opcionales que no uses.', ''],
            ['• Las fechas, como dd/mm/aaaa.', ''],
            ['• No se envía ningún email: los alumnos entran con su email cuando quieran, con un código.', ''],
            ['• Todos quedan con la etiqueta «'.StudentImporter::TAG.'».', ''],
            ['• Si un alumno ya existe en esa cuenta (mismo nombre y apellidos), no se duplica.', ''],
            ['', ''],
            ['Columna', 'Qué poner'],
        ];
        foreach (StudentImporter::COLUMNS as [$title, $required, $help]) {
            $lines[] = [$title.($required ? ' (obligatoria)' : ''), $help];
        }
        $lines[] = ['', ''];
        $lines[] = ['Niveles que existen ahora', Level::orderBy('position')->pluck('name')->join(', ') ?: '—'];
        foreach ($lines as $i => [$a, $b]) {
            $style = in_array($i, [0, 9], true) ? $bold : null;
            $writer->addRow(new Row([new Cell\StringCell($a, $style), new Cell\StringCell($b, $style)]));
        }
        $writer->close();

        return response()->download($tmp, 'plantilla-alumnos.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }
}
