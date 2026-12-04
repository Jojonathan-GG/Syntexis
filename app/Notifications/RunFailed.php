<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class RunFailed extends Notification
{
    use Queueable;

    public function __construct(
        public string $pipelineName,
        public string $reason,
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
            ->subject("Run failed: {$this->pipelineName}")
            ->markdown('mail.run-failed', [
                'pipelineName' => $this->pipelineName,
                'reason' => $this->reason,
            ]);
    }
}
