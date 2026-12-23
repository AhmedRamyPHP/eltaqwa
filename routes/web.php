<?php

use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::livewire('/', 'product-list')->name('home');

Route::view('dashboard', 'dashboard')
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::livewire('/products', 'product-list');
Route::livewire('/wholesale', 'wholesale')->name('wholesale');
Route::livewire('/offers', 'offers')->name('offers');

Route::livewire('/admin-login', 'admin.login')
    ->middleware('guest')
    ->name('admin.login');

Route::middleware(['admin'])->group(function () {
    Route::livewire('/admin-dashboard', 'admin.dashboard')->name('admin.dashboard');
    Route::livewire('/admin-sales', 'admin.sales')->name('admin.sales');
    Route::livewire('/admin-orders', 'admin.orders')->name('admin.orders');
    Route::livewire('/admin-wholesale', 'admin.wholesale')->name('admin.wholesale');
    Route::livewire('/admin-wholesale-sales', 'admin.wholesale-sales')->name('admin.wholesale.sales');
    Route::livewire('/admin-videos', 'admin.videos')->name('admin.videos');
});

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Volt::route('settings/profile', 'settings.profile')->name('settings.profile');
    Volt::route('settings/password', 'settings.password')->name('settings.password');
    Volt::route('settings/appearance', 'settings.appearance')->name('settings.appearance');
});

require __DIR__.'/auth.php';
