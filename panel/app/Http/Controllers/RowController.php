<?php

namespace App\Http\Controllers;

use App\Browser\Browser;
use App\Browser\CsvImport;
use App\Browser\RowForm;
use App\Browser\Rows;
use App\Copies\BackupStore;
use App\Models\Database;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * One row: reading, adding, changing, deleting. The key of a row travels as `key`.
 */
class RowController extends Controller
{
    public function show(Request $request, Database $database, string $table): View
    {
        $browser = Browser::for($request->user(), $database);
        $rows = new Rows($browser);
        $row = $rows->find($table, self::key($request));

        return view('rows.show', $this->shared($browser, $table) + [
            'row' => $row,
            'links' => TableController::links($browser, $table),
            'references' => $rows->references($table, $row['cells']),
        ]);
    }

    /** The bytes of a cell: files kept in the database, texts too long for the page. */
    public function cell(Request $request, Database $database, string $table): Response
    {
        $column = (string) $request->query('column');
        $value = (new Rows(Browser::for($request->user(), $database)))->cell($table, self::key($request), $column);
        abort_if($value === null, 404);
        $type = (new \finfo(FILEINFO_MIME_TYPE))->buffer($value) ?: 'application/octet-stream';

        return response($value, 200, [
            // Shown only as what cannot run: anything else is a download.
            'Content-Type' => $request->boolean('inline') && in_array($type, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true) ? $type : 'application/octet-stream',
            'Content-Disposition' => ($request->boolean('inline') ? 'inline' : 'attachment').'; filename="'.preg_replace('/[^A-Za-z0-9._-]/', '_', "{$table}-{$column}").'.'.(['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'application/json' => 'json', 'text/plain' => 'txt'][$type] ?? 'bin').'"',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function create(Request $request, Database $database, string $table): View
    {
        $browser = Browser::for($request->user(), $database);
        $from = is_string($request->query('from')) ? (new Rows($browser))->find($table, $request->query('from')) : null;

        return view('rows.form', $this->shared($browser, $table) + ['row' => null, 'from' => $from, 'choices' => $this->choices($browser, $table)]);
    }

    public function store(Request $request, Database $database, string $table): RedirectResponse
    {
        $browser = Browser::for($request->user(), $database);
        $key = (new Rows($browser))->insert($table, RowForm::values($request, $browser->schema()->columns($table)));

        return ($request->boolean('again')
            ? redirect()->route('rows.create', [$database, $table])
            : ($key === null ? redirect()->route('tables.show', [$database, $table]) : redirect()->route('rows.show', [$database, $table, 'key' => $key]))
        )->with('status', 'Row added.');
    }

    public function edit(Request $request, Database $database, string $table): View
    {
        $browser = Browser::for($request->user(), $database);

        return view('rows.form', $this->shared($browser, $table) + ['row' => (new Rows($browser))->find($table, self::key($request)), 'from' => null, 'choices' => $this->choices($browser, $table)]);
    }

    public function update(Request $request, Database $database, string $table): RedirectResponse
    {
        $browser = Browser::for($request->user(), $database);
        $rows = new Rows($browser);
        $key = self::key($request);
        $row = $rows->find($table, $key);
        $values = RowForm::values($request, $browser->schema()->columns($table), $row['cells']);
        if ($values !== []) {
            $key = $rows->update($table, $key, $values, (string) $request->input('version'));
        }

        return redirect()->route('rows.show', [$database, $table, 'key' => $key])->with('status', $values === [] ? 'Nothing changed.' : 'Saved.');
    }

    /** Values changed here and there in the grid, once they were looked at together: all of them go in, or none. */
    public function change(Request $request, Database $database, string $table): JsonResponse
    {
        $changes = $request->validate([
            'changes' => ['required', 'array', 'list', 'max:500'],
            'changes.*.key' => ['required', 'string'],
            'changes.*.cells' => ['required', 'array', 'list'],
            'changes.*.cells.*.column' => ['required', 'string'],
            'changes.*.cells.*.was' => ['present', 'nullable', 'string'],
            'changes.*.cells.*.value' => ['present', 'nullable', 'string'],
        ], ['changes.max' => 'Save 500 rows at a time.'])['changes'];

        $rows = (new Rows(Browser::for($request->user(), $database)))->change($table, $changes);
        $request->session()->flash('status', $rows === 1 ? 'Row saved.' : "{$rows} rows saved.");

        return response()->json(['saved' => $rows]);
    }

    public function destroy(Request $request, Database $database, string $table): RedirectResponse
    {
        $keys = $request->validate(['keys' => ['required', 'array', 'max:500'], 'keys.*' => ['string']], ['keys.required' => 'Select the rows to delete.'])['keys'];
        $deleted = (new Rows(Browser::for($request->user(), $database)))->delete($table, $keys);

        return ($request->boolean('back') ? back() : redirect()->route('tables.show', [$database, $table]))->with('status', $deleted === 1 ? 'Row deleted.' : "{$deleted} rows deleted.");
    }

    public function import(Request $request, Database $database, string $table, Tasks $tasks, BackupStore $store): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:'.intdiv((int) config('mario.browser.import_bytes'), 1024)],
            'mode' => ['required', 'in:insert,update'],
        ]);
        $browser = Browser::for($request->user(), $database);
        $file = $request->file('file');

        // A large file is read by a worker: the page does not wait for it.
        if ($file->getSize() > (int) config('mario.browser.import_now_bytes')) {
            abort_unless($browser->schema()->table($table)['kind'] === 'table', 422, 'Rows go in tables only.');
            $path = '.tmp/rows-'.Str::lower(Str::random(20)).'.csv';
            File::move($file->getRealPath(), $store->create($path));

            return redirect()->route('tasks.show', $tasks->rows($database, [
                'table' => $table, 'path' => $path, 'name' => mb_strimwidth($file->getClientOriginalName(), 0, 80, '…'),
                'mode' => (string) $request->input('mode'), 'empty_is_null' => $request->boolean('empty_is_null'),
            ], $request->user()));
        }

        set_time_limit(600);
        $rows = (new CsvImport($browser))->run($table, $file->getRealPath(), $request->input('mode'), $request->boolean('empty_is_null'));

        return redirect()->route('tables.show', [$database, $table])->with('status', number_format($rows).($rows === 1 ? ' row' : ' rows').' read from the file.');
    }

    private static function key(Request $request): string
    {
        $key = $request->input('key');
        abort_unless(is_string($key), 404);

        return $key;
    }

    /** @return array<string, array<string, string>> column => the values it can point at */
    private function choices(Browser $browser, string $table): array
    {
        $choices = [];
        foreach (TableController::links($browser, $table) as $column => [$to, $toColumn]) {
            $choices[$column] = (new Rows($browser))->choices($to, $toColumn);
        }

        return $choices;
    }

    /** @return array<string, mixed> */
    private function shared(Browser $browser, string $table): array
    {
        return [
            'browser' => $browser, 'database' => $browser->database, 'role' => $browser->role, 'tables' => $browser->schema()->tables(),
            'table' => $browser->schema()->table($table), 'columns' => $browser->schema()->columns($table),
        ];
    }
}
