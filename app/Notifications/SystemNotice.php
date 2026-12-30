<?php

namespace App\Notifications;

use App\Services\Settings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SystemNotice extends Notification
{
    public function __construct(public string $title, public string $body, public ?string $url = null) {}

    public function via(object $notifiable): array
    {
        return app(Settings::class)->bool('mail_notifications') ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $m = (new MailMessage)->subject($this->title)->line($this->body);

        return $this->url ? $m->action('Buka aplikasi', url($this->url)) : $m;
    }
}
