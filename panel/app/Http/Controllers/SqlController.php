<?php

namespace App\Http\Controllers;

use App\Audit\Audit;
use App\Browser\Browser;
use App\Browser\Console;
use App\Browser\Statements;
use App\Models\Database;
use App\Models\SavedQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The SQL page: what somebody types runs with the rights of their role, for a limited time.
 */
class SqlController extends Controller
{
    public function show(Request $request, Database $database): View
    {
        $saved = is_numeric($request->query('query')) ? $this->queries($request, $database)->find((int) $request->query('query')) : null;

        return $this->page($request, $database, $saved->sql ?? (is_string($request->query('sql')) ? mb_substr($request->query('sql'), 0, 20_000) : ''));
    }

    public function run(Request $request, Database $database): View
    {
        $sql = (string) $request->validate(['sql' => ['required', 'string', 'max:1000000'], 'explain' => ['nullable', 'boolean']], ['sql.required' => 'Type a statement.'])['sql'];
        set_time_limit(600);
        $results = (new Console(Browser::for($request->user(), $database)))->run($sql, $request->boolean('explain'));
        self::audit($database, $results, $request->boolean('explain'));

        return $this->page($request, $database, $sql, $results);
    }

    public function store(Request $request, Database $database): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'sql' => ['required', 'string', 'max:60000']]);
        $query = SavedQuery::query()->updateOrCreate(['database_id' => $database->id, 'user_id' => $request->user()->id, 'name' => $data['name']], ['sql' => $data['sql']]);

        return redirect()->route('sql.show', [$database, 'query' => $query->id])->with('status', 'Query saved.');
    }

    public function destroy(Request $request, Database $database, int $query): RedirectResponse
    {
        $this->queries($request, $database)->findOrFail($query)->delete();

        return redirect()->route('sql.show', $database)->with('status', 'Query deleted.');
    }

    /**
     * What changed something goes in the audit log, without its values.
     *
     * @param  list<array<string, mixed>>  $results
     */
    public static function audit(Database $database, array $results, bool $explain = false): void
    {
        $changes = $explain ? [] : array_filter($results, fn (array $result): bool => $result['error'] === null && $result['sql'] !== '' && Statements::changes($result['sql']));

        foreach (array_slice(array_values($changes), 0, 20) as $result) {
            Audit::action('sql.executed', $database, ['sql' => Statements::redact($result['sql']), 'rows' => $result['affected']]);
        }
        if (count($changes) > 20) {
            Audit::action('sql.executed', $database, ['sql' => '… and '.(count($changes) - 20).' more statements']);
        }
    }

    /** @param  list<array<string, mixed>>|null  $results */
    private function page(Request $request, Database $database, string $sql, ?array $results = null): View
    {
        $browser = Browser::for($request->user(), $database);

        return view('databases.sql', [
            'browser' => $browser, 'database' => $database, 'role' => $browser->role,
            'outline' => array_map(fn (array $table): array => array_column($table['columns'], 'name'), $browser->schema()->outline()),
            'queries' => $this->queries($request, $database)->orderBy('name')->get(),
            'sql' => $sql, 'results' => $results, 'explained' => $request->boolean('explain'),
        ]);
    }

    /** @return Builder<SavedQuery> */
    private function queries(Request $request, Database $database)
    {
        return SavedQuery::query()->where('database_id', $database->id)->where('user_id', $request->user()->id);
    }
}
