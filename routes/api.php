<?php
use App\Http\Controllers\Api\MobileController;
use App\Http\Controllers\ModuleController;
use Illuminate\Support\Facades\Route;
Route::post('/check-bapenda',[ModuleController::class,'bapendaCheck'])->middleware('throttle:10,1');
Route::prefix('mobile')->group(function(){
 Route::get('/connect',[MobileController::class,'connect']);
 Route::get('/health',[MobileController::class,'health']);
 Route::post('/auth/login',[MobileController::class,'login'])->middleware('throttle:5,10');
 Route::get('/officer/taxpayers',[MobileController::class,'taxpayers']);
 Route::post('/officer/taxpayers/status',[MobileController::class,'status']);
 Route::post('/officer/taxpayers/transfer',[MobileController::class,'transfer']);
 Route::post('/officer/transfer-response',[MobileController::class,'transferResponse']);
 Route::get('/officer/dashboard',[MobileController::class,'dashboard']);
 Route::get('/officer/logs',[MobileController::class,'logs']);
 Route::get('/officers',[MobileController::class,'officers']);
 Route::get('/tax',[MobileController::class,'tax']);
});
