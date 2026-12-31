<?php

namespace App\Http\Controllers;

use App\Browser\Browser;
use App\Browser\Structure;
use App\Models\Database;
use App\Tasks\Tasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The structure of a table, changed from its page.
 */
class StructureController extends Controller
{
    public function store(Request $request, Database $database): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'comment' => ['nullable', 'string', 'max:1024'],
            'columns' => ['nullable', 'array', 'max:200'],
            'columns.*.name' => ['nullable', 'string', 'max:64'],
            'columns.*.type' => ['nullable', 'string', 'max:500'],
            'columns.*.nullable' => ['nullable', 'boolean'],
        ]);
        $columns = array_map(fn (array $column): array => $column + ['default_kind' => ($column['nullable'] ?? false) ? 'null' : 'none'], $data['columns'] ?? []);
        $this->structure($request, $database)->createTable(['columns' => $columns, 'id' => $request->boolean('id'), 'timestamps' => $request->boolean('timestamps')] + $data);

        return redirect()->route('tables.structure', [$database, trim($data['name'])])->with('status', 'Table created.');
    }

    public function update(Request $request, Database $database, string $table): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:64'], 'comment' => ['nullable', 'string', 'max:1024']]);
        $name = $this->structure($request, $database)->updateTable($table, $data);

        return redirect()->route('tables.structure', [$database, $name])->with('status', 'Saved.');
    }

    public function destroy(Request $request, Database $database, string $table): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:'.$table]], ['confirm.*' => 'Type the name of the table to delete it.']);
        $this->structure($request, $database)->dropTable($table);

        return redirect()->route('tables.index', $database)->with('status', "{$table} is deleted.");
    }

    public function truncate(Request $request, Database $database, string $table): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'in:'.$table]], ['confirm.*' => 'Type the name of the table to empty it.']);
        $this->structure($request, $database)->truncate($table);

        return redirect()->route('tables.show', [$database, $table])->with('status', "{$table} is empty.");
    }

    /** On a big table it takes minutes: a worker does it. */
    public function maintain(Request $request, Database $database, string $table, Tasks $tasks): RedirectResponse
    {
        $action = (string) $request->validate(['action' => ['required', 'in:analyze,optimize,check']])['action'];
        $this->structure($request, $database)->onlyTable($table);

        return redirect()->route('tasks.show', $tasks->maintain($database, $table, $action, $request->user()));
    }

    public function storeColumn(Request $request, Database $database, string $table): RedirectResponse
    {
        $this->structure($request, $database)->addColumn($table, $data = $this->column($request));

        return redirect()->route('tables.structure', [$database, $table])->with('status', "{$data['name']} added.");
    }

    public function updateColumn(Request $request, Database $database, string $table, string $column): RedirectResponse
    {
        $this->structure($request, $database)->changeColumn($table, $column, $data = $this->column($request));

        return redirect()->route('tables.structure', [$database, $table])->with('status', "{$data['name']} saved.");
    }

    public function destroyColumn(Request $request, Database $database, string $table, string $column): RedirectResponse
    {
        $this->structure($request, $database)->dropColumn($table, $column);

        return redirect()->route('tables.structure', [$database, $table])->with('status', "{$column} is deleted, with its values.");
    }

    public function storeIndex(Request $request, Database $database, string $table): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:64'],
            'type' => ['required', 'in:index,unique,fulltext,primary'],
            'columns' => ['required', 'array', 'min:1', 'max:32'],
            'columns.*' => ['string', 'max:64'],
        ], ['columns.required' => 'Pick the columns of the index.']);
        $this->structure($request, $database)->addIndex($table, $data);

        return redirect()->route('tables.structure', [$database, $table])->with('status', 'Index added.');
    }

    public function destroyIndex(Request $request, Database $database, string $table, string $index): RedirectResponse
    {
        $this->structure($request, $database)->dropIndex($table, $index);

        return back()->with('status', "{$index} is deleted.");
    }

    public function storeForeignKey(Request $request, Database $database, string $table): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:64'],
            'column' => ['required', 'string', 'max:64'],
            'to' => ['required', 'string', 'max:64'],
            'to_column' => ['required', 'string', 'max:64'],
            'on_delete' => ['required', Rule::in(Structure::RULES)],
            'on_update' => ['required', Rule::in(Structure::RULES)],
        ]);
        $this->structure($request, $database)->addForeignKey($table, $data);

        return redirect()->route('tables.structure', [$database, $table])->with('status', 'Foreign key added.');
    }

    public function destroyForeignKey(Request $request, Database $database, string $table, string $key): RedirectResponse
    {
        $this->structure($request, $database)->dropForeignKey($table, $key);

        return back()->with('status', "{$key} is deleted.");
    }

    /** @return array<string, mixed> */
    private function column(Request $request): array
    {
        return ['nullable' => $request->boolean('nullable'), 'auto' => $request->boolean('auto')] + $request->validate([
            'name' => ['required', 'string', 'max:64'],
            'type' => ['required', 'string', 'max:2000'],
            'default_kind' => ['required', 'in:none,null,value,expression'],
            'default' => ['nullable', 'string', 'max:1000'],
            'comment' => ['nullable', 'string', 'max:1024'],
            'after' => ['nullable', 'string', 'max:64'],
        ]);
    }

    private function structure(Request $request, Database $database): Structure
    {
        return new Structure(Browser::for($request->user(), $database));
    }
}
