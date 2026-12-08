<?php

namespace App\Notifications\Channels;

use App\Notifications\EmailBolehGagal;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The mail channel, except that a flow notification which cannot be emailed
 * (wrong SMTP settings, server down) is only logged: the action that sent it
 * still goes through, and the notification still shows in the app. Account
 * emails (verification, password reset) still fail loudly.
 */
class EmailAman extends MailChannel
{
    public function send($notifiable, Notification $notification)
    {
        if (! $notification instanceof EmailBolehGagal) {
            return parent::send($notifiable, $notification);
        }

        try {
            return parent::send($notifiable, $notification);
        } catch (Throwable $e) {
            Log::warning('Email notifikasi gagal dikirim; notifikasi tetap tampil di aplikasi.', [
                'notifikasi' => class_basename($notification),
                'penerima' => $notifiable->email ?? null,
                'galat' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
