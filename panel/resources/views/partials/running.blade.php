{{-- What is running on a database, followed by app.js. Needs $running. --}}
@foreach ($running as $task)
    <section class="card task-live" data-task="{{ $task->id }}" data-reload>
        <div class="card-head">
            <h2>{{ $task->kindLabel() }} @include('partials.task-badge')</h2>
            <a href="{{ route('tasks.show', $task) }}" class="btn btn-sm">Details</a>
        </div>
        <p class="muted text-sm" data-task-step>{{ $task->step ?? 'Waiting for its turn' }}</p>
        <span @class(['progress', 'is-indeterminate' => $task->percent() === null])><span class="progress-fill" data-task-fill style="width: {{ $task->percent() ?? 35 }}%"></span></span>
        <p class="meter-caption"><span data-task-bytes>{{ $task->progressLabel() }}</span><span data-task-percent>{{ $task->percent() === null ? '' : $task->percent().'%' }}</span></p>
    </section>
@endforeach
