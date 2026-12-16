<?php

namespace App\Providers;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Her yetki için bir kapı: route'ta can:..., ekranda @can(...) ile kullanılır.
        foreach (Role::allPermissions() as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // Aynı hesaba dakikada 5, aynı adresten (bütün hesaplara) dakikada 30 deneme.
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by('hesap:' . mb_strtolower((string) $request->input('email')) . '|' . $request->ip()),
            Limit::perMinute(30)->by('adres:' . $request->ip()),
        ]);

        Event::listen(fn (Login $event) => AuditLog::record('login', 'Giriş yaptı', userId: $event->user->id));
        Event::listen(fn (Logout $event) => $event->user && AuditLog::record('logout', 'Çıkış yaptı', userId: $event->user->id));

        // Denenen e-posta yazılır, şifre asla yazılmaz.
        Event::listen(fn (Failed $event) => AuditLog::record(
            'login_failed',
            'Hatalı giriş denemesi: ' . ($event->credentials['email'] ?? ''),
            userId: $event->user?->id,
        ));
    }
}
