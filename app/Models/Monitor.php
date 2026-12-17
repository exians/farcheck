<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['type', 'enabled', 'interval_seconds', 'timeout_seconds'])]
#[Hidden(['failures', 'history_revision'])]
final class Monitor extends Model
{
    #[\Override]
    protected function casts(): array
    {
        return ['failures' => 'array', 'summary_at' => 'immutable_datetime', 'fresh_until' => 'immutable_datetime'];
    }

    public function window(): int
    {
        return min($this->interval_seconds, $this->timeout_seconds + 20);
    }
}
