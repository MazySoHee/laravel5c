<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        VerifyEmail::toMailUsing(fn ($user, string $url) => (new MailMessage)
            ->subject('Verifikasi email Sakuria')
            ->greeting('Halo ' . $user->name . ',')
            ->line('Ketuk tombol di bawah untuk memastikan email ini milikmu. Setelah itu, email ini bisa dipakai jika kamu lupa PIN.')
            ->action('Verifikasi Email', $url)
            ->line('Jika kamu tidak mendaftar di Sakuria, abaikan email ini.')
            ->salutation('Salam, Sakuria'));

        // Email reset PIN dalam bahasa Indonesia
        ResetPassword::toMailUsing(fn ($user, string $token) => (new MailMessage)
            ->subject('Buat PIN baru Sakuria')
            ->greeting('Halo ' . $user->name . ',')
            ->line('Kami menerima permintaan untuk membuat PIN baru akun Sakuria-mu.')
            ->action('Buat PIN Baru', route('password.reset', ['token' => $token, 'email' => $user->email]))
            ->line('Tautan ini berlaku ' . config('auth.passwords.users.expire') . ' menit.')
            ->line('Jika kamu tidak meminta ini, abaikan email ini. PIN-mu tidak berubah.')
            ->salutation('Salam, Sakuria'));
    }
}
