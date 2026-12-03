<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * A notice on the person's bell (the new back office's notifications). Stored in the shape the classic panel stored its
 * notices in, so the bell reads old and new ones alike: title, body, status, and an "open" action with the page's address.
 * Queued, as the classic panel's were (classic removal part 5).
 */
final class BellNotice extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param  array<string, mixed>  $data */
    public function __construct(public array $data) {}

    /** @param  iterable<User>|User|null  $people */
    public static function send(iterable|User|null $people, string $title, ?string $body = null, ?string $url = null, string $label = 'Open', ?string $status = null): void
    {
        $notice = new self([
            'actions' => $url ? [['name' => 'open', 'label' => $label, 'url' => $url]] : [],
            'body' => $body, 'duration' => 'persistent', 'status' => $status, 'title' => $title, 'format' => 'filament',
        ]);
        foreach ($people instanceof User ? [$people] : ($people ?? []) as $person) {
            $person->notify($notice);
        }
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return $this->data;
    }
}
