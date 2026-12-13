<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\Help\HelpRegistry;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;
use Luinuxscl\Support\Livewire\Panel;
use Luinuxscl\Support\Models\SupportTicket;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

it('keeps the help topic as context when the request is sent', function () {
    $owner = User::factory()->create();
    $root = User::factory()->create();
    $root->assignRole(Role::Root);

    Livewire::actingAs($owner)->test(Panel::class)
        ->call('open', ['help_topic' => 'demo.user-management'])
        ->assertSet('helpTopic', 'demo.user-management')
        ->set('type', 'question')
        ->set('title', 'I need more detail')
        ->set('description', 'The guide did not cover my case.')
        ->call('submit')
        ->assertHasNoErrors();

    $ticket = SupportTicket::firstOrFail();

    expect($ticket->help_topic)->toBe('demo.user-management');

    $this->actingAs($owner)->get(route('support.show', $ticket))
        ->assertOk()
        ->assertDontSee('Tema de ayuda');

    $this->actingAs($root)->get(route('support.show', $ticket))
        ->assertOk()
        ->assertSee('Tema de ayuda')
        ->assertSee('demo.user-management');
});

it('registers support guides and faq entries in the help registry', function () {
    $slugs = array_column(app(HelpRegistry::class)->declared(), 'slug');

    expect($slugs)->toContain(
        'support.feedback',
        'support.faq.contact-support',
        'support.faq.request-status',
        'support.faq.privacy',
    );
});
