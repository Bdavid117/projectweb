<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ThesisStatusHistory extends Model
{
    protected $table = 'thesis_status_history';

    protected $fillable = ['thesis_id', 'estado_anterior', 'estado_nuevo', 'user_id', 'fecha'];

    protected $casts = ['fecha' => 'datetime'];

    public function thesis(): BelongsTo
    {
        return $this->belongsTo(Thesis::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
