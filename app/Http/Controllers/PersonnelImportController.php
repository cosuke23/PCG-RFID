<?php

namespace App\Http\Controllers;

use App\Models\Personnel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * CSV import. In Excel: File > Save As > "CSV UTF-8" (plain "CSV" also works).
 * All-or-nothing: if any row fails, no row is saved.
 */
class PersonnelImportController extends Controller
{
    const REQUIRED = ['service_number', 'rank', 'last_name', 'first_name', 'unit'];

    public function create()
    {
        return view('personnel.import', ['columns' => Personnel::IMPORT_COLUMNS]);
    }

    public function template()
    {
        return response("\u{FEFF}".implode(',', Personnel::IMPORT_COLUMNS)."\r\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="personnel_import_template.csv"',
        ]);
    }

    public function store(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);

        $rows = $this->readCsv($request->file('file')->getRealPath());
        $header = array_shift($rows) ?? [];

        $missing = array_diff(self::REQUIRED, $header);
        if ($missing) {
            return back()->withErrors(['file' => 'Missing columns: '.implode(', ', $missing).'. Use the template.']);
        }

        $errors = [];
        $valid = [];
        $seen = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2; // +1 header, +1 for 1-based rows as Excel shows them
            $data = array_intersect_key(array_combine($header, array_pad(array_slice($row, 0, count($header)), count($header), null)), array_flip(Personnel::IMPORT_COLUMNS));
            $data = array_map(fn ($v) => ($v = trim((string) $v)) === '' ? null : $v, $data);

            if (! array_filter($data)) {
                continue; // blank row
            }

            $v = Validator::make($data, Personnel::rules());
            foreach ($v->errors()->all() as $message) {
                $errors[] = "Row {$line}: {$message}";
            }
            if (isset($seen[$data['service_number']])) {
                $errors[] = "Row {$line}: service number {$data['service_number']} is repeated (row {$seen[$data['service_number']]}).";
            }
            $seen[$data['service_number']] ??= $line;
            $valid[] = $data;
        }

        if ($errors) {
            return back()->withErrors(['file' => 'Nothing was imported. Fix these rows and try again.'])->with('rowErrors', $errors);
        }
        if (! $valid) {
            return back()->withErrors(['file' => 'The file has no data rows.']);
        }

        DB::transaction(function () use ($valid) {
            foreach ($valid as $data) {
                Personnel::create($data + ['status' => 'active']);
            }
        });

        return redirect()->route('personnel.index')->with('status', count($valid).' personnel records imported.');
    }

    /** @return list<list<string>> rows with UTF-8 text, header lowercased */
    private function readCsv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            // Excel "CSV" (not "CSV UTF-8") saves as Windows-1252; convert so names with Ñ survive.
            $rows[] = array_map(fn ($v) => mb_check_encoding((string) $v, 'UTF-8') ? (string) $v : mb_convert_encoding((string) $v, 'UTF-8', 'Windows-1252'), $row);
        }
        fclose($handle);

        if ($rows) {
            $rows[0][0] = preg_replace('/^\x{FEFF}/u', '', $rows[0][0]);
            $rows[0] = array_map(fn ($h) => strtolower(trim($h)), $rows[0]);
        }

        return $rows;
    }
}
