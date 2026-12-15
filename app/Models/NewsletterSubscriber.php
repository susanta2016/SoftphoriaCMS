<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['email', 'name', 'status', 'consented_at', 'unsubscribed_at', 'confirmed_at'])]
class NewsletterSubscriber extends Model
{
    protected $hidden = ['confirmation_token_hash'];

    /**
     * One canonical form for every lookup and new row, so "A@x.com " and
     * "a@x.com" are the same subscriber.
     */
    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    protected function casts(): array
    {
        return [
            'consented_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'confirmation_expires_at' => 'datetime',
        ];
    }
}
