<?php declare(strict_types=1);

namespace SupportPal\Pollcast\Http\Controller;

use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use SupportPal\Pollcast\Broadcasting\Socket;
use SupportPal\Pollcast\Http\Request\ReceiveRequest;
use SupportPal\Pollcast\Model\Member;
use SupportPal\Pollcast\Model\Message;

class SubscriptionController
{
    /** The most messages sent in one poll, so a client with an old time isn't sent the whole backlog at once. */
    private const MAX_MESSAGES = 10;

    public function __construct(private readonly Socket $socket)
    {
        //
    }

    /**
     * Send messages to the client.
     */
    public function messages(ReceiveRequest $request): JsonResponse
    {
        $time = Carbon::now();

        $memberQuery = Member::query()->where('socket_id', $this->socket->getId());
        $members = $memberQuery->get();
        if ($members->isEmpty()) {
            return new JsonResponse(['status' => 'error']);
        }

        // Update the last active time of the member.
        Member::query()
            ->whereIn('id', $members->pluck('id'))
            ->update(['updated_at' => $time]);

        $responseTime = $time->toDateTimeString('microsecond');
        $messages = new Collection;
        $channels = $this->getAuthorisedChannels();
        if ($channels->count() > 0) {
            $messages = $this->getMessagesForRequest($time, $members, $request, $channels);

            // The client polls next from the time we return, so if there are more messages than we
            // can send, resume from the first one left out rather than skipping past it.
            $next = $messages->get(self::MAX_MESSAGES);
            if ($next !== null) {
                $messages = $messages->take(self::MAX_MESSAGES);
                $responseTime = $next->created_at->format('Y-m-d H:i:s.u');
            }
        }

        return new JsonResponse([
            'status' => 'success',
            'time'   => $responseTime,
            'events' => $messages
        ]);
    }

    /**
     * @return Collection<string, string>
     */
    protected function getAuthorisedChannels(): Collection
    {
        return Member::query()
            ->where('pollcast_channel_members.socket_id', $this->socket->getId())
            ->join('pollcast_channel', 'pollcast_channel_members.channel_id', '=', 'pollcast_channel.id')
            ->pluck('pollcast_channel.name', 'pollcast_channel.id');
    }

    /**
     * @param Collection<int, Member> $members
     * @param Collection<string, string> $channels
     * @return EloquentCollection<int, Message>
     */
    protected function getMessagesForRequest(
        Carbon $time,
        Collection $members,
        Request $request,
        Collection $channels
    ): EloquentCollection {
        return Message::query()
            ->with('channel')
            ->where('created_at', '>=', $request->input('time'))
            ->where('created_at', '<', $time->toDateTimeString('microsecond'))
            // Remove events triggered by the same socket (prevent unnecessary events).
            ->where(function ($query) {
                $query->whereNull('socket_id')
                    ->orWhere('socket_id', '!=', $this->socket->getId());
            })
            ->where(function ($query) use ($members, $channels, $request) {
                $query->orWhereIn('member_id', $members->pluck('id'));

                $joinedAt = $members->pluck('created_at', 'channel_id');

                $channels->each(function (string $name, string $id) use ($request, $query, $joinedAt) {
                    // Get requested events.
                    // If they ask for a channel they're not authorised to view then we'll ignore it.
                    $events = $request->input('channels', [])[$name] ?? [];
                    if (empty($events)) {
                        return;
                    }

                    $query->orWhere(function ($query) use ($id, $events, $joinedAt) {
                        $query->where('channel_id', $id)
                            ->whereIn('event', $events)
                            ->where('created_at', '>=', $joinedAt->get($id));
                    });
                });
            })
            ->orderBy('created_at')
            // One more than we send, to know whether any are left for the next poll.
            ->limit(self::MAX_MESSAGES + 1)
            ->get();
    }
}
