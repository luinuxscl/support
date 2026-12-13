<?php

namespace Luinuxscl\Support;

use App\Models\User;
use App\Support\Contact\ContactRegistry;
use App\Support\Dashboard\IndicatorRegistry;
use App\Support\Help\HelpRegistry;
use App\Support\Notifications\NotificationTypeRegistry;
use App\Support\Packages\PackageRegistry;
use App\Support\Permissions\PermissionRegistry;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Luinuxscl\Support\Livewire\Index;
use Luinuxscl\Support\Livewire\Panel;
use Luinuxscl\Support\Livewire\Show;
use Luinuxscl\Support\Models\SupportTicket;
use Luinuxscl\Support\Notifications\SupportTicketUpdated;

class SupportServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(TicketService::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'support');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'support');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Livewire::component('support.panel', Panel::class);
        Livewire::component('support.index', Index::class);
        Livewire::component('support.show', Show::class);

        Gate::define('use-support-assistant', fn (User $user): bool => ! $user->isSuspended());

        $this->registerPermissions();
        $this->registerNotifications();
        $this->registerHelp();
        $this->registerContact();
        $this->registerIndicator();
        $this->registerPackage();
    }

    protected function registerPermissions(): void
    {
        $this->app->make(PermissionRegistry::class)->register('support', [
            'support.manage' => [
                'label' => 'support::support.permissions.manage',
                'description' => 'support::support.permissions.manage_help',
                'group' => 'support::support.permissions.group',
            ],
        ]);
    }

    protected function registerNotifications(): void
    {
        $this->app->make(NotificationTypeRegistry::class)->register('support', [
            SupportTicketUpdated::class => [
                'message' => fn (DatabaseNotification $notification): string => match ($notification->data['action'] ?? '') {
                    'created' => __('A new support request was created.'),
                    'reply' => __('A support request has a new reply.'),
                    'status' => __('A support request changed status.'),
                    'reopened' => __('A support request was reopened.'),
                    default => __('A support request was updated.'),
                },
                'url' => function (DatabaseNotification $notification): ?string {
                    $user = auth()->user();

                    if (! $user instanceof User) {
                        return null;
                    }

                    $ticketId = $notification->data['ticket_id'] ?? 0;
                    $query = SupportTicket::query()->whereKey($ticketId);

                    if (! app(TicketService::class)->canManage($user)) {
                        $query->where('user_id', $user->id);
                    }

                    return $query->exists() ? route('support.show', $ticketId) : null;
                },
                'help' => fn (): string => 'support.feedback',
            ],
        ]);
    }

    protected function registerHelp(): void
    {
        $this->app->make(HelpRegistry::class)->register('support', [
            'support.feedback' => [
                'type' => 'article',
                'group' => 'support::help.groups.support',
                'title' => 'support::help.guides.feedback_support.title',
                'summary' => 'support::help.guides.feedback_support.summary',
                'body' => 'support::help.guides.feedback_support.body',
                'order' => 1,
                'route' => 'support.index',
            ],
            'support.faq.contact-support' => [
                'type' => 'faq',
                'group' => 'support::help.groups.support',
                'title' => 'support::help.faq.contact_support.title',
                'summary' => 'support::help.faq.contact_support.summary',
                'body' => 'support::help.faq.contact_support.body',
                'order' => 101,
            ],
            'support.faq.request-status' => [
                'type' => 'faq',
                'group' => 'support::help.groups.support',
                'title' => 'support::help.faq.request_status.title',
                'summary' => 'support::help.faq.request_status.summary',
                'body' => 'support::help.faq.request_status.body',
                'order' => 102,
            ],
            'support.faq.privacy' => [
                'type' => 'faq',
                'group' => 'support::help.groups.support',
                'title' => 'support::help.faq.privacy.title',
                'summary' => 'support::help.faq.privacy.summary',
                'body' => 'support::help.faq.privacy.body',
                'order' => 103,
            ],
        ]);
    }

    protected function registerContact(): void
    {
        $this->app->make(ContactRegistry::class)->register('support', [
            'label' => 'Contact support',
            'icon' => 'chat-bubble-left-ellipsis',
            'event' => 'support-open',
            'component' => 'support.panel',
            'requests_url' => fn (): string => route('support.index', ['mine' => 1]),
        ]);
    }

    protected function registerIndicator(): void
    {
        $this->app->make(IndicatorRegistry::class)->register('support', [
            'tickets' => [
                'order' => 30,
                'resolve' => static function (): array {
                    $tickets = SupportTicket::query()
                        ->whereNotIn('status', ['resolved', 'closed'])
                        ->selectRaw('COUNT(*) AS open')
                        ->selectRaw(
                            'COALESCE(SUM(CASE WHEN created_at < ? AND NOT EXISTS ('
                            .'SELECT 1 FROM support_messages WHERE support_messages.support_ticket_id = support_tickets.id '
                            .'AND support_messages.internal = ? AND support_messages.user_id <> support_tickets.user_id'
                            .') THEN 1 ELSE 0 END), 0) AS unanswered',
                            [now()->subDay(), false],
                        )
                        ->first();

                    $open = (int) ($tickets?->getAttribute('open') ?? 0);
                    $unanswered = (int) ($tickets?->getAttribute('unanswered') ?? 0);

                    return [
                        'label' => __('Open tickets'),
                        'value' => (string) Number::format($open),
                        'description' => $open === 0
                            ? __('No open tickets.')
                            : __(':count without a reply for over 24 h', ['count' => $unanswered]),
                        'tone' => $open > 0 && $unanswered > 0 ? 'warning' : 'muted',
                        'href' => route('support.index'),
                    ];
                },
            ],
        ]);
    }

    protected function registerPackage(): void
    {
        $this->app->make(PackageRegistry::class)->register('support', [
            'name' => 'luinuxscl/support',
            'label' => 'support::support.package.label',
            'description' => 'support::support.package.description',
            'repository' => 'luinuxscl/support',
            'url' => 'https://github.com/luinuxscl/support',
        ]);
    }
}
