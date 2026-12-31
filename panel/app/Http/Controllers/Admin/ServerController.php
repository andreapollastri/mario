<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\MariaDb\EngineException;
use App\MariaDb\Server;
use App\Services\MarioFirewall;
use App\Services\MarioTuning;
use App\Services\MarioUpdates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * What needs root on the server: how MariaDB is set for it, and the firewall.
 */
class ServerController extends Controller
{
    public function performance(MarioTuning $tuning, MarioUpdates $updates, Server $server): View
    {
        $state = $tuning->state();
        try {
            $status = $server->status();
        } catch (EngineException) {
            // This is where one comes when MariaDB does not start.
            $status = ['buffer_pool' => 0, 'buffer_pool_hit' => null];
        }

        return view('monitor.performance', [
            'managed' => $tuning->managed(), 'state' => $state, 'settings' => $tuning->settings(), 'around' => $tuning->around(), 'atNight' => $updates->systemAutomatic(), 'status' => $status,
            'choices' => ($state['choices'] ?? []) + ['profile' => 'fast', 'memory' => 'auto', 'swap' => 'auto', 'auto' => true],
        ]);
    }

    public function tune(Request $request, MarioTuning $tuning): RedirectResponse
    {
        $data = $request->validate([
            'profile' => ['required', 'in:fast,safe'],
            'memory' => ['nullable', 'integer', 'min:5', 'max:90'],
            'swap' => ['required', 'in:auto,off,fixed'],
            'swap_size' => ['nullable', 'required_if:swap,fixed', 'numeric', 'min:0.25', 'max:64'],
            'auto' => ['boolean'],
        ]);
        $choices = [
            'profile' => $data['profile'], 'memory' => isset($data['memory']) ? (int) $data['memory'] : null,
            'swap' => $data['swap'] === 'fixed' ? (string) (float) $data['swap_size'] : $data['swap'], 'auto' => $request->boolean('auto'),
        ];

        return $this->act('monitor.performance', function () use ($tuning, $choices): string {
            $tuning->configure($choices);
            Audit::action('engine.tuned', null, $choices);

            return ($tuning->state()['restart_needed'] ?? []) === [] ? 'Applied, without a restart.' : 'Applied. The rest waits for a restart of MariaDB.';
        });
    }

    public function restart(MarioTuning $tuning): RedirectResponse
    {
        return $this->act('monitor.performance', function () use ($tuning): string {
            $tuning->restart();
            Audit::action('engine.restarted');

            return 'MariaDB was restarted.';
        });
    }

    public function firewall(Request $request, MarioFirewall $firewall): RedirectResponse
    {
        $on = (bool) $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        return $this->act('monitor.settings', function () use ($firewall, $on): string {
            $firewall->turn($on);
            Audit::action($on ? 'firewall.on' : 'firewall.off');

            return $on ? 'The firewall is on.' : 'The firewall is off: MariaDB itself still refuses who is not in the lists.';
        });
    }

    /** @param  callable(): string  $action */
    private function act(string $route, callable $action): RedirectResponse
    {
        try {
            return redirect()->route($route)->with('status', $action());
        } catch (RuntimeException $e) {
            return redirect()->route($route)->withErrors(['server' => $e->getMessage()]);
        }
    }
}
