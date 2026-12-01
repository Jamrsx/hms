<?php

namespace Database\Factories;

use App\Enums\RequestSide;
use App\Enums\StaffRequestStatus;
use App\Models\StaffRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffRequest>
 */
class StaffRequestFactory extends Factory
{
    /**
     * An open request from Front Office to housekeeping.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_user_id' => User::factory()->frontOffice(),
            'to_side' => RequestSide::Housekeeping,
            'message' => fake()->sentence(),
            'status' => StaffRequestStatus::Open,
        ];
    }

    public function confirmed(?User $by = null): static
    {
        return $this->state(fn () => [
            'status' => StaffRequestStatus::Confirmed,
            'confirmed_by' => $by->id ?? User::factory()->supervisor(),
            'confirmed_at' => now(),
        ]);
    }
}
