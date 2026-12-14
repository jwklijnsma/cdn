<?php

namespace Database\Factories;

use App\Models\DnsRecord;
use App\Models\Site;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DnsRecord> */
class DnsRecordFactory extends Factory
{
    protected $model = DnsRecord::class;

    public function definition(): array
    {
        return ['site_id' => Site::factory(), 'name' => 'www', 'type' => 'A', 'content' => '198.51.100.10', 'ttl' => 300, 'proxied' => true];
    }
}
