@use('App\MariaDb\Scope')

{{-- Each database with what the user can do in it. Needs $databases (names) and $chosen (name => scope). --}}
@if ($databases === [])<p class="muted text-sm">There are no databases yet.</p>
@else
<div class="grant-list">
    @foreach ($databases as $name)
        <label class="grant-row"><span><strong class="mono">{{ $name }}</strong></span><select name="databases[{{ $name }}]" class="input-sm"><option value="">No access</option>@foreach (Scope::cases() as $scope)<option value="{{ $scope->value }}" title="{{ $scope->description() }}" @selected((old('databases')[$name] ?? $chosen[$name] ?? null) === $scope->value)>{{ $scope->label() }}</option>@endforeach</select></label>
    @endforeach
</div>
<details class="explain" style="margin-top:.7rem"><summary>What each one allows</summary><ul>@foreach (Scope::cases() as $scope)<li><strong>{{ $scope->label() }}</strong> — {{ $scope->description() }}</li>@endforeach</ul></details>
@endif
@error('databases') <p class="field-error">{{ $message }}</p> @enderror
