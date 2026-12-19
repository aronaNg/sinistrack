<?php

namespace Tests\Unit;

use App\Enums\ClaimStatus;
use PHPUnit\Framework\TestCase;

class ClaimStatusTest extends TestCase
{
    public function test_final_statuses_have_no_transitions(): void
    {
        foreach ([ClaimStatus::Closed, ClaimStatus::Cancelled] as $status) {
            $this->assertTrue($status->isFinal());
            $this->assertSame([], $status->allowedTransitions());
            $this->assertSame([], $status->manualTransitions());
        }
    }

    public function test_manual_transitions_are_always_allowed_transitions(): void
    {
        foreach (ClaimStatus::cases() as $status) {
            foreach ($status->manualTransitions() as $target) {
                $this->assertTrue($status->canTransitionTo($target), "{$status->value} → {$target->value}");
            }
        }
    }

    public function test_every_open_status_can_be_cancelled_manually(): void
    {
        foreach (ClaimStatus::cases() as $status) {
            if ($status->isFinal()) {
                continue;
            }

            $this->assertContains(ClaimStatus::Cancelled, $status->allowedTransitions());
            $this->assertContains(ClaimStatus::Cancelled, $status->manualTransitions());
        }
    }

    public function test_every_status_is_reachable_from_declared(): void
    {
        $seen = [ClaimStatus::Declared->value => true];
        $queue = [ClaimStatus::Declared];

        while ($queue) {
            $current = array_shift($queue);

            foreach ($current->allowedTransitions() as $next) {
                if (! isset($seen[$next->value])) {
                    $seen[$next->value] = true;
                    $queue[] = $next;
                }
            }
        }

        $this->assertCount(count(ClaimStatus::cases()), $seen);
    }
}
