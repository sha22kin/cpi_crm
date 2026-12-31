<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class StudentResetPassword extends Notification
{
    public function __construct(private readonly string $token)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $path = route('student.password.reset', ['token' => $this->token, 'email' => $notifiable->email], false);
        // On the live site the address comes from APP_URL, never from the request (a forged Host header).
        $url = app()->isProduction() ? rtrim((string) config('app.url'), '/').$path : url($path);
        $minutes = (int) config('auth.passwords.students.expire');

        return (new MailMessage)
            ->subject('পাসওয়ার্ড রিসেট / Password reset — CPI Student Panel')
            ->greeting('আসসালামু আলাইকুম / Hello '.$notifiable->name)
            ->line('আপনার স্টুডেন্ট প্যানেলের পাসওয়ার্ড রিসেট করতে নিচের বোতামে চাপুন।')
            ->line('Click the button below to set a new password for your student panel.')
            ->action('নতুন পাসওয়ার্ড দিন / Set new password', $url)
            ->line("এই লিংক {$minutes} মিনিট কাজ করবে। / This link works for {$minutes} minutes.")
            ->line('আপনি অনুরোধ না করে থাকলে এই ইমেইল উপেক্ষা করুন। / If you did not ask for this, ignore this e-mail.')
            ->salutation('CPI Management & Technology');
    }
}
