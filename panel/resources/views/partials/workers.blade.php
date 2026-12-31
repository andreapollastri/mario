{{-- Said only when it is a problem: the processes that do what takes time are not there. --}}
@if (! app(\App\Tasks\Workers::class)->working())
    <div class="notice notice-warn notice-top" role="alert">
        <strong>Nothing starts at the moment: no worker is running.</strong>
        @if (auth()->user()->isAdmin()) Backups, restores, mirrors and transfers wait in line, and none is lost. @if (request()->routeIs('workers.show')) If “Start the workers” does not help, look on the server: <code>sudo mario workers</code>. @else<a href="{{ route('workers.show') }}">Start them</a>.@endif
        @else What you ask for waits in line, and is not lost. Tell an administrator. @endif
    </div>
@endif
