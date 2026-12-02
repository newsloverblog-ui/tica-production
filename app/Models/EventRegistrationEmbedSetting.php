<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EventRegistrationEmbedSetting extends Model
{
    protected $fillable = [
        'form_id', 'event_id', 'organizer_id', 'enabled', 'allowed_origins',
        'accent_color', 'background_color',
    ];

    protected $casts = [
        'enabled' => 'boolean',
        'allowed_origins' => 'array',
    ];

    public function accentTextColor(): string
    {
        $hex = ltrim((string) $this->accent_color, '#');
        if (!preg_match('/^[a-f0-9]{6}$/i', $hex)) {
            return '#ffffff';
        }

        [$red, $green, $blue] = array_map(static function (string $part): float {
            $channel = hexdec($part) / 255;

            return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }, str_split($hex, 2));
        $luminance = 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;

        return (1.05 / ($luminance + 0.05)) >= (($luminance + 0.05) / 0.05) ? '#ffffff' : '#000000';
    }

    public function form()
    {
        return $this->belongsTo(EventRegistrationForm::class, 'form_id');
    }
}
