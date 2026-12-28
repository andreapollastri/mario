@extends('layouts.database', ['tab' => 'sql'])

@section('database')
<div class="data-shell">
    <aside class="table-list" aria-label="Tables">
        <input type="search" class="input-sm" placeholder="Tables…" aria-label="Filter tables" data-filter-list="#outline">
        <nav id="outline">
            @foreach ($outline as $table => $columns)
                <details class="outline" data-filter-value="{{ $table }}">
                    <summary><button type="button" class="link-btn mono" data-insert="{{ $table }}" title="Put it in the query">{{ $table }}</button></summary>
                    @foreach ($columns as $column)<button type="button" class="outline-column mono" data-insert="{{ $column }}">{{ $column }}</button>@endforeach
                </details>
            @endforeach
        </nav>
    </aside>
    <div class="data-main">
        <form method="POST" action="{{ route('sql.run', $database) }}" class="card sql-card" data-sql-form>
            @csrf
            <textarea name="sql" class="sql-editor" rows="9" spellcheck="false" autocapitalize="none" autocomplete="off" aria-label="SQL" placeholder="SELECT * FROM …" data-sql data-words="{{ json_encode($outline, JSON_UNESCAPED_UNICODE) }}">{{ old('sql', $sql) }}</textarea>
            @error('sql') <p class="field-error">{{ $message }}</p> @enderror
            <div class="sql-bar">
                <button type="submit" class="btn btn-primary">Run <kbd>Ctrl ↵</kbd></button>
                <button type="submit" name="explain" value="1" class="btn">Explain</button>
                <button type="button" class="btn btn-ghost" data-dialog-open="#save-query">Save</button>
                <span class="muted text-sm">{{ $browser->writes() ? ($browser->owns() ? 'You can change rows and tables.' : 'You can change rows, not tables.') : 'Read only: nothing here can change the data.' }}</span>
            </div>
        </form>

        @if ($queries->isNotEmpty())
        <div class="stack saved-queries">
            <span class="muted text-sm">Saved</span>
            @foreach ($queries as $query)
                <span class="saved-query"><a href="{{ route('sql.show', [$database, 'query' => $query->id]) }}">{{ $query->name }}</a><form method="POST" action="{{ route('queries.destroy', [$database, $query->id]) }}" class="inline-form" data-confirm="The query is forgotten; the data stays." data-confirm-title="Delete “{{ $query->name }}”?" data-confirm-label="Delete">@csrf @method('DELETE')<button type="submit" aria-label="Delete {{ $query->name }}">×</button></form></span>
            @endforeach
        </div>
        @endif

        @foreach ($results ?? [] as $i => $result)
            <section @class(['card', 'card-flush' => $result['columns'] !== []]) aria-label="Result {{ $i + 1 }}">
                <div class="card-head result-head">
                    <code>{{ Str::limit(preg_replace('/\s+/', ' ', $result['sql']), 160) }}</code>
                    <span class="muted text-sm">
                        @if ($result['error'] === null)
                            {{ $result['columns'] !== [] ? number_format(count($result['rows'])).($result['more'] ? '+' : '').' '.Str::plural('row', count($result['rows'])) : number_format((int) $result['affected']).' '.Str::plural('row', (int) $result['affected']).' changed' }} ·
                        @endif
                        {{ $result['seconds'] < 1 ? round($result['seconds'] * 1000).' ms' : round($result['seconds'], 2).' s' }}
                    </span>
                </div>
                @if ($result['error'] !== null)
                    <div class="flash flash-err" role="alert"><span>{{ $result['error'] }}</span></div>
                @elseif ($result['columns'] !== [])
                    <div class="table-wrap grid-wrap">
                    <table class="grid" id="result-{{ $i }}">
                        <thead><tr>@foreach ($result['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
                        <tbody>
                        @forelse ($result['rows'] as $row)
                            <tr>@foreach ($row as $value)<td>@if ($value === null)<span class="null">NULL</span>@elseif ($value === '')<span class="null">empty</span>@else<span>{{ Str::limit($value, 300) }}</span>@endif</td>@endforeach</tr>
                        @empty
                            <tr><td colspan="{{ count($result['columns']) }}" class="empty-row">No rows</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                    </div>
                    @if ($result['rows'] !== [])
                    <div class="card-foot"><button type="button" class="btn btn-sm" data-copy-table="#result-{{ $i }}">Copy</button>@if ($result['more'])<span class="muted text-sm">The first {{ number_format(count($result['rows'])) }} rows. Add a LIMIT, or export the table to have them all.</span>@endif</div>
                    @endif
                @endif
            </section>
        @endforeach
    </div>
</div>

<dialog id="save-query" aria-labelledby="save-query-title"><form method="POST" action="{{ route('queries.store', $database) }}" data-save-query>
    @csrf<input type="hidden" name="sql" value="{{ $sql }}">
    <div class="dialog-body"><h2 class="dialog-title" id="save-query-title">Save the query</h2><p>Only you see it.</p><div class="field" style="margin-top:1rem"><label for="query-name">Name</label><input type="text" id="query-name" name="name" maxlength="120" required list="query-names"><datalist id="query-names">@foreach ($queries as $query)<option value="{{ $query->name }}">@endforeach</datalist></div></div>
    <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></dialog>
@endsection
