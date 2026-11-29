<?php

namespace Database\Factories;

use App\Enums\FinanceKind;
use App\Models\Event;
use App\Models\FinanceTransaction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FinanceTransaction>
 */
class FinanceTransactionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'kind' => FinanceKind::Expense,
            'occurred_on' => '2026-12-01',
            'description' => 'Belanja '.fake()->words(2, true),
            'amount' => 250000,
        ];
    }
}
