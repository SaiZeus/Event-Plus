<?php
namespace App\Http\Controllers;

use App\Models\LuckyDraw;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LuckyDrawController extends Controller
{
    public function index()
    {
        $groups = LuckyDraw::orderBy('ends_at', 'desc')->get()->groupBy->state;
        return view('lucky_draw.index', compact('groups'));
    }

    public function show(LuckyDraw $draw)
    {
        return view('lucky_draw.show', compact('draw'));
    }

    public function store(Request $request, LuckyDraw $draw)
    {
        abort_unless($draw->state === 'live', 403, 'This lucky draw is not open.');

        // Same person, same value: Burmese digits, +959 / 959 / 09 all match
        $phone = strtr((string) $request->phone, ['၀'=>0,'၁'=>1,'၂'=>2,'၃'=>3,'၄'=>4,'၅'=>5,'၆'=>6,'၇'=>7,'၈'=>8,'၉'=>9]);
        $phone = preg_replace('/^(00959|959)/', '09', preg_replace('/\D/', '', $phone));
        $request->merge(['phone' => $phone, 'email' => strtolower(trim((string) $request->email))]);

        $rules = [
            'name'  => 'required|string|max:120',
            'phone' => 'required|digits_between:7,15',
            'email' => 'required|email|max:191',
        ];
        if ($draw->link_mode !== 'off') {
            $rules['link'] = ($draw->link_mode === 'required' ? 'required' : 'nullable') . '|url|starts_with:http://,https://|max:500';
        }
        if ($draw->photo_mode !== 'off') {
            $rules['photo'] = ($draw->photo_mode === 'required' ? 'required' : 'nullable') . '|image|mimes:jpg,jpeg,png,webp|max:4096';
        }
        $data = $request->validate($rules);
        unset($data['photo']);

        $path = null;
        try {
            $error = DB::transaction(function () use ($draw, $data, $request, &$path) {
                // Lock so two people cannot take the last place together
                $locked = LuckyDraw::lockForUpdate()->findOrFail($draw->id);
                if ($locked->entries()->where(fn ($q) => $q->where('email', $data['email'])->orWhere('phone', $data['phone']))->exists()) {
                    return __('This email or phone number has already entered.');
                }
                if ($locked->isFull()) return __('Sorry, this lucky draw is full.');

                if ($request->hasFile('photo') && $locked->photo_mode !== 'off') {
                    $path = $request->file('photo')->store('lucky-draw', 'local');
                }
                $locked->entries()->create($data + [
                    'photo'  => $path,
                    'status' => $locked->auto_accept ? 'accepted' : 'pending',
                ]);
                return null;
            });
        } catch (QueryException $e) {
            if ($path) Storage::disk('local')->delete($path);
            if ($e->getCode() !== '23000') throw $e;
            $error = __('This email or phone number has already entered.');
        }

        return $error
            ? back()->withInput()->with('ld_error', $error)
            : back()->with('ld_success', __('Your entry has been received. Good luck!'));
    }
}
