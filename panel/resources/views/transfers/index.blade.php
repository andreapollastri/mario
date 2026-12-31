@extends('layouts.transfers', ['section' => 'transfers'])

@section('sub', 'Copy a database from another MariaDB or MySQL server, or to one: once, or again and again.')

@section('transfers')
@include('partials.running')

@if ($servers === [])
    <section class="card empty">
        <h3>First, the other server</h3>
        <p>Add the MariaDB or MySQL server to copy from or to. Mario tries it at once, and lists its databases.</p>
        <a href="{{ route('connections.create', ['provider' => 'mariadb']) }}" class="btn btn-primary">Add a server</a>
    </section>
@else
    <section class="card transfer-choices" aria-label="New transfer">
        <a href="{{ route('transfers.create') }}">
            <strong><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/></svg>Import</strong>
            <span>From another server to this one. Fills a new database, or replaces what one holds.</span>
        </a>
        <a href="{{ route('transfers.create', ['direction' => 'export']) }}">
            <strong><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 15V3m-5 5 5-5 5 5M4 15v5h16v-5"/></svg>Export</strong>
            <span>From this server to another. Tables with the same name there are replaced.</span>
        </a>
        <a href="{{ route('mirrors.create') }}">
            <strong><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 10a8 8 0 0 1 14-4l2 3m0-5v5h-5m5 5a8 8 0 0 1-14 4l-2-3m0 5v-5h5"/></svg>Mirror</strong>
            <span>A copy here that nobody can write to. It refreshes itself, and keeps its history.</span>
        </a>
    </section>
@endif

@if ($syncs->isNotEmpty())
<section class="card" id="syncs">
    <div class="card-head"><h2>Recurring <span class="count">{{ $syncs->count() }}</span></h2></div>
    @foreach ($syncs as $sync) @include('transfers.sync') @endforeach
</section>
@endif

<section class="card card-flush" id="runs">
    <div class="card-head">
        <h2>Latest transfers</h2>
        @if ($tasks->isNotEmpty())<a class="btn btn-sm" href="{{ route('tasks.index', ['group' => 'transfers']) }}#done">All of them</a>@endif
    </div>
    @if ($tasks->isEmpty())<div class="empty"><p>Nothing yet. What you import and export shows here, with how it went.</p></div>
    @else @include('tasks.table') @endif
</section>

@include('partials.how', ['title' => 'How transfers work', 'steps' => [
    'Read' => 'Mario reads the whole database from its server, all at the same moment. Whoever uses it keeps working.',
    'Save what is there' => 'Importing over a database that holds something, Mario copies it first. The copy stays among its backups for '.\App\Copies\Replacement::SAFETY_DAYS.' days.',
    'Write' => 'Import: the database here becomes what the other one is, and tables that are not there any more go. Export: tables with the same name are replaced, the others stay.',
    'Again, if you want' => 'A recurring transfer does the same each time, over what the last one wrote. If it fails, it is tried again after 10 and after 30 minutes.',
], 'note' => 'Want a copy that keeps yesterday too, or without personal data? That is a mirror. A file on S3 or SFTP? That is a backup with a destination.'])
@endsection
