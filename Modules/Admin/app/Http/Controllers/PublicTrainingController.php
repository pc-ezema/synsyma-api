<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Admin\Models\Training;

/** Public (no login): the active training videos for the website, in the admin's order. */
class PublicTrainingController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = Training::where('is_active', true)->orderBy('sort_order')->orderBy('created_at')->get()
            ->map(fn (Training $t) => [
                'id' => $t->id,
                'title' => $t->title,
                'description' => $t->description,
                'youtube_id' => $t->youtube_id,
                'thumbnail' => $t->thumbnail(),
            ])->values();

        return response()->json(['data' => $rows])->header('Cache-Control', 'public, max-age=60');
    }
}