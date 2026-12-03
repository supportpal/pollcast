<?php declare(strict_types=1);

namespace SupportPal\Pollcast\Model;

use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property-read string $id
 * @property-read string $channel_id
 * @property-read string $member_id
 * @property-read string $event
 * @property-read mixed[] $payload
 * @property-read Carbon $created_at
 */
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory, HasUuids;

    /** @var string */
    protected $table = 'pollcast_message_queue';

    /** @var string */
    protected $keyType = 'string';

    /** @var bool */
    public $incrementing = false;

    /** @var string[] */
    protected $guarded = [];

    /** @var list<string> */
    protected $fillable = ['channel_id', 'member_id', 'socket_id', 'event', 'payload'];

    /** @var list<string> */
    protected $hidden = ['socket_id'];

    /** @var array<string, string> */
    protected $casts = [
        'channel_id' => 'string',
        'member_id'  => 'string',
        'socket_id'  => 'string',
        'event'      => 'string',
        'payload'    => 'json',
    ];

    /** @var string */
    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * @return BelongsTo<Channel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class);
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function setUuid(): self
    {
        $this->{$this->getKeyName()} = $this->newUniqueId();

        return $this;
    }

    public function touchTimestamps(): self
    {
        if ($this->usesTimestamps()) {
            $this->updateTimestamps();
        }

        return $this;
    }

    /**
     * Create a new factory instance for the model.
     *
     * @return Factory<Message>
     */
    protected static function newFactory()
    {
        return MessageFactory::new();
    }
}
