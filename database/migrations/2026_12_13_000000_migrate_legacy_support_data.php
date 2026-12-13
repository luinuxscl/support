<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Luinuxscl\Support\Notifications\SupportTicketUpdated;

return new class extends Migration
{
    private const LEGACY_NOTIFICATION = 'App\Notifications\SupportTicketUpdated';

    /** @var array<string, string> */
    private const SLUG_MAP = [
        'lnx.feedback-support' => 'support.feedback',
        'lnx.faq.contact-support' => 'support.faq.contact-support',
        'lnx.faq.request-status' => 'support.faq.request-status',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->migrateNotifications();
        $this->migrateSupportTickets();
        $this->migrateHelpEntries();
        $this->migrateKnowledgeDocuments();
    }

    private function migrateNotifications(): void
    {
        if (! Schema::hasTable('notifications') || ! Schema::hasColumn('notifications', 'type')) {
            return;
        }

        DB::table('notifications')
            ->where('type', self::LEGACY_NOTIFICATION)
            ->update(['type' => SupportTicketUpdated::class]);
    }

    private function migrateSupportTickets(): void
    {
        if (! Schema::hasTable('support_tickets') || ! Schema::hasColumn('support_tickets', 'help_topic')) {
            return;
        }

        foreach (self::SLUG_MAP as $oldSlug => $newSlug) {
            DB::table('support_tickets')
                ->where('help_topic', $oldSlug)
                ->update(['help_topic' => $newSlug]);
        }
    }

    private function migrateHelpEntries(): void
    {
        if (! Schema::hasTable('help_entries') || ! Schema::hasColumn('help_entries', 'slug')) {
            return;
        }

        $hasSource = Schema::hasColumn('help_entries', 'source');
        $hasOverridden = Schema::hasColumn('help_entries', 'overridden');

        foreach (self::SLUG_MAP as $oldSlug => $newSlug) {
            DB::transaction(function () use ($oldSlug, $newSlug, $hasSource, $hasOverridden): void {
                $old = DB::table('help_entries')->where('slug', $oldSlug)->first();

                if ($old === null) {
                    return;
                }

                $new = DB::table('help_entries')->where('slug', $newSlug)->first();

                if ($new === null) {
                    $this->promoteHelpEntry((int) $old->id, $newSlug, $hasSource);

                    return;
                }

                $oldOverridden = $hasOverridden && (bool) $old->overridden;
                $newOverridden = $hasOverridden && (bool) $new->overridden;

                // Keep whichever row has root edits; if neither or both do, keep the legacy row.
                if (! $oldOverridden && $newOverridden) {
                    DB::table('help_entries')->where('id', $old->id)->delete();

                    if ($hasSource && $new->source !== 'support') {
                        DB::table('help_entries')->where('id', $new->id)->update(['source' => 'support']);
                    }

                    return;
                }

                DB::table('help_entries')->where('id', $new->id)->delete();
                $this->promoteHelpEntry((int) $old->id, $newSlug, $hasSource);
            });
        }
    }

    private function promoteHelpEntry(int $id, string $newSlug, bool $hasSource): void
    {
        $update = ['slug' => $newSlug];

        if ($hasSource) {
            $update['source'] = 'support';
        }

        DB::table('help_entries')->where('id', $id)->update($update);
    }

    private function migrateKnowledgeDocuments(): void
    {
        if (! Schema::hasTable('knowledge_documents') || ! Schema::hasColumn('knowledge_documents', 'help_slug')) {
            return;
        }

        $hasLocale = Schema::hasColumn('knowledge_documents', 'locale');

        foreach (self::SLUG_MAP as $oldSlug => $newSlug) {
            DB::transaction(function () use ($oldSlug, $newSlug, $hasLocale): void {
                $documents = DB::table('knowledge_documents')->where('help_slug', $oldSlug)->get();

                foreach ($documents as $document) {
                    $conflict = DB::table('knowledge_documents')
                        ->where('help_slug', $newSlug)
                        ->when($hasLocale, fn ($query) => $document->locale === null
                            ? $query->whereNull('locale')
                            : $query->where('locale', $document->locale))
                        ->exists();

                    if ($conflict) {
                        DB::table('knowledge_documents')->where('id', $document->id)->delete();
                    } else {
                        DB::table('knowledge_documents')->where('id', $document->id)->update(['help_slug' => $newSlug]);
                    }
                }
            });
        }
    }
};
