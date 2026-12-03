<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        $services = [];

        try {
            DB::connection()->getPdo();
            $services['mysql'] = 'ok';
        } catch (Throwable) {
            $services['mysql'] = 'error';
        }

        try {
            Redis::connection()->ping();
            $services['redis'] = 'ok';
        } catch (Throwable) {
            $services['redis'] = 'error';
        }

        $healthy = ! in_array('error', $services, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'services' => $services,
        ], $healthy ? 200 : 503);
    });
});
