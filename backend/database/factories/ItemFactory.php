<?php

namespace Database\Factories;

use App\Models\Item;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Item>
 */
class ItemFactory extends Factory
{
    /**
     * Define the model's default state.
     * All factories default to a clean pending item with no heuristic flags.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title'            => $this->faker->sentence(4),
            'content'          => $this->faker->paragraph(3),
            'status'           => 'pending',
            'risk_score'       => 0,
            'suggested_action' => 'approve',
            'flags'            => [],
            'reviewer_note'    => null,
            'reviewed_at'      => null,
        ];
    }

    /**
     * State for an approved item.
     */
    public function approved(): static
    {
        return $this->state(fn () => [
            'status'      => 'approved',
            'reviewed_at' => now(),
        ]);
    }

    /**
     * State for a rejected item.
     */
    public function rejected(): static
    {
        return $this->state(fn () => [
            'status'      => 'rejected',
            'reviewed_at' => now(),
        ]);
    }

    /**
     * State for a high-risk item.
     */
    public function highRisk(): static
    {
        return $this->state(fn () => [
            'risk_score'       => 80,
            'suggested_action' => 'reject',
            'flags'            => ['suspicious_keyword', 'multiple_links'],
        ]);
    }
}
