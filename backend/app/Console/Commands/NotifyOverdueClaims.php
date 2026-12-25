<?php

namespace App\Console\Commands;

use App\Enums\NotificationType;
use App\Enums\UserRole;
use App\Models\Claim;
use App\Models\User;
use App\Notifications\ClaimNotification;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class NotifyOverdueClaims extends Command
{
    protected $signature = 'claims:notify-overdue';

    protected $description = 'Prévient le gestionnaire de chaque dossier en retard, une seule fois par échéance dépassée';

    public function handle(): int
    {
        $count = 0;

        Claim::query()
            ->overdue()
            ->whereNull('archived_at')
            // Pas encore signalé pour cette échéance (une échéance repoussée puis dépassée est signalée à nouveau)
            ->where(fn (Builder $q) => $q
                ->whereNull('overdue_notified_for')
                ->orWhereColumn('overdue_notified_for', '!=', 'due_at'))
            ->with('manager')
            ->chunkById(100, function ($claims) use (&$count) {
                foreach ($claims as $claim) {
                    DB::transaction(function () use ($claim, &$count) {
                        $claim->overdue_notified_for = $claim->due_at;
                        $claim->save();

                        foreach ($this->recipients($claim) as $recipient) {
                            $recipient->notify(ClaimNotification::for(
                                NotificationType::ClaimOverdue,
                                $claim,
                                ['due_at' => $claim->due_at->toIso8601String()],
                            ));
                        }

                        $count++;
                    });
                }
            });

        $this->info("{$count} dossier(s) en retard signalé(s).");

        return self::SUCCESS;
    }

    /** Le gestionnaire du dossier s'il est actif, sinon les administrateurs actifs. */
    private function recipients(Claim $claim): iterable
    {
        if ($claim->manager?->is_active) {
            return [$claim->manager];
        }

        return User::query()
            ->where('role', UserRole::Admin->value)
            ->where('is_active', true)
            ->get();
    }
}