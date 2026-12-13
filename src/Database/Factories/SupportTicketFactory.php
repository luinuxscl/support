<?php

namespace Luinuxscl\Support\Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Luinuxscl\Support\Models\SupportTicket;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    protected $model = SupportTicket::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'problem',
            'status' => 'received',
            'title' => fake()->sentence(),
            'description' => fake()->paragraph(),
            'request_key' => (string) Str::uuid(),
        ];
    }
}
