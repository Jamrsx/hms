<?php

namespace Database\Factories;

use App\Enums\ProblemReportStatus;
use App\Models\ProblemReport;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProblemReport>
 */
class ProblemReportFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'reported_by' => User::factory()->supervisor(),
            'description' => fake()->sentence(),
            'status' => ProblemReportStatus::Open,
        ];
    }

    public function resolved(?User $by = null): static
    {
        return $this->state(fn () => [
            'status' => ProblemReportStatus::Resolved,
            'resolved_by' => $by->id ?? User::factory()->frontOffice(),
            'resolved_at' => now(),
        ]);
    }
}
