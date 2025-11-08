<?php

use App\Http\Controllers\WhatsAppController;
use App\Http\Controllers\WhatsAppFlowController;
use App\Http\Controllers\WhatsAppLeadController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('whatsapp')->name('whatsapp.')->group(function () {
    // Rutas de Leads (deben ir ANTES de /{id} para evitar conflictos)
    Route::get('leads', [WhatsAppLeadController::class, 'index'])->name('leads.index');
    Route::get('leads/{instanceId}/{phoneNumber}', [WhatsAppLeadController::class, 'show'])->name('leads.show');
    Route::post('leads/{instanceId}/{phoneNumber}/send', [WhatsAppLeadController::class, 'sendMessage'])->name('leads.send');
    Route::get('leads/{instanceId}/{phoneNumber}/messages', [WhatsAppLeadController::class, 'getNewMessages'])->name('leads.messages');

    // Rutas de instancias
    Route::get('/', [WhatsAppController::class, 'index'])->name('index');
    Route::post('/', [WhatsAppController::class, 'store'])->name('store');

    // Rutas de flujos (deben ir antes de /{id})
    Route::prefix('{instanceId}/flows')->name('flows.')->group(function () {
        Route::get('/', [WhatsAppFlowController::class, 'index'])->name('index');
        Route::post('/', [WhatsAppFlowController::class, 'store'])->name('store');
        Route::get('/{flowId}/edit', [WhatsAppFlowController::class, 'edit'])->name('edit');
        Route::put('/{flowId}', [WhatsAppFlowController::class, 'update'])->name('update');
        Route::delete('/{flowId}', [WhatsAppFlowController::class, 'destroy'])->name('destroy');

        // Conversaciones
        Route::get('/{flowId}/conversations', [WhatsAppFlowController::class, 'conversations'])->name('conversations');

        // Rutas de pasos
        Route::post('/{flowId}/steps', [WhatsAppFlowController::class, 'addStep'])->name('steps.store');
        Route::put('/{flowId}/steps/{stepId}', [WhatsAppFlowController::class, 'updateStep'])->name('steps.update');
        Route::delete('/{flowId}/steps/{stepId}', [WhatsAppFlowController::class, 'deleteStep'])->name('steps.destroy');
        Route::post('/{flowId}/steps/reorder', [WhatsAppFlowController::class, 'reorderSteps'])->name('steps.reorder');
    });

    // Rutas genéricas de instancias (deben ir AL FINAL)
    Route::get('/{id}', [WhatsAppController::class, 'show'])->name('show');
    Route::delete('/{id}', [WhatsAppController::class, 'destroy'])->name('destroy');

    // Rutas AJAX para QR y estado
    Route::get('/{id}/qr', [WhatsAppController::class, 'getQR'])->name('qr');
    Route::get('/{id}/status', [WhatsAppController::class, 'getStatus'])->name('status');
    Route::post('/{id}/disconnect', [WhatsAppController::class, 'disconnect'])->name('disconnect');
    Route::post('/{id}/reconnect', [WhatsAppController::class, 'reconnect'])->name('reconnect');
    Route::post('/{id}/send-test', [WhatsAppController::class, 'sendTest'])->name('send-test');
});
