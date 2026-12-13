<?php

use App\Enums\Role;
use App\Livewire\Dashboard\Operations;
use App\Models\AiUsageEvent;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Luinuxscl\Support\Models\SupportMessage;
use Luinuxscl\Support\Models\SupportTicket;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('registers the tickets indicator in order 30 and computes open and unanswered counts', function () {
    $root = User::factory()->create();
    $root->assignRole(Role::Root);
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);
    User::factory()->create()->forceFill(['suspended_at' => now()])->save();

    DB::table('roles')->insert(['name' => 'editor', 'guard_name' => 'web', 'is_system' => false, 'created_at' => now(), 'updated_at' => now()]);

    $author = User::factory()->create();
    SupportTicket::factory()->create(['user_id' => $author->id, 'created_at' => now()->subDays(2)]);
    $answered = SupportTicket::factory()->create(['user_id' => $author->id, 'created_at' => now()->subDays(2)]);
    SupportMessage::query()->create([
        'support_ticket_id' => $answered->id,
        'user_id' => $root->id,
        'body' => 'respuesta',
        'internal' => false,
        'request_key' => (string) str()->uuid(),
    ]);
    SupportTicket::factory()->create(['user_id' => $author->id, 'status' => 'closed', 'created_at' => now()->subDays(5)]);
    SupportTicket::factory()->create(['user_id' => $author->id, 'created_at' => now()]);

    AiUsageEvent::factory()->count(2)->create(['recorded_at' => now(), 'total_tokens' => 1500]);

    $component = Livewire::actingAs($root)->test(Operations::class);
    $indicators = collect($component->viewData('indicators'))->keyBy('key');

    expect($indicators->keys()->all())->toBe(['users', 'roles', 'tickets', 'ai'])
        ->and($indicators['tickets']['href'])->toBe(route('support.index'))
        ->and($indicators['tickets']['value'])->toBe('3')
        ->and($indicators['tickets']['description'])->toContain('1 sin respuesta')
        ->and($indicators['tickets']['tone'])->toBe('warning');
});
