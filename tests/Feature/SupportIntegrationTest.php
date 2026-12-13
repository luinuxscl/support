<?php

use App\Ai\AiErrorCategorizer;
use App\Ai\AiGateway;
use App\Enums\Role;
use App\Models\User;
use App\Support\Contact\ContactRegistry;
use App\Support\Navigation\MenuResolver;
use App\Support\Notifications\NotificationTypeRegistry;
use Database\Seeders\NavigationSeeder;
use Database\Seeders\RolePermissionSeeder;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Luinuxscl\Support\Ai\SupportAssistant;
use Luinuxscl\Support\Ai\SupportAssistantAgent;
use Luinuxscl\Support\Models\SupportTicket;
use Luinuxscl\Support\Notifications\SupportTicketUpdated;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(NavigationSeeder::class);
});

it('registers the support contact channel', function () {
    $channel = app(ContactRegistry::class)->current();

    expect($channel)->not->toBeNull()
        ->and($channel['source'])->toBe('support')
        ->and($channel['icon'])->toBe('chat-bubble-left-ellipsis')
        ->and($channel['event'])->toBe('support-open')
        ->and($channel['component'])->toBe('support.panel')
        ->and($channel['requests_url'])->toBe(route('support.index', ['mine' => 1]));
});

it('shows the support menu item only to users with support.manage or root', function () {
    $this->artisan('navigation:sync')->assertSuccessful();

    $root = User::factory()->create();
    $root->assignRole(Role::Root);

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);

    $regular = User::factory()->create();

    $hrefsFor = fn (User $user): array => collect(app(MenuResolver::class)->resolve($user))
        ->flatMap(fn (array $group): array => $group['items'])
        ->pluck('href')
        ->all();

    expect($hrefsFor($root))->toContain(route('support.index'))
        ->and($hrefsFor($admin))->toContain(route('support.index'))
        ->and($hrefsFor($regular))->not->toContain(route('support.index'));
});

it('returns notification url only for the ticket author or staff and null for others', function () {
    $author = User::factory()->create();
    $other = User::factory()->create();
    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);

    $ticket = SupportTicket::factory()->for($author)->create();
    $author->notify(new SupportTicketUpdated($ticket->id, 'reply'));
    $notification = $author->notifications()->firstOrFail();

    $registry = app(NotificationTypeRegistry::class);

    expect($registry->message($notification))->toBe(__('A support request has a new reply.'))
        ->and($registry->helpTopic($notification))->toBe('support.feedback');

    $this->actingAs($author);
    expect($registry->url($notification, $author))->toBe(route('support.show', $ticket->id));

    $this->actingAs($admin);
    expect($registry->url($notification, $admin))->toBe(route('support.show', $ticket->id));

    $this->actingAs($other);
    expect($registry->url($notification, $other))->toBeNull();
});

it('calls AiGateway with application text_assistant from SupportAssistant', function () {
    $gateway = $this->mock(AiGateway::class);
    $gateway->shouldReceive('isReady')->once()->andReturn(true);
    $gateway->shouldReceive('prompt')
        ->once()
        ->withArgs(function ($agent, string $prompt, ?string $model, array $capabilities, ?int $timeout, ?string $application): bool {
            return $agent instanceof SupportAssistantAgent
                && $application === 'text_assistant'
                && str_contains($prompt, 'Improve this support request and suggest a short title.');
        })
        ->andReturn(new AgentResponse('inv-1', "Title: Better title\nDescription: Better description.", new TextUsage, new Meta));

    $assistant = new SupportAssistant($gateway, app(AiErrorCategorizer::class));
    $result = $assistant->suggest('Help me');

    expect($result['status'])->toBe('success')
        ->and($result['text'])->toBe("Title: Better title\nDescription: Better description.");
});

it('publishes the menu entry without adding its own group', function () {
    $this->artisan('navigation:sync')->assertSuccessful();

    $admin = User::factory()->create();
    $admin->assignRole(Role::Admin);

    $group = collect(app(MenuResolver::class)->resolve($admin))
        ->first(fn (array $group): bool => collect($group['items'])->contains('href', route('support.index')));

    expect($group['label'] ?? null)->toBeNull();
});
