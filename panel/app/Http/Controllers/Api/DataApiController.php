<?php

namespace App\Http\Controllers\Api;

use App\Anonymize\Catalog;
use App\Anonymize\MaskRules;
use App\Audit\Audit;
use App\Browser\Browser;
use App\Browser\Console;
use App\Browser\Export;
use App\Browser\RowKey;
use App\Browser\Rows;
use App\Browser\Statements;
use App\Copies\BackupDownload;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\SqlController;
use App\Http\Controllers\TableController;
use App\Models\Database;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tables, rows and SQL through the API.
 */
class DataApiController extends Controller
{
    public function tables(Request $request, Database $database): JsonResponse
    {
        return response()->json(['data' => array_values(Browser::for($request->user(), $database)->schema()->tables())]);
    }

    public function table(Request $request, Database $database, string $table): JsonResponse
    {
        $browser = Browser::for($request->user(), $database);
        $schema = $browser->schema();

        return response()->json(['data' => $schema->table($table) + [
            'columns' => array_values($schema->columns($table)),
            'indexes' => array_values($schema->indexes($table)),
            'foreign_keys' => $schema->outgoing($table),
            'referenced_by' => $schema->incoming($table),
            'key' => $schema->identity($table),
        ] + ($browser->masked() ? [] : ['create' => $schema->createStatement($table)])]);
    }

    /** `?q=`, `?filter[0][c]=email&filter[0][o]=contains&filter[0][v]=@`, `?sort=`, `?dir=`, `?per=`, `?page=`; `?format=csv` streams them all. */
    public function rows(Request $request, Database $database, string $table): Response
    {
        $browser = Browser::for($request->user(), $database);
        if ($request->has('format')) {
            return ExportController::stream($browser, $table, $request);
        }

        config(['mario.browser.cell_length' => 65_536]);
        $page = (new Rows($browser))->page($table, TableController::query($request));

        return response()->json([
            'data' => array_map(fn (array $row): array => ['key' => $row['key'], 'values' => (object) self::values($page['columns'], $row['cells'])], $page['rows']),
            'meta' => ['page' => $page['page'], 'per' => $page['per'], 'total' => $page['total'], 'exact' => $page['exact'], 'more' => $page['more']],
        ]);
    }

    public function store(Request $request, Database $database, string $table): JsonResponse
    {
        $browser = Browser::for($request->user(), $database);
        $rows = new Rows($browser);
        $key = $rows->insert($table, self::input($request));
        $row = $key === null ? null : $rows->find($table, $key);

        return response()->json(['data' => $row === null ? null : ['key' => $key, 'values' => (object) self::values($browser->schema()->columns($table), $row['cells'])]], 201);
    }

    public function update(Request $request, Database $database, string $table): JsonResponse
    {
        $browser = Browser::for($request->user(), $database);
        $rows = new Rows($browser);
        $key = $rows->update($table, self::key($request, $browser, $table), self::input($request));

        return response()->json(['data' => ['key' => $key, 'values' => (object) self::values($browser->schema()->columns($table), $rows->find($table, $key)['cells'])]]);
    }

    public function destroy(Request $request, Database $database, string $table): JsonResponse
    {
        $browser = Browser::for($request->user(), $database);
        $keys = $request->has('keys')
            ? $request->validate(['keys' => ['required', 'array', 'min:1', 'max:500'], 'keys.*' => ['string']])['keys']
            : [self::key($request, $browser, $table)];

        return response()->json(['deleted' => (new Rows($browser))->delete($table, $keys)]);
    }

    public function query(Request $request, Database $database): JsonResponse
    {
        $data = $request->validate(['sql' => ['required', 'string', 'max:1000000'], 'limit' => ['nullable', 'integer', 'min:1'], 'read_only' => ['nullable', 'boolean']]);
        set_time_limit(600);
        $readOnly = $request->boolean('read_only') || ! $request->user()->tokenCan('write');
        $results = (new Console(Browser::for($request->user(), $database)))->run($data['sql'], readOnly: $readOnly, limit: isset($data['limit']) ? (int) $data['limit'] : null);
        SqlController::audit($database, $results);
        $failed = array_any($results, fn (array $result): bool => $result['error'] !== null);

        return response()->json(['data' => array_map(fn (array $result): array => [
            'verb' => Statements::verb($result['sql']),
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'more' => $result['more'],
            'affected' => $result['affected'],
            'seconds' => round($result['seconds'], 4),
            'error' => $result['error'],
        ], $results)] + ($failed ? ['message' => array_last($results)['error']] : []), $failed ? 422 : 200);
    }

    public function export(Request $request, Database $database, BackupDownload $download): Response
    {
        return $download->database(Browser::for($request->user(), $database), $request->boolean('anonymize'));
    }

    /** The same, written by a worker: for the large ones. */
    public function prepare(Request $request, Database $database, Tasks $tasks): JsonResponse
    {
        $request->validate(['anonymize' => ['nullable', 'boolean']]);
        $anonymize = $request->boolean('anonymize') || Browser::for($request->user(), $database)->masked();
        Audit::action('databases.exported', $database, ['anonymized' => $anonymize]);

        return response()->json(['task' => $tasks->download($database, $anonymize, $request->user())->toApi()], 202);
    }

    public function anonymization(Request $request, Database $database): JsonResponse
    {
        $plan = Browser::for($request->user(), $database)->anonymizer()->plan();

        return response()->json(['data' => [
            'locale' => $database->mask_locale,
            'tables' => (object) array_map(fn (array $columns): array => array_map(fn (array $column): array => [
                'column' => $column['name'], 'becomes' => $column['formatter'], 'chosen' => $column['chosen'], 'default' => $column['default'], 'follows' => $column['follows'],
            ], $columns), $plan),
        ]]);
    }

    /** `{"locale": "it_IT", "tables": {"customers": {"tax_code": "taxId", "note": null}}}`; null goes back to the default. */
    public function setAnonymization(Request $request, Database $database, MaskRules $rules): JsonResponse
    {
        $data = $request->validate([
            'locale' => ['nullable', 'string', 'in:'.implode(',', array_keys(Catalog::locales()))],
            'tables' => ['nullable', 'array'], 'tables.*' => ['array'], 'tables.*.*' => ['nullable', 'string', 'max:64'],
        ]);
        if (isset($data['locale'])) {
            $database->update(['mask_locale' => $data['locale']]);
        }
        $rules->set($database, $data['tables'] ?? []);

        return $this->anonymization($request, $database->refresh());
    }

    /**
     * @param  array<string, array<string, mixed>>  $columns
     * @param  array<string, array<string, mixed>>  $cells
     * @return array<string, mixed>
     */
    private static function values(array $columns, array $cells): array
    {
        $values = [];
        foreach ($cells as $name => $cell) {
            $values[$name] = $cell['bytes'] !== null ? $cell['value'] : Export::typed($columns[$name], $cell['value']);
        }

        return $values;
    }

    /** @return array<string, mixed> `values`: {"name": "Ada", "created_at": {"function": "now"}, "tags": ["a"]} */
    private static function input(Request $request): array
    {
        $values = $request->validate(['values' => ['required', 'array', 'min:1']])['values'];
        // As it was sent: the framework turns empty texts into NULL.
        $sent = json_decode((string) $request->getContent(), true)['values'] ?? $values;

        return array_map(fn (mixed $value): mixed => is_array($value) && ! (count($value) === 1 && is_string($value['function'] ?? null)) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value, (array) $sent);
    }

    /** `key` as the API gives it, or the primary key: {"where": {"id": 7}}. */
    private static function key(Request $request, Browser $browser, string $table): string
    {
        $data = $request->validate(['key' => ['required_without:where', 'string'], 'where' => ['array']]);
        if (isset($data['key'])) {
            return $data['key'];
        }

        $identity = $browser->schema()->identity($table);
        $where = array_map(fn (mixed $value): string => (string) $value, array_filter($data['where'] ?? [], is_scalar(...)));
        abort_if($identity === [] || array_diff($identity, array_keys($where)) !== [] || array_diff(array_keys($where), $identity) !== [], 422, 'The row is found by its key: '.(implode(', ', $identity) ?: 'this table has none').'.');

        return RowKey::encode(array_merge(array_flip($identity), $where));
    }
}
