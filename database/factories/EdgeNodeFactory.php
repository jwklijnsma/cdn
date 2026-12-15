<?php

namespace Database\Factories;

use App\Models\EdgeNode;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EdgeNode> */
class EdgeNodeFactory extends Factory
{
    protected $model = EdgeNode::class;

    public function definition(): array
    {
        $n = $this->faker->unique()->numberBetween(1, 250);

        return [
            'provider_id' => Provider::factory(),
            'name' => 'edge-'.$n,
            'location' => 'Amsterdam, NL',
            'ipv4' => '192.0.2.'.$n,
            'weight' => 100,
            'priority' => 1,
            'state' => 'active',
            'token_hash' => hash('sha256', 'token-'.$n),
        ];
    }
}
