<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
use App\Notifications\Channels\EmailAman;
use App\Services\IdentitasAplikasi;
use App\Services\PencatatAktivitas;
use App\Services\PengaturanEmail;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(IdentitasAplikasi::class);
        $this->app->singleton(PencatatAktivitas::class);
        $this->app->singleton(PengaturanEmail::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->make(IdentitasAplikasi::class)->terapkanKeConfig();
        $this->app->make(PengaturanEmail::class)->terapkanKeConfig();
        $this->catatAktivitas();
        // A flow notification whose email fails is logged, not thrown (see EmailAman).
        Notification::extend('mail', fn ($app) => $app->make(EmailAman::class));

        Gate::define('kelola-pengumuman', fn (User $user) => $user->hasRole(Role::ADMIN_LPPM, Role::OPERATOR));
        Gate::define('unduh-data', fn (User $user) => $user->hasRole(
            Role::ADMIN_LPPM, Role::OPERATOR, Role::KEUANGAN, Role::PIMPINAN, Role::PIMPINAN_UNIT,
        ));
        Gate::define('lihat-data-dosen', fn (User $user) => $user->hasRole(Role::ADMIN_LPPM, Role::OPERATOR, Role::PIMPINAN_UNIT));
        Gate::define('lihat-rekap-riwayat', fn (User $user) => $user->hasRole(
            Role::ADMIN_LPPM, Role::OPERATOR, Role::PIMPINAN, Role::PIMPINAN_UNIT,
        ));
    }

    /**
     * Every app record added, changed, deleted or restored, and every sign-in,
     * goes to the activity log.
     */
    private function catatAktivitas(): void
    {
        $pencatat = fn () => $this->app->make(PencatatAktivitas::class);

        foreach (['created' => 'dibuat', 'updated' => 'diubah', 'deleted' => 'dihapus', 'restored' => 'dipulihkan'] as $peristiwa => $aksi) {
            Event::listen("eloquent.{$peristiwa}: *", function (string $nama, array $data) use ($pencatat, $aksi) {
                $pencatat()->catatModel($aksi, $data[0]);
            });
        }

        Event::listen(Login::class, fn (Login $e) => $e->user instanceof User ? $pencatat()->catat('masuk', $e->user) : null);
        Event::listen(Logout::class, fn (Logout $e) => $e->user instanceof User ? $pencatat()->catat('keluar', $e->user) : null);
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => $e->user instanceof User ? $pencatat()->catat('reset_password', $e->user) : null);
        Event::listen(Failed::class, fn (Failed $e) => $pencatat()->catat('gagal_masuk', $e->user instanceof User ? $e->user : null,
            'Email: '.Str::limit((string) ($e->credentials['email'] ?? '-'), 200)));
        Event::listen(Lockout::class, fn (Lockout $e) => $pencatat()->catat('terkunci', null,
            'Email: '.Str::limit((string) $e->request->input('email', '-'), 200)));
    }
}
