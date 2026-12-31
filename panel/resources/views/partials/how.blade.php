{{-- How something works, step by step. Closed until somebody wants to know. Needs $title and $steps: name => what happens. --}}
<details class="how card">
    <summary>{{ $title }}</summary>
    <ol class="how-steps">
        @foreach ($steps as $name => $text)<li><strong>{{ $name }}</strong><span>{{ $text }}</span></li>@endforeach
    </ol>
    @isset($note)<p class="field-hint">{{ $note }}</p>@endisset
</details>
