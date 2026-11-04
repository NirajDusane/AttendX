<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademicSessionController extends Controller
{
    public function index()
    {
        $sessions = AcademicSession::query()->orderByDesc('start_date')->orderByDesc('id')->get();

        return view('admin.academic-sessions', compact('sessions'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:50|unique:academic_sessions,name',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'make_current' => 'sometimes|boolean',
        ]);

        $start = Carbon::parse($data['start_date'])->toDateString();
        $end = Carbon::parse($data['end_date'])->toDateString();

        if ($clash = $this->overlapping($start, $end, null)) {
            return back()->withInput()->withErrors(['start_date' => "These dates overlap the session {$clash->name}."]);
        }

        $session = AcademicSession::create(['name' => $data['name'], 'start_date' => $start, 'end_date' => $end, 'is_current' => false]);

        if ($request->boolean('make_current')) {
            $this->makeCurrent($session);
        }

        $this->logActivity('Added academic session: ' . $session->name);
        return back()->with('success', 'Academic session added.');
    }

    public function update(Request $request, $id)
    {
        $session = AcademicSession::findOrFail($id);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('academic_sessions', 'name')->ignore($id)],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
        ]);

        $start = Carbon::parse($data['start_date'])->toDateString();
        $end = Carbon::parse($data['end_date'])->toDateString();

        if ($clash = $this->overlapping($start, $end, (int) $session->id)) {
            return back()->withInput()->withErrors(['start_date' => "These dates overlap the session {$clash->name}."]);
        }

        $session->update(['name' => $data['name'], 'start_date' => $start, 'end_date' => $end]);

        $this->logActivity('Updated academic session: ' . $session->name);
        return back()->with('success', 'Academic session updated.');
    }

    public function setCurrent($id)
    {
        $session = AcademicSession::findOrFail($id);

        $this->makeCurrent($session);

        $this->logActivity('Set current academic session: ' . $session->name);
        return back()->with('success', $session->name . ' is now the current academic session.');
    }

    // Exactly one session is current: switch the flag for all rows inside one transaction
    private function makeCurrent(AcademicSession $session): void
    {
        DB::transaction(function () use ($session) {
            AcademicSession::query()->lockForUpdate()->get();

            AcademicSession::query()->where('id', '!=', $session->id)->where('is_current', true)->update(['is_current' => false]);
            $session->forceFill(['is_current' => true])->save();
        });
    }

    // A session that shares at least one day with the given range (sessions without dates are ignored)
    private function overlapping(string $start, string $end, ?int $ignoreId): ?AcademicSession
    {
        return AcademicSession::query()
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start)
            ->first();
    }
}
