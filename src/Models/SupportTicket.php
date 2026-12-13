<?php

namespace Luinuxscl\Support\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Luinuxscl\Support\Database\Factories\SupportTicketFactory;

/**
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $status
 * @property string|null $priority
 * @property string $title
 * @property string $description
 * @property bool|null $blocking
 * @property string|null $screen
 * @property string|null $route_name
 * @property string|null $help_topic
 * @property string|null $app_version
 * @property int|null $window_width
 * @property int|null $window_height
 * @property string|null $locale
 * @property string|null $theme
 * @property Carbon|null $opened_at
 * @property string|null $resolution
 * @property string $request_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SupportTicket extends Model
{
    /** @use HasFactory<SupportTicketFactory> */
    use HasFactory;

    protected $guarded = [];

    protected static function newFactory(): SupportTicketFactory
    {
        return SupportTicketFactory::new();
    }

    protected function casts(): array
    {
        return ['blocking' => 'boolean', 'opened_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SupportMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportMessage::class);
    }

    /** @return HasMany<SupportAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportAttachment::class);
    }
}
