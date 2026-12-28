<?php
use App\Http\Controllers\Admin\LuckyDrawController as AdminDraw;
use App\Http\Controllers\LuckyDrawController;
use Illuminate\Support\Facades\Route;

// Public
Route::get('lucky-draw', [LuckyDrawController::class, 'index'])->name('lucky-draw.index');
Route::get('lucky-draw/{draw}', [LuckyDrawController::class, 'show'])->name('lucky-draw.show');
Route::post('lucky-draw/{draw}', [LuckyDrawController::class, 'store'])->middleware('throttle:10,1')->name('lucky-draw.store');

// Admin: same protection as the other admin routes
Route::middleware(['auth:admin', 'restrict.event.admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('lucky-draws', AdminDraw::class)->parameters(['lucky-draws' => 'draw']);
    Route::post('lucky-draws/{draw}/accept-all', [AdminDraw::class, 'acceptAll'])->name('lucky-draws.accept-all');
    Route::post('lucky-draws/{draw}/pick', [AdminDraw::class, 'pick'])->name('lucky-draws.pick');
    Route::patch('lucky-draw-entries/{entry}', [AdminDraw::class, 'status'])->name('lucky-draw-entries.status');
    Route::get('lucky-draw-entries/{entry}/photo', [AdminDraw::class, 'photo'])->name('lucky-draw-entries.photo');
    Route::delete('lucky-draw-entries/{entry}', [LuckyDrawController::class, 'destroyEntry'])
    ->name('lucky-draw-entries.destroy');
});