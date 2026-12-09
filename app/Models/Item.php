<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Item extends Model
{
    protected $fillable = [
        'name',
        'category',
        'price',
        'stock',
        'reorder_level',
        'is_sellable',
        'is_rental',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'stock' => 'integer',
            'reorder_level' => 'integer',
            'is_sellable' => 'boolean',
            'is_rental' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function isLow(): bool
    {
        return ! $this->is_rental && $this->stock <= $this->reorder_level;
    }
}
