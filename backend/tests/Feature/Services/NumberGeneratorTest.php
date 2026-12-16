<?php

namespace Tests\Feature\Services;

use App\Services\NumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NumberGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_numbers_start_at_one_and_increment(): void
    {
        $generator = app(NumberGenerator::class);

        $this->assertSame(1, $generator->next('client'));
        $this->assertSame(2, $generator->next('client'));
        $this->assertSame(3, $generator->next('client'));
    }

    public function test_sequences_are_independent_per_name_and_scope(): void
    {
        $generator = app(NumberGenerator::class);

        $this->assertSame(1, $generator->next('claim', '2026'));
        $this->assertSame(2, $generator->next('claim', '2026'));
        $this->assertSame(1, $generator->next('claim', '2027'));
        $this->assertSame(1, $generator->next('client'));
        $this->assertSame(3, $generator->next('claim', '2026'));
    }
}
