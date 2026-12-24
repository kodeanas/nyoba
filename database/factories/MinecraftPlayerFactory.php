<?php

namespace Database\Factories;

use App\Models\MinecraftPlayer;
use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MinecraftPlayer>
 */
class MinecraftPlayerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            /** Bawaan: server utama bila sudah ada (kebanyakan tes memakai EvertaleMC). */
            'server_id' => fn (): int => Server::query()->where('slug', Server::PRIMARY_SLUG)->value('id') ?? Server::factory()->create()->id,
            'uuid' => (string) Str::uuid(),
            'name' => fake()->unique()->regexify('[A-Za-z][A-Za-z0-9_]{5,12}'),
            'is_bedrock' => false,
            'first_join_at' => now()->subMonth(),
            'last_seen_at' => now()->subDay(),
        ];
    }

    /**
     * Pemain Bedrock (Floodgate): nama berawalan titik.
     */
    public function bedrock(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => '.'.ltrim($attributes['name'], '.'),
            'is_bedrock' => true,
        ]);
    }
}
