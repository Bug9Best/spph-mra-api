<?php

use App\Application\Shared\ConflictException;
use App\Application\Shared\ForbiddenException;
use App\Application\Shared\NotFoundException;
use App\Domain\Shared\DomainException;
use App\Http\Middleware\ConfiguredTrustProxies;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureHaitOpen;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(TrustProxies::class, ConfiguredTrustProxies::class);
        $middleware->statefulApi();
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'hait' => EnsureHaitOpen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (DomainException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage(), 'errors' => [($e->field ?? 'general') => [$e->getMessage()]]], 422)
            : null);
        $exceptions->render(fn (ForbiddenException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage()], 403)
            : null);
        $exceptions->render(fn (NotFoundException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage()], 404)
            : null);
        $exceptions->render(fn (ConflictException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => $e->getMessage()], 409)
            : null);
        // A row still referenced elsewhere (e.g. a department its wards point to) cannot be deleted.
        $exceptions->render(fn (QueryException $e, Request $request) => $request->is('api/*') && $e->getCode() === '23000'
            ? response()->json(['message' => 'ไม่สามารถลบหรือแก้ไขได้ เนื่องจากข้อมูลนี้ถูกใช้งานอยู่'], 409)
            : null);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
