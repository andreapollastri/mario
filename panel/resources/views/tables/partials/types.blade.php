<datalist id="types">@foreach (\App\Browser\Structure::TYPES as $group => $types)@foreach ($types as $type)<option value="{{ $type }}">{{ $group }}</option>@endforeach @endforeach</datalist>
