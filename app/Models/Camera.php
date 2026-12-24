<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Camera extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'stream_url',
        'max_width',
        'quality',
        'order',
    ];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'snapshot_captured_at' => 'datetime',
    ];

    /**
     * The camera's IP address, parsed out of its stream URL.
     */
    public function getIpAddressAttribute(): ?string
    {
        return parse_url($this->stream_url, PHP_URL_HOST) ?: null;
    }

    /**
     * Whether a snapshot has been captured for this camera yet.
     */
    public function getHasSnapshotAttribute(): bool
    {
        return $this->snapshot !== null;
    }

    /**
     * Whether there have been no snapshots lately.
     */
    public function getFailingAttribute(): bool
    {
        return ! $this->snapshot_captured_at?->gte(now()->subMinutes(config('kellari.failing_after')));
    }
}
