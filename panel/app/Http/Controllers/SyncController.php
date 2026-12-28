<?php

namespace App\Http\Controllers;

use App\Copies\Transfers;
use App\Models\Sync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function __construct(private Transfers $transfers) {}

    public function update(Request $request, Sync $sync): RedirectResponse
    {
        $this->transfers->update($sync, $request);

        return back()->with('status', $sync->enabled ? $sync->intervalLabel().'.' : 'Paused.');
    }

    public function run(Request $request, Sync $sync): RedirectResponse
    {
        return redirect()->route('tasks.show', $this->transfers->run($sync, $request));
    }

    public function destroy(Sync $sync): RedirectResponse
    {
        $sync->delete();

        return back()->with('status', 'It does not repeat any more. The data stays on both sides.');
    }
}
