@extends('layouts.database', ['tab' => 'access'])

@use('App\MariaDb\Scope')
@use('App\Access\DatabaseRole')

@section('database')
<form method="POST" action="{{ route('access.update', $database) }}" class="card">
    @csrf @method('PUT')
    <h2>Addresses</h2>
    <p class="card-sub">MariaDB checks where a connection comes from before it looks at the password. This holds for every user of {{ $database->name }}.</p>
    <div class="form-grid">
        @include('databases.partials.access-fields', ['access' => $database->access, 'networks' => $database->networks->map(fn ($network) => $network->network.($network->note ? '  # '.$network->note : ''))->implode("\n")])
    </div>
    <div class="form-actions"><button type="submit" class="btn btn-primary">Save</button></div>
</form>

<section class="card card-flush">
    <div class="card-head">
        <h2>Database users <span class="count">{{ $grants->count() + $everywhere->count() }}</span></h2>
        <button type="button" class="btn btn-sm" data-toggle="#add-user" aria-expanded="{{ $errors->hasAny(['name', 'password', 'existing']) ? 'true' : 'false' }}">Add a user</button>
    </div>
    <form method="POST" action="{{ route('access.users.store', $database) }}" class="card-inset" id="add-user" @unless ($errors->hasAny(['name', 'password', 'existing'])) hidden @endunless>
        @csrf
        <div class="form-grid">
            @if ($others->isNotEmpty())
            <div class="field"><label for="existing">User</label><select id="existing" name="existing"><option value="">A new one</option>@foreach ($others as $name)<option value="{{ $name }}" @selected(old('existing') === $name)>{{ $name }}</option>@endforeach</select></div>
            @endif
            <div class="field" @if ($others->isNotEmpty()) data-show-if="existing=" @endif><label for="user-name">Name</label><input type="text" id="user-name" name="name" value="{{ old('name') }}" class="input-mono" maxlength="32" placeholder="{{ $database->name }}_app" autocomplete="off" autocapitalize="none" spellcheck="false">@error('name') <p class="field-error">{{ $message }}</p> @enderror</div>
            <div class="field"><label for="scope">It can</label><select id="scope" name="scope">@foreach (array_reverse(Scope::cases()) as $scope)<option value="{{ $scope->value }}" @selected(old('scope') === $scope->value)>{{ $scope->label() }} — {{ $scope->description() }}</option>@endforeach</select></div>
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Add</button></div>
    </form>
    @if ($grants->isEmpty() && $everywhere->isEmpty())
        <div class="empty"><p>No application can sign in to this database yet.</p></div>
    @else
    <div class="table-wrap"><table>
        <thead><tr><th>User</th><th>It can</th><th class="hide-sm">Works elsewhere</th><th class="col-actions"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
        @foreach ($grants as $grant)
            <tr>
                <td><a href="{{ route('db-users.show', $grant->dbUser) }}" class="cell-main mono">{{ $grant->dbUser->name }}</a> @if ($grant->dbUser->locked)<span class="badge badge-warn">locked</span>@endif @if ($grant->dbUser->note)<span class="cell-sub">{{ $grant->dbUser->note }}</span>@endif</td>
                <td><form method="POST" action="{{ route('access.users.update', [$database, $grant->dbUser]) }}" class="inline-form">@csrf @method('PUT')<select name="scope" class="input-sm" aria-label="What {{ $grant->dbUser->name }} can do" data-submit-on-change>@foreach (Scope::cases() as $scope)<option value="{{ $scope->value }}" @selected($grant->scope === $scope->value) title="{{ $scope->description() }}">{{ $scope->label() }}</option>@endforeach</select><noscript><button class="btn btn-xs">Save</button></noscript></form></td>
                <td class="muted text-sm hide-sm">{{ $grant->dbUser->grants_count > 1 ? 'on '.($grant->dbUser->grants_count - 1).' more '.Str::plural('database', $grant->dbUser->grants_count - 1) : 'no' }}</td>
                <td class="col-actions"><form method="POST" action="{{ route('access.users.destroy', [$database, $grant->dbUser]) }}" class="inline-form" data-confirm="{{ $grant->dbUser->name }} cannot use {{ $database->name }} any more. The user itself stays." data-confirm-title="Take {{ $grant->dbUser->name }} out?" data-confirm-label="Take out" data-confirm-danger>@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost">Take out</button></form></td>
            </tr>
        @endforeach
        @foreach ($everywhere as $user)
            <tr><td><span class="mono">{{ $user->name }}</span><span class="cell-sub">reaches every database</span></td><td class="text-sm">{{ Scope::from($user->all_scope)->label() }}</td><td class="muted text-sm hide-sm">everywhere</td><td></td></tr>
        @endforeach
        </tbody>
    </table></div>
    @endif
</section>

<section class="card">
    <div class="card-head"><h2>People in the panel <span class="count">{{ $database->members->count() }}</span></h2>@if (auth()->user()->isAdmin())<a href="{{ route('users.index') }}" class="btn btn-sm btn-ghost">Users</a>@endif</div>
    @forelse ($database->members as $member)
        <div class="fact-row"><span><strong>{{ $member->name }}</strong><small>{{ $member->email }}</small></span><span class="badge badge-muted">{{ DatabaseRole::from($member->pivot->role)->label() }}</span></div>
    @empty <p class="muted text-sm">Admins only. {{ auth()->user()->isAdmin() ? 'Assign it to somebody from the page of a user.' : '' }}</p> @endforelse
</section>
@endsection
