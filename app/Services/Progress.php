<?php

namespace App\Services;

/**
 * Where one scope (the university, a campus or a department) stands against its target in one school year.
 */
final readonly class Progress
{
    public function __construct(
        public int $done,
        public ?int $target,
        public bool $behind,
        public bool $quiet,
    ) {}

    /** How many are still to go; 0 once met and when there is no target. */
    public function left(): int
    {
        return max(0, ($this->target ?? 0) - $this->done);
    }

    public function met(): bool
    {
        return $this->target !== null && $this->done >= $this->target;
    }

    /** The share of the target reached, 0 to 100; 0 when there is no target. */
    public function percent(): int
    {
        if ($this->target === null) {
            return 0;
        }

        return $this->met() ? 100 : intdiv($this->done * 100, $this->target);
    }

    public function line(): string
    {
        if ($this->target === null) {
            return 'No target set for this school year';
        }

        $noun = $this->target === 1 ? 'service' : 'services';
        $count = "{$this->done} of {$this->target} {$noun} completed";

        return $this->met() ? "{$count}. Target met." : "{$count}, {$this->left()} to go";
    }
}
