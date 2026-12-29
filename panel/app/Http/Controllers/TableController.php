<?php

namespace App\Http\Controllers;

use App\Browser\Browser;
use App\Browser\Diagram;
use App\Browser\Rows;
use App\Browser\Structure;
use App\Models\Database;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The data tab: the tables of a database, their rows, their structure, the diagram.
 */
class TableController extends Controller
{
    public function index(Request $request, Database $database): View
    {
        $browser = Browser::for($request->user(), $database);

        return view('databases.tables', $this->shared($browser) + [
            'routines' => $browser->masked() ? [] : $browser->schema()->routines(),
            'maxBytes' => (int) config('mario.backups.max_upload_bytes'),
        ]);
    }

    public function diagram(Request $request, Database $database, Diagram $diagram): View
    {
        $browser = Browser::for($request->user(), $database);

        return view('databases.diagram', $this->shared($browser) + ['diagram' => $diagram->layout($browser->schema()->outline())]);
    }

    public function show(Request $request, Database $database, string $table): View
    {
        $browser = Browser::for($request->user(), $database);
        $query = self::query($request);
        $page = (new Rows($browser))->page($table, $query);

        return view('tables.show', $this->shared($browser) + [
            'table' => $browser->schema()->table($table),
            'page' => $page,
            'grid' => $browser->writes() && $browser->schema()->table($table)['kind'] === 'table' && $page['identity'] !== [] && $page['rows'] !== [] ? self::grid($database, $table, $page) : null,
            'query' => $query,
            'links' => $this->links($browser, $table),
            'hidden' => $browser->masked() ? array_values(array_filter(array_keys($browser->schema()->columns($table)), fn (string|int $column): bool => ! $browser->sees($table, (string) $column))) : [],
        ]);
    }

    public function structure(Request $request, Database $database, string $table): View
    {
        $browser = Browser::for($request->user(), $database);
        $schema = $browser->schema();

        return view('tables.structure', $this->shared($browser) + [
            'table' => $schema->table($table),
            'columns' => $schema->columns($table),
            'indexes' => $schema->indexes($table),
            'outgoing' => $schema->outgoing($table),
            'incoming' => $schema->incoming($table),
            'triggers' => $browser->masked() ? [] : $schema->triggers($table),
            'create' => $browser->masked() ? null : $schema->createStatement($table),
            'types' => Structure::TYPES,
            'edit' => $browser->owns() && is_string($request->query('column')) ? $schema->columns($table)[$request->query('column')] ?? null : null,
        ]);
    }

    /**
     * What the page needs to change values in place: how each column is typed, and what each cell holds.
     * A column without a kind, and a cell that is false, are changed on the page of their row.
     *
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>
     */
    private static function grid(Database $database, string $table, array $page): array
    {
        $kind = fn (array $column): ?string => match (true) {
            $column['generated'] !== null, $column['category'] === 'binary' => null,
            $column['category'] === 'boolean' => 'choice',
            $column['options'] !== [] => str_starts_with(strtolower($column['type']), 'enum') ? 'choice' : null,
            $column['category'] === 'json', $column['category'] === 'text' && ($column['length'] ?? 0) > 255 => 'long',
            default => 'line',
        };

        return [
            'url' => route('rows.change', [$database, $table]),
            'key' => $page['identity'],
            'columns' => array_values(array_map(fn (array $column): array => [
                'name' => $column['name'], 'kind' => $kind($column), 'text' => in_array($column['category'], ['text', 'json'], true),
                'nullable' => $column['nullable'], 'length' => $column['category'] === 'text' ? $column['length'] : null,
                'options' => $column['category'] === 'boolean' ? ['1', '0'] : $column['options'], 'generated' => $column['generated'] !== null,
            ], $page['columns'])),
            'rows' => array_map(fn (array $row): array => [
                'key' => $row['key'],
                'cells' => array_values(array_map(fn (array $cell): string|false|null => $cell['cut'] ? false : $cell['value'], $row['cells'])),
            ], $page['rows']),
        ];
    }

    /** @return array{page: int, per: int, sort: ?string, dir: string, q: ?string, filters: list<array{c: string, o: string, v: ?string}>} */
    public static function query(Request $request): array
    {
        $text = fn (mixed $value): ?string => is_string($value) && $value !== '' ? mb_substr($value, 0, 500) : null;
        $filters = [];
        foreach (array_slice((array) $request->query('filter', []), 0, 20) as $filter) {
            if (is_array($filter) && $text($filter['c'] ?? null) !== null) {
                $filters[] = ['c' => (string) $filter['c'], 'o' => (string) ($text($filter['o'] ?? null) ?? 'eq'), 'v' => is_string($filter['v'] ?? null) ? $filter['v'] : null];
            }
        }

        return [
            'page' => max(1, (int) $request->query('page', '1')),
            'per' => in_array((int) $request->query('per'), [25, 50, 100, 250, 500], true) ? (int) $request->query('per') : (int) config('mario.browser.page_size', 50),
            'sort' => $text($request->query('sort')),
            'dir' => $request->query('dir') === 'desc' ? 'desc' : 'asc',
            'q' => $text($request->query('q')),
            'filters' => $filters,
        ];
    }

    /**
     * The columns that point at a row of another table: column => [table, column].
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function links(Browser $browser, string $table): array
    {
        $links = [];
        foreach ($browser->schema()->outgoing($table) as $key) {
            if (count($key['columns']) === 1 && $browser->sees($table, $key['columns'][0]) && isset($browser->schema()->tables()[$key['to']])) {
                $links[$key['columns'][0]] = [$key['to'], $key['to_columns'][0]];
            }
        }

        return $links;
    }

    /** @return array<string, mixed> */
    private function shared(Browser $browser): array
    {
        return ['browser' => $browser, 'database' => $browser->database, 'role' => $browser->role, 'tables' => $browser->schema()->tables()];
    }
}
