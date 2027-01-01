<?php // app/Models/KioskSetting.php

namespace App\Models;

use App\Livewire\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KioskSetting extends Model
{
    use HasFactory, LogsActivity;

    protected $table = 'kiosk_settings';

    protected $fillable = [
        'access_code',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}
