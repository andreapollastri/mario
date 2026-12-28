<?php

namespace App\Http\Controllers;

use App\Anonymize\Catalog;
use App\Anonymize\MaskRules;
use App\Browser\Browser;
use App\Models\Database;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * What each column becomes when the data leaves without its personal values.
 */
class AnonymizationController extends Controller
{
    public function show(Request $request, Database $database): View
    {
        $plan = Browser::for($request->user(), $database)->anonymizer()->plan();
        $table = (string) $request->query('table', (string) array_find_key($plan, fn (array $columns): bool => array_any($columns, fn (array $column): bool => $column['formatter'] !== 'keep')));
        $locale = $database->mask_locale ?: Catalog::DEFAULT_LOCALE;

        return view('databases.anonymization', [
            'database' => $database,
            'role' => $request->user()->roleIn($database),
            'plan' => $plan,
            'table' => isset($plan[$table]) ? $table : (string) array_key_first($plan),
            'locale' => $locale,
            'locales' => Catalog::locales(),
            'options' => Catalog::options($locale),
        ]);
    }

    public function update(Request $request, Database $database, MaskRules $rules): RedirectResponse
    {
        $data = $request->validate(['table' => ['required', 'string', 'max:64'], 'columns' => ['required', 'array'], 'columns.*.name' => ['required', 'string', 'max:64'], 'columns.*.formatter' => ['nullable', 'string', 'max:64']]);
        $rules->set($database, [$data['table'] => array_column($data['columns'], 'formatter', 'name')]);

        return redirect()->route('anonymization.show', [$database, 'table' => $data['table']])->with('status', "{$data['table']} saved.");
    }

    public function locale(Request $request, Database $database): RedirectResponse
    {
        $locale = $request->validate(['locale' => ['required', Rule::in(array_keys(Catalog::locales()))], 'table' => ['nullable', 'string']])['locale'];
        $database->update(['mask_locale' => $locale]);

        return redirect()->route('anonymization.show', array_filter([$database, 'table' => $request->input('table')]))->with('status', 'Names, addresses and codes now come from '.(Catalog::locales()[$locale] ?? $locale).'.');
    }
}
