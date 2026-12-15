<?php

namespace Database\Factories;

use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Site> */
class SiteFactory extends Factory
{
    protected $model = Site::class;

    public function definition(): array
    {
        return ['domain' => 'site'.$this->faker->unique()->numberBetween(1, 99999).'.example', 'steering' => 'geo'];
    }
}
