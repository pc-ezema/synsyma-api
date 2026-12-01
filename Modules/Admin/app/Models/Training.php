<?php
 
namespace Modules\Admin\Models;
 
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
 
/** A training video. The admin pastes a YouTube link; we store the link and the 11-character video id. */
class Training extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';
 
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
 
    private const HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtu.be', 'www.youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];
 
    /** The video id from any normal YouTube link, or null if it is not a YouTube video link. */
    public static function youtubeId(string $url): ?string
    {
        $url = trim($url);
        if (! preg_match('#^https?://#i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (! in_array($host, self::HOSTS, true)) {
            return null;
        }
        $path = $parts['path'] ?? '';
        $id = null;
 
        if (str_ends_with($host, 'youtu.be')) {
            $id = trim($path, '/');
        } elseif (preg_match('#^/(embed|shorts|live|v)/([^/?]+)#', $path, $m)) {
            $id = $m[2];
        } elseif ($path === '/watch') {
            parse_str($parts['query'] ?? '', $q);
            $id = $q['v'] ?? null;
        }
 
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }
 
    public function thumbnail(): string
    {
        return 'https://i.ytimg.com/vi/' . $this->youtube_id . '/hqdefault.jpg';
    }
 
    public function toArrayFlat(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'youtube_url' => $this->youtube_url,
            'youtube_id' => $this->youtube_id,
            'thumbnail' => $this->thumbnail(),
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
 