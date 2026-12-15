<?php

namespace Database\Factories;

use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Provider> */
class ProviderFactory extends Factory
{
    protected $model = Provider::class;

    public function definition(): array
    {
        return ['name' => 'Provider '.$this->faker->unique()->numberBetween(1, 99999), 'kind' => 'vm', 'vendor' => 'Example Cloud'];
    }
}
