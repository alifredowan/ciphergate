<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class VaultItem extends Model
{
    protected $guarded = [];
    protected $hidden = ['ciphertext', 'wrapped_key'];
}
