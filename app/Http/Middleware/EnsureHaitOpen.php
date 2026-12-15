<?php

namespace App\Http\Middleware;

use App\Domain\Hait\HaitSettings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** While HAIT is switched off (hait_settings.hait_enabled), only admins may use it, as the legacy hait_guard_api(). */
class EnsureHaitOpen
{
    public function __construct(private HaitSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->enabled() && $request->user()?->role !== 'admin') {
            return response()->json(['message' => 'โมดูล HAIT ยังไม่เปิดให้ใช้งาน'], 403);
        }

        return $next($request);
    }
}
