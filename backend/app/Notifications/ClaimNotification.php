<?php

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Claim;
use Illuminate\Notifications\Notification;

class ClaimNotification extends Notification
{
    /** @param array<string, int|string> $extra */
    public function __construct(
        private readonly NotificationType $type,
        private readonly int $claimId,
        private readonly string $claimNumber,
        private readonly array $extra = [],
    ) {}

    /** @param array<string, int|string> $extra */
    public static function for(NotificationType $type, Claim $claim, array $extra = []): self
    {
        return new self($type, $claim->id, $claim->claim_number, $extra);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, int|string> */
    public function toArray(object $notifiable): array
    {
        return array_merge($this->extra, [
            'type' => $this->type->value,
            'claim_id' => $this->claimId,
            'claim_number' => $this->claimNumber,
            'message' => $this->type->message($this->claimNumber),
        ]);
    }
}
