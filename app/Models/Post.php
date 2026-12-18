<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Post extends Model
{
    protected $fillable = ['user_id', 'title', 'category', 'excerpt', 'content', 'content_format', 'slug', 'seo_title', 'meta_description', 'tags', 'scheduled_at', 'image', 'status', 'featured', 'views', 'reading_time'];

    protected $casts = ['featured' => 'boolean', 'views' => 'integer', 'reading_time' => 'integer', 'tags' => 'array', 'scheduled_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function comments()
    {
        return $this->hasMany(Comment::class);
    }

    public function reactions()
    {
        return $this->hasMany(Reaction::class);
    }

    public function bookmarks()
    {
        return $this->hasMany(Bookmark::class);
    }
}
