<?php

namespace App\Models;

use Database\Factories\ScanSessionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pages photographed on a phone, waiting for the record form to be saved. The link's token is stored only as a hash.
 */
class ScanSession extends Model
{
    /** @use HasFactory<ScanSessionFactory> */
    use HasFactory;

    public const OPEN = 'open';

    public const FINISHED = 'finished';

    public const CONSUMED = 'consumed';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'pages' => 'array',
            'claimed_at' => 'datetime',
            'finished_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function pageCount(): int
    {
        return count($this->pages ?? []);
    }

    /**
     * Pages in the order of the given ids; pages not in the list keep their order after them.
     *
     * @param  list<array{page_id: string, file: string}>  $pages
     * @param  list<string>  $ids
     * @return list<array{page_id: string, file: string}>
     */
    public static function inOrder(array $pages, array $ids): array
    {
        $place = array_flip($ids);

        return collect($pages)->sortBy(fn (array $page) => $place[$page['page_id']] ?? PHP_INT_MAX)->values()->all();
    }

    /** The folder on the private disk that holds the page images. */
    public function directory(): string
    {
        return "scans/{$this->id}";
    }

    public function isClaimed(): bool
    {
        return $this->claimed_at !== null;
    }

    /** Open, and either not yet opened within open_minutes of creation or opened less than phone_minutes ago. */
    public function isUsableByPhone(): bool
    {
        if ($this->status !== self::OPEN) {
            return false;
        }

        if ($this->claimed_at !== null) {
            return $this->claimed_at->copy()->addMinutes((int) config('extrack.scan.phone_minutes'))->isFuture();
        }

        return $this->created_at->copy()->addMinutes((int) config('extrack.scan.open_minutes'))->isFuture();
    }

    /** The form may turn the pages into the report: own session for this record, with pages, and not too old. */
    public function isUsableByForm(User $user, ?Service $service): bool
    {
        return (int) $this->user_id === (int) $user->id
            && ($this->service_id === null ? $service === null : $service !== null && (int) $this->service_id === (int) $service->id)
            && in_array($this->status, [self::OPEN, self::FINISHED], true)
            && $this->pageCount() > 0
            && $this->withinKeepTime();
    }

    /** What the computer shows: waiting | connected | finished | consumed | expired | cancelled. */
    public function state(): string
    {
        return match (true) {
            $this->status === self::CANCELLED => 'cancelled',
            $this->status === self::CONSUMED => 'consumed',
            $this->status === self::FINISHED => $this->withinKeepTime() ? 'finished' : 'expired',
            // The phone can no longer send, but pages the form may still use count as finished.
            ! $this->isUsableByPhone() => $this->pageCount() > 0 && $this->withinKeepTime() ? 'finished' : 'expired',
            $this->isClaimed() => 'connected',
            default => 'waiting',
        };
    }

    private function withinKeepTime(): bool
    {
        return $this->created_at->copy()->addHours((int) config('extrack.scan.keep_hours'))->isFuture();
    }
}
