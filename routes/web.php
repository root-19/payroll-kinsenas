<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::inertia('careers', 'site/unpublished', ['title' => 'Careers'])->name('careers');
Route::inertia('privacy', 'site/unpublished', ['title' => 'Privacy Policy'])->name('privacy');
Route::inertia('terms', 'site/unpublished', ['title' => 'Terms'])->name('terms');

Route::get('sitemap.xml', fn () => response(
    '<?xml version="1.0" encoding="UTF-8"?>'."\n"
    .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
    .'<url><loc>'.e(rtrim(config('app.url'), '/')).'/</loc></url>'
    ."</urlset>\n",
    headers: ['Content-Type' => 'application/xml'],
))->name('sitemap');
Route::get('robots.txt', fn () => response(
    "User-agent: *\nDisallow:\n\nSitemap: ".rtrim(config('app.url'), '/')."/sitemap.xml\n",
    headers: ['Content-Type' => 'text/plain'],
))->name('robots');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

require __DIR__.'/company.php';
require __DIR__.'/employees.php';
require __DIR__.'/attendance.php';
require __DIR__.'/leave.php';
require __DIR__.'/payroll.php';
require __DIR__.'/reports.php';
require __DIR__.'/bank-recon.php';
require __DIR__.'/portal.php';
require __DIR__.'/audit.php';
require __DIR__.'/settings.php';
