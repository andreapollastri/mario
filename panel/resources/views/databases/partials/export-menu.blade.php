{{-- The database as a file. Needs $database and $browser. --}}
<details class="menu">
    <summary class="btn">Export</summary>
    <div class="menu-panel">
        @unless ($browser->masked())<a href="{{ route('databases.export', $database) }}" class="menu-item">SQL, compressed</a>@endunless
        <a href="{{ route('databases.export', [$database, 'anonymize' => 1]) }}" class="menu-item">SQL, without personal data</a>
    </div>
</details>
