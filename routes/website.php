<?php

use App\Http\Website;
use App\Http\WebsiteAdmin;
use App\Http\WebsiteMedia;
use Illuminate\Support\Facades\Route;

Route::get('/theme.css', [Website::class,'theme']);
Route::get('/', [Website::class, 'home']);
Route::get('/sitemap.xml', [Website::class, 'sitemap']);
Route::get('/robots.txt', fn () => response(app()->environment('production') ? "User-agent: *\nAllow: /\nDisallow: /admin/\nSitemap: ".url('/sitemap.xml') : "User-agent: *\nDisallow: /", 200, ['Content-Type' => 'text/plain']));
Route::get('/read/{slug}', [Website::class, 'article']);
Route::get('/media/{key}', [WebsiteMedia::class, 'published'])->whereUuid('key');
Route::get('/{section}', [Website::class, 'page'])->whereIn('section', array_keys(config('website.pages')));
Route::get('/portal', fn () => redirect('/dashboard'))->middleware(['auth', 'auth.session']);
Route::prefix('admin/website')->middleware(['auth', 'auth.session', App\Publishing::class, 'throttle:120,1'])->group(function () {
    Route::get('/', [WebsiteAdmin::class, 'home']);
    Route::post('/', [WebsiteAdmin::class, 'officers']);
    Route::get('all', [WebsiteAdmin::class, 'index']);
    Route::post('{id}/shift', [WebsiteAdmin::class, 'shift'])->whereNumber('id');
    Route::get('create', [WebsiteAdmin::class, 'form']);
    Route::post('create', [WebsiteAdmin::class, 'save']);
    Route::get('media', [WebsiteMedia::class, 'index']);
    Route::post('media', [WebsiteMedia::class, 'store'])->middleware('throttle:15,1');
    Route::get('media/{key}', [WebsiteMedia::class, 'preview'])->whereUuid('key');
    Route::get('{id}', [WebsiteAdmin::class, 'show'])->whereNumber('id');
    Route::get('{id}/edit', [WebsiteAdmin::class, 'form'])->whereNumber('id');
    Route::post('{id}/edit', [WebsiteAdmin::class, 'save'])->whereNumber('id');
    Route::post('{id}/{action}', [WebsiteAdmin::class, 'change'])->whereNumber('id')->whereIn('action',array_keys(App\Publishing::FLOW));
});
