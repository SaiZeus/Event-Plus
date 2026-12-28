<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LuckyDraw;
use App\Models\LuckyDrawEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LuckyDrawController extends Controller
{
    public function index()
    {
        $draws = LuckyDraw::withCount('entries')->latest()->get();
        return view('admin.lucky_draws.index', compact('draws'));
    }

    public function create() { return view('admin.lucky_draws.form', ['draw' => new LuckyDraw]); }
    public function edit(LuckyDraw $draw) { return view('admin.lucky_draws.form', compact('draw')); }

    public function store(Request $r)
    {
        $draw = LuckyDraw::create($this->data($r));
        return redirect()->route('admin.lucky-draws.show', $draw)->with('success', 'Lucky draw created.');
    }

    public function update(Request $r, LuckyDraw $draw)
    {
        $draw->update($this->data($r));
        return redirect()->route('admin.lucky-draws.show', $draw)->with('success', 'Changes saved.');
    }

    public function destroy(LuckyDraw $draw)
    {
        Storage::disk('local')->delete($draw->entries()->whereNotNull('photo')->pluck('photo')->all());
        $draw->delete();
        return redirect()->route('admin.lucky-draws.index')->with('success', 'Lucky draw deleted.');
    }

    public function show(LuckyDraw $draw)
    {
        $entries = $draw->entries()->orderByDesc('is_winner')->latest()->paginate(50);
        $counts = $draw->entries()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        return view('admin.lucky_draws.show', compact('draw', 'entries', 'counts'));
    }

    public function status(Request $r, LuckyDrawEntry $entry)
    {
        $status = $r->validate(['status' => 'required|in:accepted,rejected'])['status'];
        $entry->update(['status' => $status, 'is_winner' => $status === 'accepted' && $entry->is_winner]);
        return back()->with('success', "Entry {$status}.");
    }

    public function acceptAll(LuckyDraw $draw)
    {
        $n = $draw->entries()->where('status', 'pending')->update(['status' => 'accepted']);
        return back()->with('success', "{$n} entries accepted.");
    }

    // Random pick from accepted entries. Picking again replaces the old winners.
    public function pick(Request $r, LuckyDraw $draw)
    {
        $pool = $draw->entries()->where('status', 'accepted')->count();
        if (!$pool) return back()->with('error', 'Accept some entries first.');
        $n = (int) $r->validate(['winners' => "required|integer|min:1|max:{$pool}"])['winners'];

        DB::transaction(function () use ($draw, $n) {
            $draw->entries()->update(['is_winner' => false]);
            $ids = $draw->entries()->where('status', 'accepted')->pluck('id')->shuffle()->take($n);
            LuckyDrawEntry::whereIn('id', $ids)->update(['is_winner' => true]);
        });
        return back()->with('success', "{$n} winners selected.");
    }

    public function photo(LuckyDrawEntry $entry)
    {
        abort_unless($entry->photo, 404);
        return Storage::disk('local')->response($entry->photo);
    }

    private function data(Request $r): array
    {
        $data = $r->validate([
            'name'        => 'required|string|max:150',
            'description' => 'nullable|string|max:3000',
            'starts_at'   => 'required|date',
            'ends_at'     => 'required|date|after:starts_at',
            'max_entries' => 'nullable|integer|min:1',
            'link_mode'   => 'required|in:off,optional,required',
            'photo_mode'  => 'required|in:off,optional,required',
        ]);
        return $data + ['auto_accept' => $r->boolean('auto_accept')];
    }

    public function destroyEntry(\App\Models\LuckyDrawEntry $entry)
{
    if ($entry->photo) {
        \Illuminate\Support\Facades\Storage::delete($entry->photo);
    }
    $entry->delete();

    return back();
}
}
