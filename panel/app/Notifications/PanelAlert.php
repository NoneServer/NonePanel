<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Panel bildirimi: zil + (olay türü için açıksa ve SMTP ayarlıysa) e-posta */
class PanelAlert extends Notification
{
    use Queueable;

    public function __construct(
        public string $event,      // App\Services\Alerts::EVENTS anahtarı
        public string $level,      // info | warning | critical
        public string|array $title,   // metin ya da Alerts::tr() tanımı
        public string|array $body,
        public ?string $url,
        public string $key,
        public bool $mail = false,
    ) {}

    public function via(object $notifiable): array
    {
        return $this->mail ? ['database', 'mail'] : ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $d = ['event' => $this->event, 'level' => $this->level, 'title' => \App\Services\Alerts::text($this->title), 'body' => \App\Services\Alerts::text($this->body), 'url' => $this->url, 'key' => $this->key];
        if (is_array($this->title)) {
            $d['title_t'] = $this->title;
        }
        if (is_array($this->body)) {
            $d['body_t'] = $this->body;
        }

        return $d;
    }

    public function toMail(object $notifiable): \App\Mail\NpMail
    {
        // e-posta, alıcının dilinde
        $r = \App\Support\Locale::using(\App\Support\Locale::for($notifiable), fn () => \App\Services\MailTemplates::render('admin_alert', [
            'baslik' => \App\Services\Alerts::text($this->title), 'mesaj' => \App\Services\Alerts::text($this->body),
            'seviye' => \App\Services\MailTemplates::levelName($this->level), '_level' => $this->level,
            'olay' => __(\App\Services\Alerts::EVENTS[$this->event][0] ?? $this->event),
        ], \App\Support\Panel::publicUrl($this->url)));

        return (new \App\Mail\NpMail($r))->to($notifiable->email);
    }
}
