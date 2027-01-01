<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostRescoreReminder extends Model
{
    use HasFactory;

    public const FREQUENCIES = ['weekly', 'biweekly', 'monthly'];

    public const KIND_GROWTH = 'growth';

    public const KIND_HARD_ANTLER = 'hard_antler';

    protected $fillable = [
        'user_id',
        'root_post_id',
        'frequency',
        'growth_start_month',
        'growth_end_month',
        'hard_antler_month',
        'hard_antler_day',
        'is_active',
        'next_fire_at',
        'next_kind',
        'last_sent_at',
        'last_sent_kind',
    ];

    protected $casts = [
        'growth_start_month' => 'integer',
        'growth_end_month' => 'integer',
        'hard_antler_month' => 'integer',
        'hard_antler_day' => 'integer',
        'is_active' => 'boolean',
        'next_fire_at' => 'datetime',
        'last_sent_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rootPost(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'root_post_id');
    }
}
