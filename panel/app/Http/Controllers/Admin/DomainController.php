<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Models\SsoProvider;
use App\Services\MarioDomains;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

/**
 * Settings → Domains: the domains of MariaDB and of the panel, for admins, who confirm it is them
 * before getting here.
 */
class DomainController extends Controller
{
    /** The form field of each site. */
    private const array FIELDS = [MarioDomains::DATABASE => 'database_domain', MarioDomains::PANEL => 'panel_domain'];

    public function __construct(private MarioDomains $domains) {}

    public function show(): View
    {
        $managed = $this->domains->managed();
        $state = $this->domains->status() ?? [];
        $change = is_array($state['change'] ?? null) ? $state['change'] : [];

        return view('admin.domains', [
            'managed' => $managed,
            'database' => $this->site(MarioDomains::DATABASE, 'https://'.config('mario.engine.public_host')),
            'panel' => $this->site(MarioDomains::PANEL, (string) config('app.url')),
            'state' => $state,
            'running' => ($state['status'] ?? null) === 'running',
            'moved' => [
                MarioDomains::DATABASE => $this->move($change, MarioDomains::DATABASE),
                MarioDomains::PANEL => $this->move($change, MarioDomains::PANEL),
            ],
            'panelUrl' => $this->panelUrl($state),
            'hasProviders' => SsoProvider::usable()->isNotEmpty(),
            'callbackPattern' => str_replace('provider-name', '{name}', route('sso.callback', ['provider' => 'provider-name'])),
        ]);
    }

    /**
     * What the page follows while a change runs. It reads the file the root tool writes: this
     * address stops answering the moment the panel moves, and `panel_url` is where it went.
     */
    public function status(): JsonResponse
    {
        $state = $this->domains->state();

        return response()->json([
            'running' => ($state['status'] ?? null) === 'running',
            'status' => $state['status'] ?? null,
            'message' => $state['message'] ?? null,
            'log' => array_values((array) ($state['log'] ?? [])),
            'panel_url' => $this->panelUrl($state),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'database_domain' => ['nullable', 'string', 'max:255'],
            'panel_domain' => ['nullable', 'string', 'max:255'],
        ]);

        if (! $this->domains->managed()) {
            return redirect()->route('domains.show')->withErrors(['domains' => 'The domains are set on the server, where Mario was installed.']);
        }

        $moves = [];
        $after = [];
        $same = null;

        foreach (self::FIELDS as $which => $field) {
            $site = $this->domains->site($which);
            $domain = MarioDomains::clean($input[$field] ?? null);
            $after[$which] = $site['domain'];

            if ($domain === '') {
                continue;
            }

            if (! MarioDomains::valid($domain)) {
                throw ValidationException::withMessages([$field => "“{$domain}” is not a domain name: use one like ".($which === MarioDomains::DATABASE ? 'db' : 'panel').'.example.com.']);
            }

            if ($domain === $site['domain']) {
                $same ??= $field;

                continue;
            }

            if (! $site['managed']) {
                throw ValidationException::withMessages([$field => 'Mario does not manage this domain on this server: it is set in its web server.']);
            }

            $moves[$which] = ['from' => $site['domain'], 'to' => $domain];
            $after[$which] = $domain;
        }

        if ($moves === []) {
            throw ValidationException::withMessages($same !== null
                ? [$same => 'Nothing to change: it answers on that domain already.']
                : ['database_domain' => 'Type the new domain.']);
        }

        if ($after[MarioDomains::DATABASE] === $after[MarioDomains::PANEL]) {
            throw ValidationException::withMessages([self::FIELDS[array_key_first($moves)] => 'The databases and the panel need a domain each.']);
        }

        try {
            $this->domains->change($moves[MarioDomains::DATABASE]['to'] ?? null, $moves[MarioDomains::PANEL]['to'] ?? null);
        } catch (RuntimeException $e) {
            return redirect()->route('domains.show')->withInput()->withErrors(['domains' => 'The domains were not changed: '.rtrim($e->getMessage(), '.').'.']);
        }

        Audit::action('domains.change-started', null, $moves);

        return redirect()->route('domains.show')->with('status', 'The change has started: Mario gets the certificate of the new domain, then switches.');
    }

    /**
     * A site as the page shows it: what the root tool says, or the address the panel is configured with.
     *
     * @return array{domain: string, managed: bool, reason: string}
     */
    private function site(string $which, string $configuredUrl): array
    {
        $site = $this->domains->site($which);

        if ($site['domain'] === '') {
            $site['domain'] = (string) parse_url($configuredUrl, PHP_URL_HOST);
        }

        return $site;
    }

    /**
     * @param  array<string, mixed>  $change
     * @return array{from: string, to: string}|null
     */
    private function move(array $change, string $which): ?array
    {
        $move = $change[$which] ?? null;

        return is_array($move) && is_string($move['from'] ?? null) && is_string($move['to'] ?? null)
            ? ['from' => $move['from'], 'to' => $move['to']]
            : null;
    }

    /**
     * This page on the domain the panel is moving to, or has just moved to.
     *
     * @param  array<string, mixed>  $state
     */
    private function panelUrl(array $state): ?string
    {
        $to = $state['change'][MarioDomains::PANEL]['to'] ?? null;

        if (! is_string($to) || ! MarioDomains::valid($to) || ! in_array($state['status'] ?? null, ['running', 'ok'], true)) {
            return null;
        }

        return "https://{$to}".route('domains.show', absolute: false);
    }
}
