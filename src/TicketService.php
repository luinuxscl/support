<?php

namespace Luinuxscl\Support;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Luinuxscl\Support\Events\SupportPublicReplyAdded;
use Luinuxscl\Support\Events\SupportTicketCreated;
use Luinuxscl\Support\Events\SupportTicketStatusChanged;
use Luinuxscl\Support\Models\SupportAttachment;
use Luinuxscl\Support\Models\SupportMessage;
use Luinuxscl\Support\Models\SupportTicket;
use Luinuxscl\Support\Notifications\SupportTicketUpdated;

class TicketService
{
    public const TYPES = ['problem', 'idea', 'question'];

    public const STATUSES = ['received', 'in_progress', 'waiting_for_requester', 'resolved', 'closed'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public function canManage(User $actor): bool
    {
        return $actor->isRoot() || $actor->can('support.manage');
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data, ?UploadedFile $image, string $requestKey): SupportTicket
    {
        if ($existing = SupportTicket::where('request_key', $requestKey)->first()) {
            abort_unless($existing->user_id === $actor->id, 403);

            return $existing;
        }

        $ticket = DB::transaction(function () use ($actor, $data, $image, $requestKey): SupportTicket {
            $ticket = SupportTicket::create([
                'user_id' => $actor->id,
                'type' => $data['type'],
                'status' => 'received',
                'title' => $data['title'],
                'description' => $data['description'],
                'blocking' => $data['blocking'] ?? null,
                'screen' => $data['screen'] ?? null,
                'route_name' => $data['route_name'] ?? null,
                'help_topic' => $data['help_topic'] ?? null,
                'app_version' => $data['app_version'] ?? config('app.version'),
                'window_width' => $data['window_width'] ?? null,
                'window_height' => $data['window_height'] ?? null,
                'locale' => $data['locale'] ?? null,
                'theme' => $data['theme'] ?? null,
                'opened_at' => $data['opened_at'] ?? now(),
                'request_key' => $requestKey,
            ]);
            if ($image) {
                $this->attach($ticket, null, $image);
            }

            return $ticket;
        });

        SupportTicketCreated::dispatch($ticket->id);
        $this->notifyStaff($ticket, $actor, 'created');

        return $ticket;
    }

    public function reply(User $actor, SupportTicket $ticket, string $body, bool $internal, ?UploadedFile $image, string $requestKey): SupportMessage
    {
        $this->authorizeView($actor, $ticket);
        $canManage = $this->canManage($actor);
        abort_if($internal && ! $canManage, 403);
        abort_if(! $canManage && $ticket->status === 'closed', 403);

        if ($existing = SupportMessage::where('request_key', $requestKey)->first()) {
            abort_unless($existing->support_ticket_id === $ticket->id && $existing->user_id === $actor->id, 403);

            return $existing;
        }

        $message = DB::transaction(function () use ($actor, $ticket, $body, $internal, $image, $requestKey): SupportMessage {
            $message = $ticket->messages()->create([
                'user_id' => $actor->id,
                'body' => $body,
                'internal' => $internal,
                'request_key' => $requestKey,
            ]);
            if ($image) {
                $this->attach($ticket, $message, $image);
            }

            return $message;
        });

        if (! $internal) {
            SupportPublicReplyAdded::dispatch($ticket->id, $message->id);
            if ($canManage) {
                $this->notifyRequester($ticket, $actor, 'reply');
            } else {
                $this->notifyStaff($ticket, $actor, 'reply');
            }
        }

        return $message;
    }

    public function changeStatus(User $actor, SupportTicket $ticket, string $status, ?string $resolution, string $requestKey): void
    {
        $this->authorizeView($actor, $ticket);
        abort_unless(in_array($status, self::STATUSES, true), 422);
        $usedKey = DB::table('support_status_changes')->where('request_key', $requestKey)->first();
        if ($usedKey !== null) {
            abort_unless($usedKey->support_ticket_id === $ticket->id && $usedKey->user_id === $actor->id, 403);

            return;
        }

        $ticket->refresh();
        $canManage = $this->canManage($actor);
        $allowed = $canManage ? match ($ticket->status) {
            'received' => ['in_progress', 'waiting_for_requester', 'resolved', 'closed'],
            'in_progress' => ['waiting_for_requester', 'resolved', 'closed'],
            'waiting_for_requester' => ['in_progress', 'resolved', 'closed'],
            'resolved' => ['in_progress', 'closed'],
            'closed' => [],
            default => [],
        } : ($ticket->status === 'resolved' ? ['received'] : []);

        if (! in_array($status, $allowed, true)) {
            throw ValidationException::withMessages(['status' => __('This status transition is not allowed.')]);
        }
        if (in_array($status, ['resolved', 'closed'], true) && blank($resolution)) {
            throw ValidationException::withMessages(['resolution' => __('Explain the resolution or closure.')]);
        }
        $previous = $ticket->status;
        DB::transaction(function () use ($actor, $ticket, $status, $resolution, $requestKey, $previous): void {
            $ticket->update(['status' => $status, 'resolution' => $resolution]);
            DB::table('support_status_changes')->insert([
                'support_ticket_id' => $ticket->id,
                'user_id' => $actor->id,
                'previous_status' => $previous,
                'current_status' => $status,
                'resolution' => $resolution,
                'request_key' => $requestKey,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
        SupportTicketStatusChanged::dispatch($ticket->id, $previous, $status);
        if ($canManage) {
            $this->notifyRequester($ticket, $actor, 'status');
        } else {
            $this->notifyStaff($ticket, $actor, 'reopened');
        }
    }

    public function setPriority(User $actor, SupportTicket $ticket, string $priority): void
    {
        abort_unless($this->canManage($actor), 403);
        abort_unless(in_array($priority, self::PRIORITIES, true), 422);
        $ticket->update(['priority' => $priority]);
    }

    public function authorizeView(User $actor, SupportTicket $ticket): void
    {
        if (! $this->canManage($actor) && $ticket->user_id !== $actor->id) {
            throw (new ModelNotFoundException)->setModel(SupportTicket::class, [$ticket->id]);
        }
    }

    public function authorizeAttachment(User $actor, SupportAttachment $attachment): void
    {
        $this->authorizeView($actor, $attachment->ticket);
        if ($attachment->message?->internal && ! $this->canManage($actor)) {
            throw (new ModelNotFoundException)->setModel(SupportAttachment::class, [$attachment->id]);
        }
    }

    private function attach(SupportTicket $ticket, ?SupportMessage $message, UploadedFile $image): void
    {
        $path = $image->store('support/'.$ticket->id, 'local');
        $ticket->attachments()->create([
            'support_message_id' => $message?->id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $image->getClientOriginalName(),
            'mime_type' => $image->getMimeType() ?? 'application/octet-stream',
            'size' => $image->getSize(),
        ]);
    }

    private function notifyStaff(SupportTicket $ticket, User $actor, string $action): void
    {
        $recipients = User::role(Role::Root->value)
            ->whereKeyNot($actor->id)
            ->get()
            ->merge(
                User::permission('support.manage')
                    ->whereKeyNot($actor->id)
                    ->get()
            )
            ->unique('id');

        foreach ($recipients as $recipient) {
            $recipient->notify(new SupportTicketUpdated($ticket->id, $action));
        }
    }

    private function notifyRequester(SupportTicket $ticket, User $actor, string $action): void
    {
        if ($ticket->user_id !== $actor->id) {
            $ticket->user->notify(new SupportTicketUpdated($ticket->id, $action));
        }
    }
}
