<?php

declare(strict_types=1);

use GarrysMod\AddonsController;
use GarrysMod\AdminsController;
use GarrysMod\DataController;
use GarrysMod\MapsController;
use GarrysMod\OverviewController;
use GarrysMod\PlayersController;
use GarrysMod\SettingsController;
use Illuminate\Support\Facades\Route;

// /api/client/servers/{server}/extensions/garrysmod. The panel lets every person of a server through: each action checks its own rights.
Route::get('/here', [OverviewController::class, 'here']);
Route::get('/now', [OverviewController::class, 'now']);
Route::get('/overview', [OverviewController::class, 'overview'])->middleware('throttle:60,1,garrysmod-overview');
Route::get('/errors', [OverviewController::class, 'errors'])->middleware('throttle:30,1,garrysmod-errors');
Route::get('/maps', [MapsController::class, 'index']);
Route::get('/players', [PlayersController::class, 'index'])->middleware('throttle:40,1,garrysmod-people');
Route::get('/bans', [PlayersController::class, 'bans'])->middleware('throttle:30,1,garrysmod-bans');
Route::get('/settings', [SettingsController::class, 'index']);
Route::get('/addons', [AddonsController::class, 'index']);
Route::get('/addons/workshop', [AddonsController::class, 'workshop'])->middleware('throttle:20,1,garrysmod-steam');
Route::get('/addons/news', [AddonsController::class, 'news'])->middleware('throttle:10,1,garrysmod-news');
Route::get('/admins', [AdminsController::class, 'index']);
Route::get('/data', [DataController::class, 'index']);

// The panel counts a limit without a name of its own for all extensions together: used up here, it would shut the pages of others. So each kind has its own.
Route::middleware('throttle:30,1,garrysmod-server')->group(function (): void {
    Route::post('/undo/{change}', [OverviewController::class, 'undo'])->whereNumber('change');
    Route::delete('/jobs/{job}', [OverviewController::class, 'cancel'])->whereNumber('job');
});
Route::middleware('throttle:30,1,garrysmod-maps')->group(function (): void {
    Route::post('/maps', [MapsController::class, 'change']);
    Route::post('/maps/take', [MapsController::class, 'take']);
    Route::post('/maps/delete', [MapsController::class, 'delete']);
});
Route::middleware('throttle:30,1,garrysmod-players')->group(function (): void {
    Route::post('/players/say', [PlayersController::class, 'say']);
    Route::post('/players/kick', [PlayersController::class, 'kick']);
    Route::post('/players/ban', [PlayersController::class, 'ban']);
    Route::post('/players/unban', [PlayersController::class, 'unban']);
});
Route::middleware('throttle:30,1,garrysmod-settings')->group(function (): void {
    Route::put('/settings', [SettingsController::class, 'save']);
    Route::put('/start', [SettingsController::class, 'start']);
});
Route::middleware('throttle:30,1,garrysmod-addons')->group(function (): void {
    Route::post('/addons/look', [AddonsController::class, 'look']);
    Route::put('/addons/collection', [AddonsController::class, 'collection']);
    Route::put('/addons/singles', [AddonsController::class, 'singles']);
    Route::put('/addons/downloads', [AddonsController::class, 'downloads']);
    Route::post('/addons/program', [AddonsController::class, 'program']);
    Route::post('/addons/find', [AddonsController::class, 'find']);
    Route::post('/addons/install', [AddonsController::class, 'install']);
    Route::put('/addons/turn', [AddonsController::class, 'turn']);
    Route::post('/addons/delete', [AddonsController::class, 'delete']);
    Route::post('/addons/upload', [AddonsController::class, 'upload']);
    Route::post('/addons/forget', [AddonsController::class, 'forget']);
});
Route::middleware('throttle:30,1,garrysmod-admins')->group(function (): void {
    Route::post('/admins/account', [AdminsController::class, 'account']);
    Route::put('/admins/own', [AdminsController::class, 'own']);
    Route::put('/admins/user', [AdminsController::class, 'user']);
    Route::post('/admins/group', [AdminsController::class, 'group']);
    Route::post('/admins/group/delete', [AdminsController::class, 'ungroup']);
    Route::put('/admins/allow', [AdminsController::class, 'allow']);
});
Route::middleware('throttle:30,1,garrysmod-data')->group(function (): void {
    Route::post('/data/copy', [DataController::class, 'copy']);
    Route::post('/data/back', [DataController::class, 'back']);
    Route::post('/data/delete', [DataController::class, 'delete']);
    Route::post('/restart', [DataController::class, 'restart']);
    Route::put('/plan', [DataController::class, 'plan']);
});
