<?php

use App\Http\Controllers\Api\AppleWalletWebServiceController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Apple Wallet Web Service v1 Protocol
|--------------------------------------------------------------------------
| Matches PassKit webServiceURL: {APP_URL}/api/apple-wallet
*/
Route::prefix('apple-wallet/v1')->group(function () {
    Route::post('/devices/{deviceLibraryIdentifier}/registrations/{passTypeIdentifier}/{serialNumber}', [AppleWalletWebServiceController::class, 'registerDevice']);
    Route::delete('/devices/{deviceLibraryIdentifier}/registrations/{passTypeIdentifier}/{serialNumber}', [AppleWalletWebServiceController::class, 'unregisterDevice']);
    Route::get('/devices/{deviceLibraryIdentifier}/registrations/{passTypeIdentifier}', [AppleWalletWebServiceController::class, 'updatedPasses']);
    Route::get('/passes/{passTypeIdentifier}/{serialNumber}', [AppleWalletWebServiceController::class, 'latestPass']);
    Route::post('/log', [AppleWalletWebServiceController::class, 'logErrors']);
});
