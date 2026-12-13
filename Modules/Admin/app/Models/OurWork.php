<?php

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OurWork extends Model
{
    use HasUuids;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $table = 'our_works';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $guarded = [];

    protected $attributes = ['is_active' => true];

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

    public function replacePhoto(string $side, UploadedFile $file): void
    {
        $column = "{$side}_path";
        $old = $this->{$column};
        $this->{$column} = $file->store('our-work', 'public');
        $this->save();

        if ($old) {
            Storage::disk('public')->delete($old);
        }
    }

    public function deletePhotos(): void
    {
        Storage::disk('public')->delete(array_values(array_filter([$this->before_path, $this->after_path])));
    }

    public function toArrayFlat(): array
    {
        $url = fn (?string $path) => $path ? url(Storage::disk('public')->url($path)) : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'service_id' => $this->service_id,
            'before_url' => $url($this->before_path),
            'after_url' => $url($this->after_path),
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}