<?php

namespace App\Http\Controllers;

use App\Browser\Browser;
use App\Metrics\DatabaseMetrics;
use App\Models\Database;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class UsageController extends Controller
{
    public function show(Request $request, Database $database, DatabaseMetrics $metrics): View
    {
        $range = array_key_exists((string) $request->query('range'), DatabaseMetrics::RANGES) ? (string) $request->query('range') : '24h';
        $tables = Browser::for($request->user(), $database)->schema()->tables();
        uasort($tables, fn (array $a, array $b): int => $b['size'] <=> $a['size']);

        return view('databases.monitor.usage', [
            'database' => $database,
            'role' => $request->user()->roleIn($database),
            'section' => 'usage',
            'range' => $range,
            'metrics' => $metrics->series($database->name, $range, Carbon::now()),
            'largest' => array_slice(array_filter($tables, fn (array $table): bool => $table['kind'] === 'table'), 0, 8),
        ]);
    }
}
