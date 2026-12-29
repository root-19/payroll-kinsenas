<?php

namespace App\Http\Controllers\Employees;

use App\Http\Controllers\Concerns\ShowsToasts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Employees\EmployeeImportRequest;
use App\Models\Company;
use App\Support\EmployeeImport;
use App\Support\EmployeeImportException;
use App\Support\EmployeeSpreadsheet;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Upload, check, then confirm. Between the steps the file is kept encrypted
 * and is deleted once it is imported, cancelled or an hour old.
 */
class EmployeeImportController extends Controller
{
    use ShowsToasts;

    private const string SESSION_KEY = 'employee_import';

    private const string FOLDER = 'employee-imports';

    /**
     * Rows without errors that the preview lists.
     */
    private const int PREVIEW_ROWS = 50;

    public function show(Request $request): Response
    {
        $this->deleteOldFiles();
        $import = $this->pending($request);

        return Inertia::render('employees/import', [
            'maxRows' => EmployeeImport::MAX_ROWS,
            'preview' => $import === null ? null : $this->preview($import, $request->session()->get(self::SESSION_KEY)['name']),
        ]);
    }

    public function store(EmployeeImportRequest $request): RedirectResponse
    {
        $this->forget($request);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $contents = (string) $file->getContent();

        try {
            EmployeeImport::check($request->company(), $contents, $extension);
        } catch (EmployeeImportException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        $path = self::FOLDER.'/'.Str::random(40);
        $this->disk()->put($path, Crypt::encryptString($contents));

        $request->session()->put(self::SESSION_KEY, [
            'path' => $path,
            'extension' => $extension,
            'name' => Str::limit($file->getClientOriginalName(), 100),
            'company_id' => $request->company()->id,
        ]);

        return to_route('employees.import.show');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $import = $this->pending($request);

        if ($import === null) {
            return $this->toImport(__('The uploaded file has expired. Upload it again.'));
        }

        // Checked again: an ID may have been taken since the preview.
        if ($import->hasErrors()) {
            return $this->toImport(__('Nothing was imported. Fix the rows with errors and upload the file again.'));
        }

        try {
            $count = $import->save();
        } catch (UniqueConstraintViolationException) {
            return $this->toImport(__('Nothing was imported. One of the employee IDs was just taken.'));
        }

        $this->forget($request);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => trans_choice(':count employee imported.|:count employees imported.', $count),
        ]);

        return to_route('employees.index', ['status' => 'any']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->forget($request);

        return to_route('employees.import.show');
    }

    public function template(Request $request): BinaryFileResponse
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'emp');
        EmployeeSpreadsheet::template($path, $request->user()->company ?? abort(403));

        return response()->download($path, 'kinsena-employee-template.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    private function toImport(string $error): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $error]);

        return to_route('employees.import.show');
    }

    private function pending(Request $request): ?EmployeeImport
    {
        $pending = $request->session()->get(self::SESSION_KEY);
        /** @var Company $company */
        $company = $request->user()->company;

        if (! is_array($pending) || $pending['company_id'] !== $company->id) {
            return null;
        }

        try {
            $contents = $this->disk()->get($pending['path']);

            return $contents === null
                ? null
                : EmployeeImport::check($company, Crypt::decryptString($contents), $pending['extension']);
        } catch (DecryptException|EmployeeImportException) {
            return null;
        }
    }

    /**
     * Pay and private numbers stay out of the preview.
     *
     * @return array<string, mixed>
     */
    private function preview(EmployeeImport $import, string $fileName): array
    {
        $summary = fn (array $row) => [
            'line' => $row['line'],
            'employee_number' => (string) ($row['data']['employee_number'] ?? ''),
            'name' => $row['name'],
            'errors' => $row['errors'],
        ];

        $invalid = array_values(array_filter($import->rows, fn (array $row) => $row['errors'] !== []));
        $valid = array_values(array_filter($import->rows, fn (array $row) => $row['errors'] === []));

        return [
            'file' => $fileName,
            'validCount' => count($valid),
            'invalid' => array_map($summary, $invalid),
            'valid' => array_map($summary, array_slice($valid, 0, self::PREVIEW_ROWS)),
        ];
    }

    private function forget(Request $request): void
    {
        $pending = $request->session()->pull(self::SESSION_KEY);

        if (is_array($pending)) {
            $this->disk()->delete($pending['path']);
        }
    }

    private function deleteOldFiles(): void
    {
        foreach ($this->disk()->files(self::FOLDER) as $path) {
            if ($this->disk()->lastModified($path) < now()->subHour()->getTimestamp()) {
                $this->disk()->delete($path);
            }
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
