<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reader extends Model
{
    protected $fillable = [
        'clerk_user_id',
        'name',
        'email',
        'avatar_url',
        'is_banned',
        'last_login_at',
    ];

    protected function casts(): array
    {
        return [
            'is_banned' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function comments()
    {
        return $this->hasMany(ArticleComment::class);
    }
}
