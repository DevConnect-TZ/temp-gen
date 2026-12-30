<?php

namespace Database\Factories;

use App\Models\BucketVideo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BucketVideo>
 */
class BucketVideoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(3),
            'video_path' => 'bucket-videos/'.fake()->uuid().'.mp4',
            'thumbnail_path' => 'bucket-thumbnails/'.fake()->uuid().'.jpg',
        ];
    }
}
