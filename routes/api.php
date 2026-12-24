<?php

use App\Http\Controllers\Api\AdaptiveCandidateController;
use App\Http\Controllers\Api\AdaptiveOfflinePilotController;
use App\Http\Controllers\Api\CandidateExamController;
use App\Http\Controllers\Api\ClientAppIntegrationController;
use App\Http\Controllers\Api\ClientAppResultDeliveryController;
use App\Http\Controllers\Api\ClientExamPackageController;
use App\Http\Controllers\Api\KernelBridgeAcademyPackageController;
use App\Http\Controllers\Api\KernelBridgeAcademySyncController;
use App\Http\Controllers\Api\KernelBridgeWebhookController;
use App\Http\Controllers\Api\OfflineExamPackageController;
use App\Http\Controllers\Api\OfflineReadinessPackageController;
use App\Http\Controllers\Api\OfflineReadinessReportController;
use App\Http\Controllers\Api\OfflineResultController;
use App\Http\Controllers\Api\OfflineServerActivationController;
use App\Http\Controllers\Api\OfflineServerVerificationController;
use App\Http\Controllers\Api\OfflineUpdateController;
use App\Http\Controllers\ProfessionalExamController;
use App\Http\Controllers\ResultController;
use Illuminate\Support\Facades\Route;

Route::prefix('candidate')->group(function (): void {
    Route::post('/login', [CandidateExamController::class, 'login']);
    Route::post('/start', [CandidateExamController::class, 'start']);
    Route::get('/exam', [CandidateExamController::class, 'exam']);
    Route::post('/next-level', [AdaptiveCandidateController::class, 'nextLevel'])->middleware('throttle:30,1');
    Route::post('/answer', [CandidateExamController::class, 'answer']);
    Route::post('/submit', [CandidateExamController::class, 'submit']);
    Route::post('/auto-submit', [CandidateExamController::class, 'autoSubmit']);
    Route::post('/event', [CandidateExamController::class, 'event']);
    Route::post('/result', [ResultController::class, 'candidateResult']);
});

Route::post('/results/verify', [ResultController::class, 'verify']);
Route::post('/certificates/verify', [ProfessionalExamController::class, 'verify']);
Route::post('/offline/activate', [OfflineServerActivationController::class, 'store']);
Route::post('/offline/verify', [OfflineServerVerificationController::class, 'store']);
Route::post('/webhooks/kernelbridge', KernelBridgeWebhookController::class)->middleware('throttle:120,1');
Route::middleware(['client.integration', 'client.integration.throttle:120'])->prefix('integrations/v1')->group(function (): void {
    Route::get('/me', [ClientAppIntegrationController::class, 'show']);
    Route::post('/exam-packages', [ClientExamPackageController::class, 'store'])
        ->middleware(['client.package.size', 'client.integration.throttle:10']);
    Route::get('/exam-packages/{packageId}/{revision}', [ClientExamPackageController::class, 'status'])
        ->whereNumber('revision');
    Route::post('/candidate-launches', [ClientExamPackageController::class, 'launch']);
});
Route::middleware(['client.integration', 'client.integration.throttle:1200'])
    ->prefix('integrations/v1')
    ->group(function (): void {
        Route::post('/result-deliveries/{eventId}/acknowledge', [ClientAppResultDeliveryController::class, 'acknowledge'])
            ->where('eventId', '[A-Za-z0-9._-]+');
    });
Route::post('/integrations/kernelbridge/candidates', [KernelBridgeAcademySyncController::class, 'candidate'])->middleware('throttle:120,1');
Route::post('/integrations/kernelbridge/exams', [KernelBridgeAcademySyncController::class, 'exam'])->middleware('throttle:120,1');
Route::post('/integrations/kernelbridge/packages', [KernelBridgeAcademyPackageController::class, 'store'])->middleware('throttle:120,1');
Route::post('/integrations/kernelbridge/packages/{package}', [KernelBridgeAcademyPackageController::class, 'confirm'])->middleware('throttle:120,1');
Route::post('/offline/deactivate', [OfflineServerActivationController::class, 'deactivate']);
Route::get('/offline/exam-packages/{examCode}', [OfflineExamPackageController::class, 'show']);
Route::get('/offline/updates', [OfflineUpdateController::class, 'index']);
Route::get('/offline/updates/{artifact}/download', [OfflineUpdateController::class, 'download']);

Route::get('/offline/adaptive/packages/{package}', [AdaptiveOfflinePilotController::class, 'package'])->middleware('throttle:10,1');
Route::post('/offline/adaptive/leases/{lease}/sync', [AdaptiveOfflinePilotController::class, 'sync'])->middleware('throttle:10,1');

Route::post('/offline/results', [OfflineResultController::class, 'store'])->middleware('throttle:120,1');
Route::post('/offline/readiness-reports', [OfflineReadinessReportController::class, 'store'])->middleware('throttle:30,1');
Route::get('/offline/readiness-packages/{code}', [OfflineReadinessPackageController::class, 'show'])->middleware('throttle:30,1');
