<?php

namespace App\Http\Middleware;

use App\Models\WebsiteSetting;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureAppIsActive
{
    /**
     * Block non-superadmin users from accessing an application that is currently in maintenance / under construction.
     */
    public function handle(Request $request, Closure $next, string $appKey): Response
    {
        $isMaintenance = WebsiteSetting::get("app_maintenance_{$appKey}", '0') === '1';

        if (! $isMaintenance) {
            return $next($request);
        }

        if ($request->user()?->hasRole('superadmin')) {
            return $next($request);
        }

        $appNames = [
            'keuangan' => 'Sirkelta Keuangan',
            'wasender' => 'Sirkelta WaSender',
            'solution' => 'Sirkelta Solution',
        ];

        $message = trim((string) WebsiteSetting::get("app_maintenance_{$appKey}_message", ''));
        if ($message === '') {
            $message = 'Aplikasi ini sedang dalam tahap pembangunan & perbaikan untuk meningkatkan kualitas layanan. Silakan kembali beberapa saat lagi.';
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => $message,
                'maintenance' => true,
                'app' => $appKey,
            ], 503);
        }

        return Inertia::render('Portal/AppMaintenance', [
            'appKey' => $appKey,
            'appName' => $appNames[$appKey] ?? 'Aplikasi Sirkelta',
            'message' => $message,
        ])->toResponse($request)->setStatusCode(503);
    }
}
