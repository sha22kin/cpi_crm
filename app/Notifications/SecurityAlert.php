<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SecurityAlert extends Notification
{
    private const TEXT = [
        'new_device' => ['নতুন ডিভাইস থেকে লগইন', 'Sign-in from a new device', 'আপনার অ্যাকাউন্টে নতুন একটি ডিভাইস বা ব্রাউজার থেকে লগইন হয়েছে।', 'Your account was signed in to from a new device or browser.'],
        'locked' => ['অনেকবার ভুল পাসওয়ার্ড', 'Many wrong passwords', 'আপনার অ্যাকাউন্টে অনেকবার ভুল পাসওয়ার্ড দেওয়া হয়েছে, তাই লগইন কিছুক্ষণ বন্ধ আছে।', 'Many wrong passwords were tried on your account, so sign-in is paused for a while.'],
        'two_factor_off' => ['২-ধাপ লগইন বন্ধ হয়েছে', 'Two-step sign-in was turned off', 'আপনার অ্যাকাউন্টের ২-ধাপ লগইন বন্ধ করা হয়েছে।', 'Two-step sign-in was turned off for your account.'],
    ];

    public function __construct(public readonly string $kind, private readonly string $time, private readonly string $ip, private readonly string $agent)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$titleBn, $titleEn, $bn, $en] = self::TEXT[$this->kind];

        return (new MailMessage)
            ->subject("নিরাপত্তা সতর্কতা / Security alert — $titleBn / $titleEn")
            ->greeting('আসসালামু আলাইকুম / Hello '.$notifiable->name)
            ->line($bn)
            ->line($en)
            ->line("সময় / Time: {$this->time}")
            ->line("আইপি / IP: {$this->ip}")
            ->line("ব্রাউজার / Browser: {$this->agent}")
            ->line('এটি আপনি না হলে এখনই পাসওয়ার্ড বদলান এবং অফিসে জানান। / If this was not you, change your password now and tell the office.')
            ->salutation('CPI Management & Technology');
    }
}
