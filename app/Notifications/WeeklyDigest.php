<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WeeklyDigest extends Notification
{
    use Queueable;

    /**
     * @param  array{runs: int, records: int, alerts: int}  $summary
     */
    public function __construct(
        public string $organizationName,
        public array $summary,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Your week in {$this->organizationName}")
            ->markdown('mail.weekly-digest', [
                'organizationName' => $this->organizationName,
                'summary' => $this->summary,
            ]);
    }
}
