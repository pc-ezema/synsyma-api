<?php

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class SupportContact extends Model
{
    use HasUuids;

    /** Ways to reach support directly. These are what the app Help screen and the website already know. */
    public const DIRECT = ['phone', 'email', 'whatsapp'];
 
    /** Social media and other links. 'other' is any web link with a label (a blog, a community, a booking page). */
    public const SOCIAL = ['facebook', 'instagram', 'x', 'tiktok', 'linkedin', 'youtube', 'telegram', 'other'];
 
    public const TYPES = ['phone', 'email', 'whatsapp', 'facebook', 'instagram', 'x', 'tiktok', 'linkedin', 'youtube', 'telegram', 'other'];

    /** Where a pasted link must point, so a Facebook entry cannot hold some other site by mistake. 'other' accepts any host. */
    public const HOSTS = [
        'facebook' => ['facebook.com', 'fb.com', 'fb.me'],
        'instagram' => ['instagram.com'],
        'x' => ['x.com', 'twitter.com'],
        'tiktok' => ['tiktok.com'],
        'linkedin' => ['linkedin.com'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'telegram' => ['t.me', 'telegram.me'],
    ];
 
    /** What an admin can type as just "@handle" for each platform. */
    public const HANDLE_BASE = [
        'facebook' => 'https://www.facebook.com/',
        'instagram' => 'https://www.instagram.com/',
        'x' => 'https://x.com/',
        'tiktok' => 'https://www.tiktok.com/@',
        'linkedin' => 'https://www.linkedin.com/company/',
        'youtube' => 'https://www.youtube.com/@',
        'telegram' => 'https://t.me/',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    // Automatically generate when creating a new record
    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->id)) {
                $model->id = (string) Str::uuid();
            }
        });
    }

    public static function isSocial(?string $type): bool
    {
        return in_array($type, self::SOCIAL, true);
    }

     /** True when the link's host is the platform's own site (or a subdomain of it). */
    public static function hostMatches(string $type, string $url): bool
    {
        $allowed = self::HOSTS[$type] ?? null;
        if ($allowed === null) {
            return true;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach ($allowed as $h) {
            if ($host === $h || str_ends_with($host, '.' . $h)) {
                return true;
            }
        }
 
        return false;
    }
 
    /** The address to open for this contact: mailto:, tel:, wa.me, or the saved web link. */
    public function url(): string
    {
        return match ($this->type) {
            'email' => 'mailto:' . $this->value,
            'phone' => 'tel:' . preg_replace('/[^+0-9]/', '', $this->value),
            'whatsapp' => 'https://wa.me/' . preg_replace('/[^0-9]/', '', $this->value),
            default => $this->value,
        };
    }
 
    /** Flat shape used by the admin API. */
    public function toArrayFlat(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'label' => $this->label,
            'value' => $this->value,
            'url' => $this->url(),
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

