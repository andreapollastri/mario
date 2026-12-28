<?php

namespace App\Http\Controllers\Api;

use App\Access\Accounts;
use App\Access\DatabaseRole;
use App\Access\Role;
use App\Http\Controllers\Controller;
use App\Models\Database;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Accounts of the panel through the API: admins and users, and the databases of each user.
 */
class UserApiController extends Controller
{
    public function __construct(private Accounts $accounts) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => User::query()->orderBy('id')->get()->map(fn (User $user) => Accounts::present($user))->values()]);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => Accounts::present($user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')],
            'role' => ['required', Rule::in(Role::all())],
            'password' => [Rule::requiredIf(! $request->boolean('send_link')), 'nullable', 'string', Password::default()],
            'send_link' => ['nullable', 'boolean'],
            ...$this->databaseRules('nullable'),
        ]);
        $this->refuseUnknown($input['databases'] ?? []);

        $user = $this->accounts->create($input, $request->user());
        $linkSent = $request->boolean('send_link') ? $this->accounts->sendLink($user) : null;

        return response()->json(['data' => Accounts::present($user) + ($linkSent === null ? [] : ['link_sent' => $linkSent])], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $input = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->getKey())],
            'role' => ['sometimes', Rule::in(Role::all())],
            'password' => ['sometimes', 'nullable', 'string', Password::default()],
            ...$this->databaseRules('sometimes'),
        ]);
        $this->refuseUnknown($input['databases'] ?? []);
        $this->accounts->update($user, $input, $request->user());

        return response()->json(['data' => Accounts::present($user->refresh())]);
    }

    /**
     * Give exactly these databases: `{"databases": {"shop": "manager", "blog": "viewer"}}`.
     */
    public function databases(Request $request, User $user): JsonResponse
    {
        $input = $request->validate($this->databaseRules('present'));

        if ($user->isAdmin()) {
            return response()->json(['message' => 'An admin reaches every database: databases are given to users.'], 422);
        }

        $this->refuseUnknown($input['databases'] ?? []);
        $this->accounts->setDatabases($user, $input['databases'] ?? []);

        return response()->json(['data' => Accounts::present($user)]);
    }

    public function resetLink(User $user): JsonResponse
    {
        return $this->accounts->sendLink($user)
            ? response()->json(['message' => "A link to set a new password was sent to {$user->email}."])
            : response()->json(['message' => 'The link could not be sent: check the email settings of the panel.'], 502);
    }

    public function destroy(Request $request, User $user): Response
    {
        $this->accounts->delete($user, $request->user());

        return response()->noContent();
    }

    /** @return array<string, list<mixed>> */
    private function databaseRules(string $presence): array
    {
        return [
            'databases' => [$presence, 'array'],
            'databases.*' => [Rule::in(DatabaseRole::values())],
        ];
    }

    /** @param  array<string, string>  $databases */
    private function refuseUnknown(array $databases): void
    {
        $unknown = array_diff(array_map(strval(...), array_keys($databases)), Database::query()->whereIn('name', array_keys($databases))->pluck('name')->all());

        if ($unknown !== []) {
            throw ValidationException::withMessages(['databases' => 'No such database: '.implode(', ', $unknown).'.']);
        }
    }
}
