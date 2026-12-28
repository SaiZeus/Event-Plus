<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\EventController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminEventController;
use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminManagementController;
use App\Http\Controllers\TicketVerificationController;
use App\Models\Attendee;
use App\Models\PromoCode;
use App\Mail\TicketConfirmationMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

// Public Event Routes
Route::get('/', [EventController::class, 'index'])->name('home');
Route::get('/events/{event:slug}', [EventController::class, 'show'])->name('events.show');
// Extra Person NRC Verification
Route::post(
    '/events/{event:slug}/extra-person/verify',
    [EventController::class, 'verifyExtraPersonSponsor']
)->middleware('throttle:10,1')->name('events.extra-person.verify');
// Waiver & Race Guide Intermediate Page Routes
Route::match(['get', 'post'], '/events/{event:slug}/waiver', [EventController::class, 'showWaiver'])->name('events.waiver');
Route::post('/events/{event:slug}/waiver-accept', [EventController::class, 'acceptWaiver'])->name('events.waiver.accept');
Route::post('/events/{event:slug}/race-guide-accept', [EventController::class, 'acceptRaceGuide'])->name('events.race_guide.accept');
Route::get('/deals', [EventController::class, 'deals'])->name('deals.index');
Route::get('/deals/{event}', [EventController::class, 'extraPerson'])->name('deals.show');
// Promo Code Verification API Route
Route::get('/api/check-promo', function (Request $request) {
    $code = strtoupper(trim($request->query('code')));
    $eventId = $request->query('event_id');
    $categoryId = $request->query('ticket_category_id');

    if (!$code || !$eventId) {
        return response()->json([
            'valid' => false,
            'message' => 'Invalid request details.'
        ]);
    }

    $promo = PromoCode::where('event_id', $eventId)
        ->where(DB::raw('BINARY code'), $code)
        ->first();

    if (!$promo) {
        return response()->json([
            'valid' => false,
            'message' => 'Invalid promo code for this event.'
        ]);
    }

    if (isset($promo->status) && $promo->status !== 'active') {
        return response()->json([
            'valid' => false,
            'message' => 'This promo code is no longer active.'
        ]);
    }

    if (isset($promo->max_uses) && $promo->max_uses > 0 && $promo->uses_count >= $promo->max_uses) {
        return response()->json([
            'valid' => false,
            'message' => 'This promo code has already been used.'
        ]);
    }

    if ($promo->ticket_category_id && $categoryId && $promo->ticket_category_id != $categoryId) {
        return response()->json([
            'valid' => false,
            'message' => 'This code is not applicable to the selected ticket category.'
        ]);
    }

    return response()->json([
        'valid'              => true,
        'promo_code_id'      => $promo->id,
        'discount_type'      => $promo->discount_type,
        'discount_value'     => (float) $promo->discount_value,
        'ticket_category_id' => $promo->ticket_category_id ? (int) $promo->ticket_category_id : null,
    ]);
});

// Checkout & Payment Routes
Route::post('/checkout/process', [CheckoutController::class, 'process'])->name('checkout.process');
Route::get('/checkout/payment/{order}', [CheckoutController::class, 'showPayment'])->name('checkout.payment');
Route::post('/checkout/complete/{order}', [CheckoutController::class, 'completePayment'])->name('checkout.complete');
Route::get('/checkout/success/{order}', [CheckoutController::class, 'success'])->name('checkout.success');
Route::post(
    '/checkout/success/{order}/attendees/{attendee}/tshirt-size',
    [CheckoutController::class, 'replaceTshirtSize']
)->name('checkout.tshirt.replace');

// Admin Guest Routes (Authentication)
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.post');
});

// Protected Admin Routes (Requires Admin Guard)
Route::prefix('admin')->name('admin.')->middleware(['auth:admin', 'restrict.event.admin'])->group(function () {
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
    
    // Event Routes
    Route::get('/events', [AdminEventController::class, 'index'])->name('events.index');

    // Extra Person Settings
    Route::get(
        '/events/{event:slug}/extra-person',
        [AdminEventController::class, 'extraPersonSettings']
    )->name('events.extra-person');

    Route::put(
        '/events/{event:slug}/extra-person',
        [AdminEventController::class, 'updateExtraPersonSettings']
    )->name('events.extra-person.update');

    

    Route::get('/events/create', [AdminEventController::class, 'create'])->name('events.create');
    Route::post('/events', [AdminEventController::class, 'store'])->name('events.store');
    Route::get('/events/{event:slug}/edit', [AdminEventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{event:slug}', [AdminEventController::class, 'update'])->name('events.update');
    Route::delete('/events/{event:slug}', [AdminEventController::class, 'destroy'])->name('events.destroy');
    Route::get('/events/{event:slug}/attendees/export', [AdminEventController::class, 'exportAttendees'])->name('events.attendees.export');
    
    // Dedicated Event Promo Code Management Routes
    Route::get('/events/{event:slug}/promo-codes', [AdminEventController::class, 'promoCodes'])->name('events.promo_codes');
    Route::post('/events/{event:slug}/promo-codes', [AdminEventController::class, 'storePromoCode'])->name('events.promo_codes.store');
    Route::delete('/promo-codes/{id}', [AdminEventController::class, 'destroyPromoCode'])->name('promo_codes.destroy');

    Route::get(
    '/events/{event}/ticket-design',
    [\App\Http\Controllers\AdminEventController::class, 'ticketDesign']
)->name('events.ticket-design');

Route::post(
    '/events/{event}/ticket-design',
    [\App\Http\Controllers\AdminEventController::class, 'saveTicketDesign']
)->name('events.ticket-design.save');

    // Attendee Routes
    Route::get('/events/{event:slug}/attendees', [AdminEventController::class, 'attendees'])->name('events.attendees');
    Route::get('/attendees/{id}/download-ticket', [AdminEventController::class, 'downloadAttendeeTicket'])->name('attendees.download_ticket');
    Route::put('/attendees/{id}', [AdminEventController::class, 'updateAttendee'])->name('attendees.update');
    Route::delete('/attendees/{id}', [AdminEventController::class, 'destroyAttendee'])->name('attendees.destroy');

    // Admin Management Routes
    Route::get('/admins', [AdminManagementController::class, 'index'])->name('admins.index');
    Route::get('/admins/create', [AdminManagementController::class, 'create'])->name('admins.create');
    Route::post('/admins', [AdminManagementController::class, 'store'])->name('admins.store');
    Route::get('/admins/{admin}/edit', [AdminManagementController::class, 'edit'])->name('admins.edit');
    Route::put('/admins/{admin}', [AdminManagementController::class, 'update'])->name('admins.update');
    Route::delete('/admins/{admin}', [AdminManagementController::class, 'destroy'])->name('admins.destroy');
});

// Test Email Route
Route::get('/test-email', function () {
    $attendee = Attendee::first();
    if (!$attendee) return "No attendee found in DB.";

    Mail::to('zeuspower200@gmail.com')->send(new TicketConfirmationMail($attendee));
    return "Test email sent!";
});

Route::get('/akjbdakbd/status/{token}', [TicketVerificationController::class, 'show'])->name('ticket.verify');
Route::get('/akjbdakbd/status/{token}/download', [TicketVerificationController::class, 'downloadPdf'])->name('ticket.download_pdf');

Route::get('/preview-ticket-email', function () {
    $attendee = App\Models\Attendee::with('ticketCategory.event')->first();
    if (!$attendee) {
        return "No attendee found in database.";
    }
    return view('emails.ticket_notification', ['attendee' => $attendee]);
});

Route::get('/lang/{locale}', function (string $locale) {
    abort_unless(in_array($locale, ['en', 'my']), 404);
    session(['locale' => $locale]);
    return back();
})->name('lang');

// Lucky Draw (public + admin)
require __DIR__.'/lucky_draw.php';