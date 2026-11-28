<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {

    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');
    Route::livewire('analysis', 'pages::analysis')->name('analysis.index');

    Route::livewire('categories', 'pages::categories.index')->name('categories.index');
    Route::livewire('stores', 'pages::stores.index')->name('stores.index');
    Route::livewire('products', 'pages::products.index')->name('products.index');

    Route::livewire('trips', 'pages::trips.index')->name('trips.index');
    Route::livewire('trips/create', 'pages::trips.form')->name('trips.create');
    Route::livewire('trips/{trip}/edit', 'pages::trips.form')->name('trips.edit');
    Route::livewire('trips/{trip}', 'pages::trips.show')->name('trips.show');

    Route::livewire('prices', 'pages::prices.index')->name('prices.index');
    Route::livewire('prices/{product}', 'pages::prices.show')->name('prices.show');

    Route::livewire('shopping-list', 'pages::shopping-list')->name('shopping-list.index');
    Route::livewire('budgets', 'pages::budgets')->name('budgets.index');
});

require __DIR__.'/settings.php';
