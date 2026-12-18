<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
require __DIR__.'/trees.php';
require __DIR__.'/reviews.php';
require __DIR__.'/user.php';
require __DIR__.'/expert.php';
require __DIR__.'/admin.php';
