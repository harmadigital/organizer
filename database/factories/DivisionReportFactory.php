<?php

namespace Database\Factories;

use App\Models\Division;
use App\Models\DivisionReport;
use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DivisionReport>
 */
class DivisionReportFactory extends Factory
{
    /**
     * Define the model's default state. The division is made in the same event.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'division_id' => fn (array $attributes) => Division::factory()->create(['event_id' => $attributes['event_id']])->getKey(),
            'summary' => fake()->sentence(12),
            'obstacles' => fake()->sentence(8),
            'recommendations' => fake()->sentence(8),
        ];
    }
}
