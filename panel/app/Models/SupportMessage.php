<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupportMessage extends Model
{
    protected $fillable = ['ticket_id', 'author_type', 'author_id', 'author_name', 'body', 'attachments', 'internal'];

    protected function casts(): array
    {
        return ['attachments' => 'array', 'internal' => 'boolean'];
    }

    public function ticket()
    {
        return $this->belongsTo(SupportTicket::class, 'ticket_id');
    }
}
