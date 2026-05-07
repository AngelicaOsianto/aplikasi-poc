<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Mahasiswa extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'email', 'nama', 'nama_depan', 'nama_belakang',
        'status', 'org_unit', 'last_login', 'created_at_google'
    ];
}