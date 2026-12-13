<?php

use Illuminate\Support\Facades\Route;
use Luinuxscl\Support\Http\Controllers\SupportAttachmentController;
use Luinuxscl\Support\Livewire\Index;
use Luinuxscl\Support\Livewire\Show;

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::livewire('support', Index::class)->name('support.index')->menu([
        'label' => 'Support',
        'icon' => 'inbox',
        'group' => 'Administration',
        'group_icon' => 'cog-6-tooth',
        'audiences' => ['root', 'admin', 'user'],
        'can' => 'support.manage',
        'auto' => true,
    ]);
    Route::livewire('support/{ticket}', Show::class)->name('support.show');
    Route::get('support/attachments/{attachment}', SupportAttachmentController::class)->name('support.attachments.show');
});
