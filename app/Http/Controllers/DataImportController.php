<?php

namespace App\Http\Controllers;

use App\ImportRecords;
use App\Models\DataImport;
use App\Models\User;
use App\SpreadsheetFile;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataImportController extends Controller
{
    public function index(Request $request): View
    {
        $types = array_filter(ImportRecords::TYPES, fn (array $type): bool => $request->user()->can($type['gate']));
        $selection = $request->query('type');
        $selected = is_string($selection) && isset($types[$selection]) ? $selection : array_key_first($types);
        $imports = DataImport::query()->whereBelongsTo($request->user())->whereIn('type', array_keys($types))
            ->select(['id', 'type', 'filename', 'status', 'row_count', 'created_at', 'expires_at', 'completed_at'])->latest()->paginate(15);

        return view('imports.index', compact('types', 'selected', 'imports'));
    }

    public function template(string $type, string $format): StreamedResponse
    {
        $definition = $this->definition($type);
        abort_unless(in_array($format, ['xlsx', 'csv'], true), 404);

        return response()->streamDownload(function () use ($definition, $format): void {
            if ($format === 'csv') {
                $output = fopen('php://output', 'w');
                fwrite($output, "\xEF\xBB\xBF");
                fputcsv($output, $definition['columns'], ',', '"', '');
                fclose($output);

                return;
            }
            $book = new Spreadsheet;
            try {
                $sheet = $book->getActiveSheet();
                $sheet->setTitle('Import');
                $sheet->fromArray($definition['columns'], null, 'A1');
                $last = Coordinate::stringFromColumnIndex(count($definition['columns']));
                $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
                $sheet->getStyle('A1:'.$last.'201')->getNumberFormat()->setFormatCode('@');
                $sheet->freezePane('A2');
                foreach ($definition['columns'] as $index => $column) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth(24);
                }
                (new Xlsx($book))->save('php://output');
            } finally {
                $book->disconnectWorksheets();
            }
        }, $type.'-template.'.$format, ['Content-Type' => $format === 'csv' ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public function store(Request $request, SpreadsheetFile $spreadsheet, ImportRecords $records): RedirectResponse
    {
        $request->validate(['type' => ['required', 'string', Rule::in(array_keys(ImportRecords::TYPES))]]);
        $type = $request->string('type')->toString();
        $definition = $this->definition($type);
        $request->validate(['file' => ['required', 'file', 'max:2048', 'extensions:xlsx,csv']]);
        try {
            $rows = $spreadsheet->read(
                $request->file('file'),
                $definition['columns'],
                ignoredHeaders: $type === 'households' ? ['contact_phone'] : [],
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
        $result = $records->validate($type, $rows);
        $import = new DataImport;
        $import->user_id = $request->user()->id;
        $import->type = $type;
        $filename = $request->file('file')->getClientOriginalName();
        $import->filename = mb_check_encoding($filename, 'UTF-8') ? mb_substr($filename, 0, 200) : 'spreadsheet.'.$request->file('file')->getClientOriginalExtension();
        $import->fingerprint = $records->fingerprint($type, ['rows' => $rows]);
        $import->status = $result['errors'] === [] ? 'ready' : 'invalid';
        $import->row_count = count($rows);
        if ($result['errors'] === []) {
            foreach ($result['rows'] as $index => $validated) {
                $rows[$index]['parent_id'] = $records->parentId($type, $validated['data']);
            }
        }
        $import->payload = $rows;
        $import->errors = $result['errors'];
        $import->expires_at = now()->addMinutes(30);
        $import->save();

        return redirect()->route('imports.show', $import);
    }

    public function show(Request $request, string $import): View
    {
        $import = DB::transaction(function () use ($request, $import): DataImport {
            $batch = $this->owned($request, $import, true);
            $this->definition($batch->type);
            $this->expire($batch);

            return $batch;
        });
        $definition = ImportRecords::TYPES[$import->type];

        return view('imports.show', ['import' => $import, 'definition' => $definition, 'preview' => array_slice($import->payload, 0, 20)]);
    }

    public function confirm(Request $request, string $import, ImportRecords $records): RedirectResponse
    {
        $batch = $this->owned($request, $import);
        $this->definition($batch->type);
        try {
            DB::transaction(function () use ($request, $import, $records): void {
                $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                $batch = DataImport::query()->whereBelongsTo($actor)->lockForUpdate()->findOrFail($import);
                Gate::forUser($actor)->authorize(ImportRecords::TYPES[$batch->type]['gate']);
                if ($batch->status === 'completed') {
                    return;
                }
                $this->expire($batch);
                if ($batch->status !== 'ready') {
                    return;
                }
                $records->lockReferences($batch->type, $batch->payload);
                $result = $records->validate($batch->type, $batch->payload, confirming: true);
                if ($result['errors'] !== []) {
                    $batch->status = 'invalid';
                    $batch->errors = $result['errors'];
                    $batch->save();

                    return;
                }
                foreach ($result['rows'] as $row) {
                    $id = $records->create($batch->type, $row['data'], $actor);
                    $batch->items()->create(['type' => $batch->type, 'fingerprint' => $row['fingerprint'], 'record_id' => $id]);
                }
                $batch->status = 'completed';
                $batch->completed_at = now();
                $batch->payload = [];
                $batch->errors = [];
                $batch->save();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return redirect()->route('imports.show', $import)->withErrors(['import' => 'A matching record was saved while you were reviewing this file. Nothing from this import was saved. Cancel and upload a corrected file.']);
        } catch (QueryException $exception) {
            Log::warning('Data import rolled back.', ['import_id' => $import, 'exception' => $exception::class]);

            return redirect()->route('imports.show', $import)->withErrors(['import' => 'The database could not save this import. No rows were saved. Check the records or try again later.']);
        }
        $batch->refresh();

        return redirect()->route('imports.show', $batch)->with($batch->status === 'completed' ? 'success' : 'notice',
            $batch->status === 'completed' ? 'Import completed. All '.$batch->row_count.' rows were registered.' : 'Nothing was imported. Review the errors or upload a new file.');
    }

    public function destroy(Request $request, string $import): RedirectResponse
    {
        DB::transaction(function () use ($request, $import): void {
            $batch = $this->owned($request, $import, true);
            $this->definition($batch->type);
            if ($batch->status !== 'completed') {
                $batch->status = 'cancelled';
                $batch->payload = [];
                $batch->errors = [];
                $batch->save();
            }
        });

        return redirect()->route('imports.index')->with('success', 'Import closed. Unconfirmed rows were discarded.');
    }

    private function definition(string $type): array
    {
        abort_unless(isset(ImportRecords::TYPES[$type]), 404);
        $definition = ImportRecords::TYPES[$type];
        Gate::authorize($definition['gate']);

        return $definition;
    }

    private function owned(Request $request, string $id, bool $lock = false): DataImport
    {
        return DataImport::query()->whereBelongsTo($request->user())->when($lock, fn (Builder $query): Builder => $query->lockForUpdate())->findOrFail($id);
    }

    private function expire(DataImport $import): void
    {
        if (in_array($import->status, ['ready', 'invalid'], true) && $import->expires_at->isPast()) {
            $import->status = 'expired';
            $import->payload = [];
            $import->errors = [];
            $import->save();
        }
    }
}
