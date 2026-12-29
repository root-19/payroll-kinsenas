<?php

namespace App\Notifications;

use App\Support\Portal\PortalAccess;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PortalInvite extends Notification
{
    public function __construct(private readonly string $company, private readonly string $link) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Set up your {$this->company} employee account")
            ->greeting('Hello,')
            ->line("{$this->company} invited you to its employee portal. You can see your payslips, attendance and leave there.")
            ->action('Set a password', $this->link)
            ->line('This link works once, for '.PortalAccess::LINK_DAYS.' days. Do not forward it: anyone who has it can open your account.')
            ->line('If you do not work for this company, ignore this email.');
    }
}
