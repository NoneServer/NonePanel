<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** NonePanel ürün desteği talebi (karar #145) */
class VendorTicket extends Model
{
    protected $fillable = ['remote_id', 'token', 'subject', 'category', 'status', 'unread', 'messages', 'created_by', 'synced_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'messages' => 'array', 'unread' => 'boolean', 'synced_at' => 'datetime'];
    }
}
