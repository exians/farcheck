<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Hidden(['key_hash', 'pairing_hash'])]
final class Worker extends Model
{
    public function connectionStatus(CarbonImmutable $now): string
    {
        return match (true) {
            $this->key_hash === null && !$this->pairing_hash => 'revoked',
            $this->pairing_hash !== null => $now->lt(CarbonImmutable::parse($this->pairing_expires_at)) ? 'pairing' : 'expired',
            !$this->last_seen_at => 'waiting',
            CarbonImmutable::parse($this->last_seen_at)->lte($now->subSeconds(90)) => 'offline',
            default => 'online',
        };
    }
}
