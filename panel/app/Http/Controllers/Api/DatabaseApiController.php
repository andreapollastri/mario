<?php

namespace App\Http\Controllers\Api;

use App\Access\DbUsers;
use App\Copies\PlanInput;
use App\Http\Controllers\Controller;
use App\MariaDb\Databases;
use App\MariaDb\Scope;
use App\Metrics\DatabaseMetrics;
use App\Models\BackupPlan;
use App\Models\Database;
use App\Models\DbGrant;
use App\Support\DatabaseInput;
use App\Tasks\Tasks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Throwable;

class DatabaseApiController extends Controller
{
    public function __construct(private Databases $databases) {}

    public function index(Request $request): JsonResponse
    {
        $only = $request->user()->currentAccessToken()->databases ?? null;
        $databases = $request->user()->visibleDatabases()->with('networks')->when($only !== null, fn ($query) => $query->whereIn('name', $only))->orderBy('name')->get();

        return response()->json(['data' => $databases->map(fn (Database $database): array => DatabaseInput::present($database))->values()]);
    }

    public function show(Database $database): JsonResponse
    {
        return response()->json(['data' => DatabaseInput::present($database->load('networks'))]);
    }

    public function store(Request $request): JsonResponse
    {
        $database = $this->databases->create(DatabaseInput::create($request), $request->user());

        return response()->json(['data' => DatabaseInput::present($database->load('networks'))], 201);
    }

    /**
     * Everything an application needs, in one call: the database, a user for it, the addresses it comes
     * from, backups every night. Returns what to put in its configuration.
     */
    public function provision(Request $request, DbUsers $users): JsonResponse
    {
        $input = DatabaseInput::create($request);
        $request->validate(['user' => ['nullable', 'array'], 'user.scope' => ['nullable', Rule::enum(Scope::class)], 'backups' => ['nullable', 'boolean']]);

        $userInput = $request->input('user', []) + ['name' => mb_substr($input['name'], 0, 32)];
        $scope = $userInput['scope'] ?? Scope::Full->value;
        unset($userInput['scope'], $userInput['databases'], $userInput['all_scope']);
        $rules = DbUsers::rules();
        validator(['user' => $userInput], array_combine(array_map(fn (string $key): string => 'user.'.$key, array_keys($rules)), $rules))->validate();

        $database = $this->databases->create($input, $request->user());
        try {
            [$user, $password] = $users->create(['databases' => [$database->name => $scope]] + $userInput, $request->user());
        } catch (Throwable $e) {
            $this->databases->drop($database);

            throw $e;
        }
        if ($request->boolean('backups', true)) {
            $database->plan()->create(['rules' => BackupPlan::DEFAULT_RULES, 'enabled' => true, 'keep_local' => true]);
        }

        $connection = DbUsers::connection($user, $password) + ['database' => $database->name];

        return response()->json(['data' => [
            'database' => DatabaseInput::present($database->load('networks')),
            'user' => $users->present($user, $request->user()),
            'connection' => $connection,
            'env' => [
                'DB_CONNECTION' => 'mariadb', 'DB_HOST' => $connection['host'], 'DB_PORT' => $connection['port'],
                'DB_DATABASE' => $connection['database'], 'DB_USERNAME' => $connection['username'], 'DB_PASSWORD' => $connection['password'],
            ] + ($user->require_tls ? ['MYSQL_ATTR_SSL_CA' => DbUsers::authority()] : []),
            'backup_plan' => PlanInput::present($database->plan),
        ]], 201);
    }

    public function update(Request $request, Database $database): JsonResponse
    {
        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:255'], 'size_limit' => ['sometimes', 'nullable', 'integer', 'min:1048576']]);
        abort_if(array_key_exists('size_limit', $data) && ! $request->user()->isAdmin(), 403, 'Only admins set the size limit.');
        $database->update($data);
        $this->databases->measure($database);

        return $this->show($database->refresh());
    }

    /** `?backup=1` makes a last copy first; the database goes when the task it returns is done. */
    public function destroy(Request $request, Database $database, Tasks $tasks): JsonResponse|Response
    {
        if ($request->boolean('backup')) {
            return response()->json(['task' => $tasks->drop($database, $request->user())->toApi()], 202);
        }
        $this->databases->drop($database);

        return response()->noContent();
    }

    public function duplicate(Request $request, Database $database, Tasks $tasks): JsonResponse
    {
        $data = $request->validate(['name' => DatabaseInput::name(), 'anonymize' => ['nullable', 'boolean']], DatabaseInput::messages());
        ['access' => $access, 'networks' => $networks] = DatabaseInput::access($request);
        $task = $tasks->copy($database, ['to' => $data['name'], 'anonymize' => $request->boolean('anonymize'), 'access' => $access, 'networks' => $networks], $request->user());

        return response()->json(['task' => $task->toApi()], 202);
    }

    public function usage(Request $request, Database $database, DatabaseMetrics $metrics): JsonResponse
    {
        $range = (string) $request->query('range', '24h');
        abort_unless(array_key_exists($range, DatabaseMetrics::RANGES), 422, 'The range is one of '.implode(', ', array_keys(DatabaseMetrics::RANGES)).'.');
        $series = $metrics->series($database->name, $range, Carbon::now());

        return response()->json(['data' => [
            'size' => $database->size,
            'range' => $range,
            'step' => $series['step'],
            'totals' => $series['totals'],
            'points' => array_map(fn (array $point): array => ['at' => Carbon::createFromTimestampUTC($point['t'])->toIso8601String()] + array_diff_key($point, ['t' => 1]), $series['points']),
        ]]);
    }

    public function access(Request $request, Database $database): JsonResponse
    {
        return response()->json(['data' => [
            'access' => $database->access,
            'networks' => $database->networks()->orderBy('network')->get()->map(fn ($network): array => ['network' => $network->network, 'note' => $network->note]),
            'users' => (object) $database->grants()->with('dbUser')->get()->mapWithKeys(fn (DbGrant $grant): array => [$grant->dbUser->name => $grant->scope])->all(),
            'panel_users' => $database->members()->get()->map(fn ($member): array => ['name' => $member->name, 'email' => $member->email, 'role' => $member->pivot->role]),
        ]]);
    }

    public function setAccess(Request $request, Database $database): JsonResponse
    {
        ['access' => $access, 'networks' => $networks] = DatabaseInput::access($request);
        $this->databases->setAccess($database, $access, $networks);

        return $this->access($request, $database->refresh());
    }
}
