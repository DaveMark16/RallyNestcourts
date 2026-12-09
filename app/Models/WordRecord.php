<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WordRecord extends Model
{
    protected $table = 'word_records';

    protected $fillable = [
        'title',
        'author',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
    ];
}