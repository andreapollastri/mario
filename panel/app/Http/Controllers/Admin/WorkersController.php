<?php

namespace App\Http\Controllers\Admin;

use App\Audit\Audit;
use App\Http\Controllers\Controller;
use App\Services\MarioWorkers;
use App\Tasks\Workers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * Settings → Background work: the workers that do backups, mirrors and transfers.
 */
class WorkersController extends Controller
{
    public function show(Workers $workers): View
    {
        return view('admin.workers', [
            'state' => $workers->state(),
            'seenAt' => $workers->lastSeen(),
            'wanted' => max(1, min(MarioWorkers::MOST, (int) config('mario.tasks.concurrency'))),
        ]);
    }

    public function update(Request $request, MarioWorkers $workers): RedirectResponse
    {
        $number = (int) $request->validate(['workers' => ['required', 'integer', 'min:1', 'max:'.MarioWorkers::MOST]])['workers'];

        try {
            $workers->set($number);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['workers' => $e->getMessage()]);
        }
        Audit::action('workers.set', null, ['workers' => $number]);

        return back()->with('status', $number === 1 ? 'Saved: one task at a time.' : "Saved: up to {$number} tasks at the same time.");
    }

    public function restart(MarioWorkers $workers): RedirectResponse
    {
        try {
            $workers->restart();
        } catch (RuntimeException $e) {
            return back()->withErrors(['workers' => $e->getMessage()]);
        }
        Audit::action('workers.restarted');

        return back()->with('status', 'The workers start again, each one after the task it is doing.');
    }
}
