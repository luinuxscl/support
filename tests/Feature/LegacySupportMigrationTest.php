<?php

use App\Models\HelpEntry;
use App\Models\HelpGroup;
use App\Models\KnowledgeDocument;
use App\Models\User;
use App\Support\Notifications\NotificationTypeRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Luinuxscl\Support\Models\SupportTicket;
use Luinuxscl\Support\Notifications\SupportTicketUpdated;

function runLegacySupportMigration(): void
{
    $migration = require base_path('vendor/luinuxscl/support/database/migrations/2026_12_13_000000_migrate_legacy_support_data.php');
    $migration->up();
}

function createLegacyHelpEntry(HelpGroup $group, string $slug, array $overrides = []): HelpEntry
{
    return HelpEntry::create(array_merge([
        'help_group_id' => $group->id,
        'source' => 'lnx',
        'slug' => $slug,
        'type' => str_contains($slug, '.faq.') ? 'faq' : 'article',
        'title_key' => 'help.legacy.title',
        'summary_key' => 'help.legacy.summary',
        'body_key' => 'help.legacy.body',
        'position' => 1,
        'enabled' => true,
        'overridden' => false,
    ], $overrides));
}

it('migrates legacy notifications, help entries, support tickets, and knowledge documents idempotently', function () {
    Queue::fake();

    $author = User::factory()->create();

    $ticket = SupportTicket::factory()->for($author)->create([
        'help_topic' => 'lnx.feedback-support',
    ]);
    $otherTicket = SupportTicket::factory()->for($author)->create([
        'help_topic' => 'demo.unrelated',
    ]);

    $notificationId = (string) Str::uuid();
    DB::table('notifications')->insert([
        'id' => $notificationId,
        'type' => 'App\Notifications\SupportTicketUpdated',
        'notifiable_type' => User::class,
        'notifiable_id' => $author->id,
        'data' => json_encode(['ticket_id' => $ticket->id, 'action' => 'reply'], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $legacyGroup = HelpGroup::create([
        'source' => 'lnx',
        'group_key' => 'support',
        'position' => 1,
        'enabled' => true,
        'overridden' => false,
    ]);

    createLegacyHelpEntry($legacyGroup, 'lnx.feedback-support', [
        'title_es' => 'Título editado por root',
        'body_es' => 'Contenido editado por root',
        'overridden' => true,
    ]);
    createLegacyHelpEntry($legacyGroup, 'lnx.faq.contact-support');
    createLegacyHelpEntry($legacyGroup, 'lnx.faq.request-status');

    $docId = DB::table('knowledge_documents')->insertGetId([
        'title' => 'Soporte',
        'source_type' => 'help',
        'help_slug' => 'lnx.feedback-support',
        'locale' => 'es',
        'content' => 'Contenido indexado',
        'status' => 'indexed',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runLegacySupportMigration();
    runLegacySupportMigration();

    $notification = $author->notifications()->whereKey($notificationId)->firstOrFail();

    expect($notification->type)->toBe(SupportTicketUpdated::class);

    $registry = app(NotificationTypeRegistry::class);

    $this->actingAs($author);
    expect($registry->message($notification))->toBe(__('A support request has a new reply.'))
        ->and($registry->url($notification, $author))->toBe(route('support.show', $ticket->id));

    $this->actingAs($author)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee(__('A support request has a new reply.'));

    $this->actingAs($author)
        ->get($registry->url($notification, $author))
        ->assertOk();

    expect($ticket->fresh()->help_topic)->toBe('support.feedback')
        ->and($otherTicket->fresh()->help_topic)->toBe('demo.unrelated');

    $feedback = HelpEntry::query()->where('slug', 'support.feedback')->firstOrFail();
    expect($feedback->source)->toBe('support')
        ->and($feedback->overridden)->toBeTrue()
        ->and($feedback->title_es)->toBe('Título editado por root')
        ->and($feedback->body_es)->toBe('Contenido editado por root')
        ->and(HelpEntry::query()->whereIn('slug', [
            'lnx.feedback-support',
            'lnx.faq.contact-support',
            'lnx.faq.request-status',
        ])->count())->toBe(0)
        ->and(HelpEntry::query()->where('slug', 'support.faq.contact-support')->value('source'))->toBe('support')
        ->and(HelpEntry::query()->where('slug', 'support.faq.request-status')->value('source'))->toBe('support')
        ->and(KnowledgeDocument::query()->whereKey($docId)->value('help_slug'))->toBe('support.feedback');

    $this->artisan('help:sync')->assertSuccessful();

    expect(HelpEntry::query()->where('slug', 'support.feedback')->count())->toBe(1);

    $afterSync = HelpEntry::query()->where('slug', 'support.feedback')->firstOrFail();
    expect($afterSync->overridden)->toBeTrue()
        ->and($afterSync->title_es)->toBe('Título editado por root')
        ->and($afterSync->body_es)->toBe('Contenido editado por root');
});

it('resolves help entry and knowledge document collisions without losing root edits', function () {
    $legacyGroup = HelpGroup::create([
        'source' => 'lnx',
        'group_key' => 'support',
        'position' => 1,
        'enabled' => true,
        'overridden' => false,
    ]);
    $supportGroup = HelpGroup::create([
        'source' => 'support',
        'group_key' => 'support::help.groups.support',
        'position' => 1,
        'enabled' => true,
        'overridden' => false,
    ]);

    // Case 1: old overridden, new not overridden -> old wins
    createLegacyHelpEntry($legacyGroup, 'lnx.feedback-support', [
        'title_es' => 'Edición antigua',
        'overridden' => true,
    ]);
    createLegacyHelpEntry($supportGroup, 'support.feedback', [
        'source' => 'support',
        'overridden' => false,
    ]);

    // Case 2: old not overridden, new overridden -> new wins
    createLegacyHelpEntry($legacyGroup, 'lnx.faq.contact-support', [
        'overridden' => false,
    ]);
    createLegacyHelpEntry($supportGroup, 'support.faq.contact-support', [
        'source' => 'support',
        'title_es' => 'Edición nueva',
        'overridden' => true,
    ]);

    // Case 3: neither overridden -> old wins
    createLegacyHelpEntry($legacyGroup, 'lnx.faq.request-status', [
        'title_key' => 'old.key.kept',
        'overridden' => false,
    ]);
    createLegacyHelpEntry($supportGroup, 'support.faq.request-status', [
        'source' => 'support',
        'title_key' => 'new.key.replaced',
        'overridden' => false,
    ]);

    // Collision in knowledge_documents on (help_slug, locale)
    DB::table('knowledge_documents')->insert([
        [
            'title' => 'Legacy',
            'source_type' => 'help',
            'help_slug' => 'lnx.feedback-support',
            'locale' => 'es',
            'content' => 'Old',
            'status' => 'indexed',
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'title' => 'New',
            'source_type' => 'help',
            'help_slug' => 'support.feedback',
            'locale' => 'es',
            'content' => 'New',
            'status' => 'indexed',
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    runLegacySupportMigration();

    $feedback = HelpEntry::query()->where('slug', 'support.feedback')->firstOrFail();
    $contact = HelpEntry::query()->where('slug', 'support.faq.contact-support')->firstOrFail();
    $status = HelpEntry::query()->where('slug', 'support.faq.request-status')->firstOrFail();

    expect($feedback->title_es)->toBe('Edición antigua')
        ->and($feedback->source)->toBe('support')
        ->and($contact->title_es)->toBe('Edición nueva')
        ->and($contact->source)->toBe('support')
        ->and($status->title_key)->toBe('old.key.kept')
        ->and($status->source)->toBe('support')
        ->and(KnowledgeDocument::query()->where('help_slug', 'lnx.feedback-support')->count())->toBe(0)
        ->and(KnowledgeDocument::query()->where('help_slug', 'support.feedback')->where('locale', 'es')->count())->toBe(1);
});

it('keeps old entry when both old and new entries have root edits', function () {
    $legacyGroup = HelpGroup::create([
        'source' => 'lnx',
        'group_key' => 'support',
        'position' => 1,
        'enabled' => true,
        'overridden' => false,
    ]);
    $supportGroup = HelpGroup::create([
        'source' => 'support',
        'group_key' => 'support::help.groups.support',
        'position' => 1,
        'enabled' => true,
        'overridden' => false,
    ]);

    createLegacyHelpEntry($legacyGroup, 'lnx.feedback-support', [
        'title_es' => 'Edición antigua prioritaria',
        'overridden' => true,
    ]);
    createLegacyHelpEntry($supportGroup, 'support.feedback', [
        'source' => 'support',
        'title_es' => 'Edición nueva descartada',
        'overridden' => true,
    ]);

    runLegacySupportMigration();

    $feedback = HelpEntry::query()->where('slug', 'support.feedback')->firstOrFail();
    expect($feedback->title_es)->toBe('Edición antigua prioritaria')
        ->and($feedback->source)->toBe('support')
        ->and(HelpEntry::query()->where('slug', 'lnx.feedback-support')->count())->toBe(0);
});

it('does not fail when target tables or columns do not exist', function () {
    Schema::dropIfExists('knowledge_chunks');
    Schema::dropIfExists('knowledge_documents');
    Schema::dropIfExists('help_entries');
    Schema::dropIfExists('notifications');
    Schema::dropIfExists('support_status_changes');
    Schema::dropIfExists('support_attachments');
    Schema::dropIfExists('support_messages');
    Schema::dropIfExists('support_tickets');

    runLegacySupportMigration();

    expect(true)->toBeTrue();
});
