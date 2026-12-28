@use('App\Models\Database')

{{-- From where a database can be reached. Needs $access, $networks (text) and $ip. --}}
<div class="field field-wide">
    <span class="field-label">It can be reached from</span>
    <fieldset class="seg">
        <label class="seg-option"><input type="radio" name="access" value="list" @checked(old('access', $access) === Database::ACCESS_LIST)><strong>These addresses</strong><span>Anyone else is turned away by MariaDB itself, before the password.</span></label>
        <label class="seg-option"><input type="radio" name="access" value="none" @checked(old('access', $access) === Database::ACCESS_NONE)><strong>Only this server</strong><span>Applications that run here. Nobody from outside.</span></label>
        <label class="seg-option"><input type="radio" name="access" value="any" @checked(old('access', $access) === Database::ACCESS_ANY)><strong>Anywhere</strong><span>Only the passwords protect it. For addresses that keep changing.</span></label>
    </fieldset>
</div>
<div class="field field-wide" data-show-if="access=list">
    <label for="networks">Addresses and networks <span class="muted text-sm">— one on each line, a note after #</span></label>
    <textarea id="networks" name="networks" class="input-mono" rows="5" spellcheck="false" placeholder="203.0.113.7  # web server&#10;198.51.100.0/24  # office&#10;2001:db8:1:2::/64">{{ old('networks', $networks) }}</textarea>
    @error('networks') <p class="field-error">{{ $message }}</p> @enderror
    @if ($ip && ! in_array($ip, ['127.0.0.1', '::1'], true))
        <p class="field-hint">You are at <code>{{ $ip }}</code>. <button type="button" class="link-btn" data-append-to="#networks" data-append="{{ $ip }}  # {{ auth()->user()->name }}">Add it</button></p>
    @endif
</div>
