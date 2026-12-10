<?php

use App\Http\Controllers\LeadController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Landing page pengumpulan lead
Route::get('/', [LeadController::class, 'create'])->name('lead.create');
Route::post('/', [LeadController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('lead.store');
Route::get('/terima-kasih', [LeadController::class, 'thanks'])->name('lead.thanks');
Route::get('/kebijakan-privasi', [LeadController::class, 'privacy'])->name('privacy');

// Webhook WhatsApp Cloud API (CSRF dikecualikan di bootstrap/app.php)
Route::get('/webhook/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhook/whatsapp', [WhatsAppWebhookController::class, 'handle'])
    ->middleware('throttle:300,1');
