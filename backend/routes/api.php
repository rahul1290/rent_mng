<?php

use App\Http\Controllers\Api\AdvanceController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BillController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\MeterController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PropertyController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RoomController;
use App\Http\Controllers\Api\TenancyController;
use App\Http\Controllers\Api\TenantController;
use App\Http\Controllers\Api\WhatsAppController;
use Illuminate\Support\Facades\Route;

Route::get('/health', function () {
    return response()->json([
        'success' => true,
        'message' => 'Rental Manager API is running.',
        'data' => ['version' => '1.0.0'],
    ]);
});

// Public Authentication Routes
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);

// Protected Owner Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::put('/profile', [AuthController::class, 'updateProfile']);
    Route::post('/change-password', [AuthController::class, 'changePassword']);

    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Properties
    Route::get('/properties', [PropertyController::class, 'index']);
    Route::post('/properties', [PropertyController::class, 'store']);
    Route::get('/properties/{id}', [PropertyController::class, 'show']);
    Route::put('/properties/{id}', [PropertyController::class, 'update']);
    Route::post('/properties/{id}/monthly-rate', [PropertyController::class, 'saveMonthlyRate']);

    // Rooms
    Route::get('/rooms', [RoomController::class, 'index']);
    Route::post('/rooms', [RoomController::class, 'store']);
    Route::get('/rooms/{id}', [RoomController::class, 'show']);
    Route::put('/rooms/{id}', [RoomController::class, 'update']);
    Route::post('/rooms/{id}/archive', [RoomController::class, 'archive']);
    Route::get('/rooms/{id}/history', [RoomController::class, 'history']);

    // Tenants & Private KYC Documents
    Route::get('/tenants', [TenantController::class, 'index']);
    Route::post('/tenants', [TenantController::class, 'store']);
    Route::get('/tenants/{id}', [TenantController::class, 'show']);
    Route::put('/tenants/{id}', [TenantController::class, 'update']);
    Route::get('/tenants/{id}/ledger', [TenantController::class, 'ledger']);
    Route::get('/tenants/{id}/documents', [TenantController::class, 'documents']);
    Route::post('/tenants/{id}/documents', [TenantController::class, 'uploadDocument']);
    Route::get('/documents/{documentId}/download', [TenantController::class, 'downloadDocument']);
    Route::delete('/documents/{documentId}', [TenantController::class, 'deleteDocument']);

    // Tenancies (Room Allocations & Move-in / Move-out)
    Route::get('/tenancies', [TenancyController::class, 'index']);
    Route::post('/tenancies', [TenancyController::class, 'store']);
    Route::get('/tenancies/{id}', [TenancyController::class, 'show']);
    Route::put('/tenancies/{id}', [TenancyController::class, 'update']);
    Route::post('/tenancies/{id}/move-out', [TenancyController::class, 'moveOut']);

    // Electricity Meters, Readings & Rates
    Route::get('/meters', [MeterController::class, 'index']);
    Route::post('/meters', [MeterController::class, 'store']);
    Route::put('/meters/{id}', [MeterController::class, 'update']);
    Route::get('/meters/missing-readings', [MeterController::class, 'missingReadings']);
    Route::get('/meters/{id}/readings', [MeterController::class, 'readings']);
    Route::post('/meters/{id}/readings/preview', [MeterController::class, 'previewReading']);
    Route::post('/meters/{id}/readings', [MeterController::class, 'storeReading']);
    Route::put('/meters/readings/{id}', [MeterController::class, 'updateReading']);
    Route::post('/meters/{id}/events', [MeterController::class, 'storeEvent']);
    Route::get('/electricity-rates', [MeterController::class, 'rates']);
    Route::post('/electricity-rates', [MeterController::class, 'storeRate']);
    Route::put('/electricity-rates/{id}', [MeterController::class, 'updateRate']);
    Route::delete('/electricity-rates/{id}', [MeterController::class, 'deleteRate']);

    // Monthly Billing
    Route::post('/bills/preview', [BillController::class, 'preview']);
    Route::post('/bills/generate', [BillController::class, 'generate']);
    Route::get('/bills', [BillController::class, 'index']);
    Route::get('/bills/{id}', [BillController::class, 'show']);
    Route::put('/bills/{id}', [BillController::class, 'update']);
    Route::post('/bills/{id}/finalize', [BillController::class, 'finalize']);
    Route::post('/bills/{id}/adjustments', [BillController::class, 'addAdjustment']);
    Route::get('/bills/{id}/pdf', [BillController::class, 'downloadPdf']);

    // Payments
    Route::get('/payments', [PaymentController::class, 'index']);
    Route::post('/payments', [PaymentController::class, 'store']);
    Route::get('/payments/{id}', [PaymentController::class, 'show']);
    Route::put('/payments/{id}', [PaymentController::class, 'update']);
    Route::post('/payments/{id}/reverse', [PaymentController::class, 'reverse']);
    Route::get('/payments/{id}/receipt-pdf', [PaymentController::class, 'receiptPdf']);

    // Advance Management
    Route::get('/advances', [AdvanceController::class, 'index']);
    Route::get('/tenants/{id}/advance', [AdvanceController::class, 'tenantBalance']);
    Route::get('/tenants/{id}/advance/history', [AdvanceController::class, 'history']);
    Route::post('/advance/adjust', [AdvanceController::class, 'adjust']);
    Route::post('/advance/refund', [AdvanceController::class, 'refund']);

    // WhatsApp & Notifications
    Route::get('/whatsapp/payment/{paymentId}', [WhatsAppController::class, 'paymentConfirmation']);
    Route::get('/whatsapp/reminder/{billId}', [WhatsAppController::class, 'billReminder']);
    Route::get('/notifications', [WhatsAppController::class, 'notifications']);

    // Reports & Exports
    Route::get('/reports/monthly', [ReportController::class, 'monthly']);
    Route::get('/reports/pending', [ReportController::class, 'pending']);
    Route::get('/reports/electricity', [ReportController::class, 'electricity']);
    Route::get('/reports/rooms', [ReportController::class, 'rooms']);
    Route::get('/reports/tenants', [ReportController::class, 'tenants']);
    Route::get('/reports/tenant/{id}', [ReportController::class, 'tenantLedger']);
    Route::get('/reports/room/{id}', [ReportController::class, 'roomLedger']);
    Route::get('/reports/meter-readings', [ReportController::class, 'meterReadings']);
    Route::get('/reports/export/excel', [ReportController::class, 'exportExcel']);
    Route::get('/reports/export/csv', [ReportController::class, 'exportCsv']);
    Route::get('/reports/export/pdf', [ReportController::class, 'exportPdf']);
});
