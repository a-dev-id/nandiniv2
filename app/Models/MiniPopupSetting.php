<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/** Single row holding the slideshow behaviour shared by all mini popups. */
class MiniPopupSetting extends Model
{
    protected $fillable = [
        'slide_seconds',
        'pause_on_hover',
    ];

    protected $attributes = [
        'slide_seconds' => 6.5,
        'pause_on_hover' => true,
    ];

    protected $casts = [
        'slide_seconds' => 'float',
        'pause_on_hover' => 'boolean',
    ];

    /** Defaults apply until the settings are first saved, or before the migration has run. */
    public static function current(): self
    {
        return Schema::hasTable('mini_popup_settings')
            ? static::query()->first() ?? new static
            : new static;
    }
}
