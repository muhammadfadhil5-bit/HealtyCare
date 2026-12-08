<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Spec Sinkronisasi §7/§13: pesan dari cloud ke channel privat `outlet.{id}` (perubahan data turun, token dicabut). */
class OutletSync implements ShouldBroadcastNow
{
    public function __construct(public string $outletId, public string $name, public array $data = []) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('outlet.'.$this->outletId)];
    }

    public function broadcastAs(): string
    {
        return $this->name;
    }

    public function broadcastWith(): array
    {
        return $this->data;
    }
}
