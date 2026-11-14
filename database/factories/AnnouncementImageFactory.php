<?php

namespace Database\Factories;

use App\Models\Announcement;
use App\Models\AnnouncementImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AnnouncementImage> */
class AnnouncementImageFactory extends Factory
{
    public function definition(): array
    {
        return ['announcement_id' => Announcement::factory(), 'path' => 'announcements/'.fake()->uuid().'.jpg', 'mime_type' => 'image/jpeg'];
    }
}
