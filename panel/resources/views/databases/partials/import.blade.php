{{-- A dump that takes the place of what the database holds. Needs $database and $maxBytes. --}}
@use('App\Copies\Replacement')
@use('App\Support\Format')
<dialog id="import" aria-labelledby="import-title"><form method="POST" action="{{ route('databases.import', $database) }}" data-upload data-max="{{ $maxBytes }}">@csrf
    <div class="dialog-body"><h2 class="dialog-title" id="import-title">Import into {{ $database->name }}</h2>
        <p>A <code>.zip</code>, <code>.sql.gz</code> or <code>.sql</code> dump, up to {{ Format::bytes($maxBytes) }}. <strong>It takes the place of everything the database holds now.</strong></p>
        <p class="muted text-sm" style="margin-top:.5rem">What is there is copied first and kept for {{ Replacement::SAFETY_DAYS }} days, like the file you import. If the dump does not load, that copy goes back in by itself.</p>
        <div class="field" style="margin-top:1rem"><label for="import-file">File</label><input type="file" id="import-file" name="file" accept=".zip,.sql,.gz,application/zip,application/sql,application/gzip" required></div>
        <div class="field"><label for="import-confirm">Type <strong class="mono">{{ $database->name }}</strong> to replace what it holds</label><input type="text" id="import-confirm" name="confirm" class="input-mono" autocomplete="off" autocapitalize="none" spellcheck="false" required data-upload-confirm="{{ $database->name }}"></div>
        <div data-upload-progress hidden><span class="progress"><span class="progress-fill" data-upload-fill></span></span><p class="meter-caption"><span data-upload-text></span></p></div>
        <p class="field-error" data-upload-error role="alert" hidden></p>
    </div>
    <div class="dialog-actions"><button type="button" class="btn" data-dialog-close>Cancel</button><button type="submit" class="btn btn-danger">Import and overwrite</button></div>
</form></dialog>
