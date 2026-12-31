{{-- The database as a file, written in the background. Needs $database and $browser. --}}
<details class="menu">
    <summary class="btn">Export</summary>
    <div class="menu-panel">
        <form method="POST" action="{{ route('databases.export', $database) }}">@csrf
            @unless ($browser->masked())<button type="submit" class="menu-item">SQL, compressed</button>@endunless
            <button type="submit" name="anonymize" value="1" class="menu-item">SQL, without personal data</button>
        </form>
    </div>
</details>
