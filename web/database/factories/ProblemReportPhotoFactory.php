<?php

namespace Database\Factories;

use App\Models\ProblemReport;
use App\Models\ProblemReportPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProblemReportPhoto>
 */
class ProblemReportPhotoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'problem_report_id' => ProblemReport::factory(),
            'path' => 'problem-reports/1/'.fake()->uuid().'.jpg',
            'original_name' => 'photo.jpg',
        ];
    }
}
