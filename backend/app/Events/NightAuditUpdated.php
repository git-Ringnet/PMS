<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NightAuditUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $status; // 'started' | 'running' | 'completed' | 'failed'
    public $message;
    public $payload;
    /** Các chi nhánh dùng chung kênh realtime: máy nhận dựa vào mã này để bỏ qua tín hiệu của chi nhánh khác. */
    public $branch_code;

    /**
     * Create a new event instance.
     */
    public function __construct($status, $message = null, $payload = [])
    {
        $this->status = $status;
        $this->message = $message;
        $this->payload = $payload;
        $this->branch_code = request()->attributes->get('_branch_code');
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('pms-channel'),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'night.audit.updated';
    }
}
