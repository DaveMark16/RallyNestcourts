<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CourtBlock;
use App\Services\Availability;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CourtBlockController extends Controller
{
    /**
     * Close a court slot for maintenance, an event or rain.
     */
    public function store(Request $request, Availability $availability): RedirectResponse
    {
        $data = $request->validate([
            'court_id' => ['required', 'integer', 'exists:courts,id'],
            'date' => ['required', 'date', 'after_or_equal:today'],
            'start_hour' => ['required', 'integer', 'min:0', 'max:23'],
            'hours' => ['required', 'integer', 'min:1', 'max:12'],
            'reason' => ['nullable', 'string', 'max:150'],
        ]);

        $date = Carbon::parse($data['date'])->startOfDay();

        if (! $availability->isFree((int) $data['court_id'], $date, (int) $data['start_hour'], (int) $data['hours'])) {
            return back()->withErrors(['block' => 'That time is not free. A booking or another block is there.']);
        }

        $block = CourtBlock::create([
            'court_id' => $data['court_id'],
            'block_date' => $date->toDateString(),
            'start_hour' => $data['start_hour'],
            'hours' => $data['hours'],
            'reason' => $data['reason'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        AuditLog::record('court.blocked', $block, [
            'court_id' => $block->court_id,
            'date' => $block->block_date->toDateString(),
            'start_hour' => $block->start_hour,
            'hours' => $block->hours,
            'reason' => $block->reason,
        ]);

        return back()->with('status', 'Court blocked for that time.');
    }

    /**
     * Open the slot again.
     */
    public function destroy(CourtBlock $courtBlock): RedirectResponse
    {
        AuditLog::record('court.unblocked', $courtBlock, [
            'court_id' => $courtBlock->court_id,
            'date' => $courtBlock->block_date->toDateString(),
            'start_hour' => $courtBlock->start_hour,
            'hours' => $courtBlock->hours,
        ]);

        $courtBlock->delete();

        return back()->with('status', 'Block removed. The slot is free again.');
    }
}
