<?php

use App\Http\Controllers\Api\AdminCatalogController;
use App\Http\Controllers\Api\AdminOverviewController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AvailabilityController;
use App\Http\Controllers\Api\CityLedgerController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\DiscountController;
use App\Http\Controllers\Api\FolioController;
use App\Http\Controllers\Api\FolioEntryController;
use App\Http\Controllers\Api\GuestController;
use App\Http\Controllers\Api\GuestMessageController;
use App\Http\Controllers\Api\GuestPreferenceController;
use App\Http\Controllers\Api\LostAndFoundController;
use App\Http\Controllers\Api\MaintenanceRequestController;
use App\Http\Controllers\Api\NightAuditController;
use App\Http\Controllers\Api\PettyExpenseController;
use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\PublicBookingController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReservationBillingController;
use App\Http\Controllers\Api\ReservationChartController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\ReservationRoomController;
use App\Http\Controllers\Api\ReservationStatusController;
use App\Http\Controllers\Api\RoomBlockController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\ServiceChargeController;
use App\Http\Controllers\Api\StayController;
use App\Http\Controllers\Api\TillController;
use App\Http\Controllers\Api\TraceController;
use App\Http\Controllers\Api\WakeUpCallController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

// Public booking website: no login.
Route::prefix('public')->group(function () {
    Route::get('availability', [PublicBookingController::class, 'availability'])->middleware('throttle:60,1');
    Route::post('reservations', [PublicBookingController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    Route::get('property', [PropertyController::class, 'show']);
    Route::patch('property', [PropertyController::class, 'update'])->middleware('can:manage-settings');

    // Rooms and availability
    Route::middleware('can:view-rooms')->group(function () {
        Route::get('room-types', [RoomController::class, 'types']);
        Route::get('rooms', [RoomController::class, 'index']);
        Route::get('availability', AvailabilityController::class);
    });
    Route::middleware('can:update-room-status')->group(function () {
        Route::patch('rooms/{room}', [RoomController::class, 'update']);
        Route::post('rooms/{room}/blocks', [RoomBlockController::class, 'store']);
        Route::post('room-blocks/{roomBlock}/release', [RoomBlockController::class, 'release']);
    });

    // Guests and companies
    Route::middleware('can:view-guests')->group(function () {
        Route::get('guests', [GuestController::class, 'index']);
        Route::get('guests/lookup', [GuestController::class, 'lookup']);
        Route::get('guests/duplicates', [GuestController::class, 'duplicates']);
        Route::get('guests/{guest}', [GuestController::class, 'show']);
        Route::get('companies', [CompanyController::class, 'index']);
    });
    Route::post('guests', [GuestController::class, 'store'])->middleware('can:manage-reservations');
    Route::post('companies', [CompanyController::class, 'store'])->middleware('can:manage-reservations');

    // Guest profiles: details, ID, VIP and preferences; restrictions and merges are recorded against the staff member.
    Route::middleware('can:manage-guests')->group(function () {
        Route::patch('guests/{guest}', [GuestController::class, 'update']);
        Route::post('guests/{guest}/preferences', [GuestPreferenceController::class, 'store']);
        Route::delete('guest-preferences/{guestPreference}', [GuestPreferenceController::class, 'destroy']);
        Route::patch('companies/{company}', [CompanyController::class, 'update']);
    });
    Route::middleware('can:restrict-guests')->group(function () {
        Route::post('guests/{guest}/restriction', [GuestController::class, 'restrict']);
        Route::delete('guests/{guest}/restriction', [GuestController::class, 'lift']);
        Route::post('guests/{guest}/merge', [GuestController::class, 'merge']);
    });

    // Reservations
    Route::middleware('can:view-reservations')->group(function () {
        Route::get('reservations', [ReservationController::class, 'index']);
        Route::get('reservations/{reservation}', [ReservationController::class, 'show']);
        Route::get('service-charges', [ServiceChargeController::class, 'index']);
    });
    Route::middleware('can:manage-reservations')->group(function () {
        Route::post('reservations', [ReservationController::class, 'store']);
        Route::patch('reservations/{reservation}', [ReservationController::class, 'update']);
        Route::post('reservations/{reservation}/chart-decision', [ReservationChartController::class, 'decide']);
        Route::post('reservations/{reservation}/cancel', [ReservationStatusController::class, 'cancel']);
        Route::post('reservations/{reservation}/no-show', [ReservationStatusController::class, 'noShow']);
        Route::post('reservations/{reservation}/reinstate', [ReservationStatusController::class, 'reinstate']);
        Route::post('reservations/{reservation}/assign-room', [ReservationRoomController::class, 'assign']);
        Route::post('reservations/{reservation}/auto-assign-room', [ReservationRoomController::class, 'autoAssign']);
        Route::delete('reservations/{reservation}/assign-room', [ReservationRoomController::class, 'unassign']);
        Route::put('reservations/{reservation}/nightly-rates', [ReservationBillingController::class, 'nightlyRates']);
        Route::put('reservations/{reservation}/routing', [ReservationBillingController::class, 'routing']);
    });

    // Front desk
    Route::middleware('can:operate-front-desk')->group(function () {
        Route::post('reservations/{reservation}/check-in', [StayController::class, 'checkIn']);
        Route::post('reservations/{reservation}/check-out', [StayController::class, 'checkOut']);
        Route::post('reservations/{reservation}/extend', [StayController::class, 'extend']);
        Route::post('reservations/{reservation}/departure', [StayController::class, 'departure']);
        Route::post('reservations/{reservation}/late-checkout', [StayController::class, 'lateCheckout']);
        Route::post('reservations/{reservation}/guest-messages', [GuestMessageController::class, 'store']);
        Route::post('guest-messages/{guestMessage}/deliver', [GuestMessageController::class, 'deliver']);
        Route::post('reservations/{reservation}/room-transfer', [ReservationRoomController::class, 'transfer']);
        Route::post('reservations/{reservation}/discount', [DiscountController::class, 'store']);
        Route::delete('reservations/{reservation}/discount', [DiscountController::class, 'destroy']);
        Route::post('reservations/{reservation}/wake-up-calls', [WakeUpCallController::class, 'store']);
        Route::patch('wake-up-calls/{wakeUpCall}', [WakeUpCallController::class, 'update']);
    });

    // Folios: one per billing window
    Route::get('reservations/{reservation}/folios', [FolioController::class, 'index'])->middleware('can:view-folios');
    Route::post('reservations/{reservation}/charges', [FolioController::class, 'charge'])->middleware('can:post-charges');
    Route::post('folios/{folio}/payments', [FolioController::class, 'payment'])->middleware('can:take-payments');
    Route::post('reservations/{reservation}/payments', [FolioController::class, 'reservationPayment'])->middleware('can:take-deposits');
    Route::middleware('can:adjust-folios')->group(function () {
        Route::post('folios/{folio}/refunds', [FolioController::class, 'refund']);
        Route::post('folio-entries/{folioEntry}/void', [FolioEntryController::class, 'void']);
        Route::post('folio-entries/{folioEntry}/move', [FolioEntryController::class, 'move']);
    });

    // Cashiering
    Route::middleware('can:take-payments')->group(function () {
        Route::get('tills', [TillController::class, 'index']);
        Route::post('tills/ensure-open', [TillController::class, 'ensureOpen']);
        Route::post('tills', [TillController::class, 'store']);
        Route::get('tills/{till}', [TillController::class, 'show']);
        Route::post('tills/{till}/close', [TillController::class, 'close']);
        Route::get('petty-expenses', [PettyExpenseController::class, 'index']);
        Route::post('petty-expenses', [PettyExpenseController::class, 'store']);
        Route::post('petty-expenses/{pettyExpense}/void', [PettyExpenseController::class, 'void']);
    });

    // City ledger: what companies owe after checkout
    Route::middleware('can:manage-city-ledger')->group(function () {
        Route::get('city-ledger', [CityLedgerController::class, 'index']);
        Route::get('city-ledger/{company}', [CityLedgerController::class, 'show']);
        Route::post('city-ledger/{company}/payments', [CityLedgerController::class, 'pay']);
        Route::post('invoices/{invoice}/statement-sent', [CityLedgerController::class, 'statementSent']);
    });

    // Night audit and reports
    Route::middleware('can:run-night-audit')->group(function () {
        Route::get('night-audit/checklist', [NightAuditController::class, 'checklist']);
        Route::get('night-audit/summary', [NightAuditController::class, 'summary']);
        Route::post('night-audit/no-shows', [NightAuditController::class, 'processNoShows']);
        Route::post('night-audit/run', [NightAuditController::class, 'run']);
        Route::get('night-audit/runs', [NightAuditController::class, 'index']);
    });
    // Maintenance: the desk reports and follows problems; housekeeping updates their status.
    Route::middleware('can:report-maintenance')->group(function () {
        Route::get('maintenance-requests', [MaintenanceRequestController::class, 'index']);
        Route::post('maintenance-requests', [MaintenanceRequestController::class, 'store']);
    });
    Route::middleware('can:manage-maintenance')->group(function () {
        Route::patch('maintenance-requests/{maintenanceRequest}', [MaintenanceRequestController::class, 'update']);
    });

    // Lost and found: the desk logs, stores, claims and disposes of items.
    Route::middleware('can:manage-lost-and-found')->group(function () {
        Route::get('lost-and-found', [LostAndFoundController::class, 'index']);
        Route::post('lost-and-found', [LostAndFoundController::class, 'store']);
        Route::post('lost-and-found/{lostAndFoundItem}/claim', [LostAndFoundController::class, 'claim']);
        Route::post('lost-and-found/{lostAndFoundItem}/dispose', [LostAndFoundController::class, 'dispose']);
    });

    Route::middleware('can:use-traces')->group(function () {
        Route::get('traces', [TraceController::class, 'index']);
        Route::post('traces', [TraceController::class, 'store']);
        Route::patch('traces/{trace}', [TraceController::class, 'update']);
    });

    Route::get('reports/flash', [ReportController::class, 'flash'])->middleware('can:view-reports');

    Route::prefix('admin')->middleware('can:manage-settings')->group(function () {
        Route::get('overview', AdminOverviewController::class);
        Route::get('catalogs/{catalog}', [AdminCatalogController::class, 'index']);
        Route::post('catalogs/{catalog}', [AdminCatalogController::class, 'store']);
        Route::patch('catalogs/{catalog}/{id}', [AdminCatalogController::class, 'update'])->whereNumber('id');
        Route::delete('catalogs/{catalog}/{id}', [AdminCatalogController::class, 'destroy'])->whereNumber('id');
    });
});
