<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\Training;

/**
 * Admin: training videos (YouTube links only).
 *   GET    trainings         (can:trainings.view)
 *   POST   trainings         (can:trainings.manage)
 *   PATCH  trainings/{id}    (can:trainings.manage)
 *   DELETE trainings/{id}    (can:trainings.manage)
 */
class AdminTrainingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => Training::orderBy('sort_order')->orderBy('created_at')->get()->map->toArrayFlat()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, false);
        $data += ['sort_order' => (int) Training::max('sort_order') + 1];

        $t = Training::create($data);

        return response()->json(['message' => 'Training added.', 'data' => $t->toArrayFlat()], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $t = Training::findOrFail($id);
        $t->update($this->validated($request, true));

        return response()->json(['message' => 'Training updated.', 'data' => $t->fresh()->toArrayFlat()]);
    }

    public function destroy(string $id): JsonResponse
    {
        Training::findOrFail($id)->delete();

        return response()->json(['message' => 'Training removed.', 'data' => []]);
    }

    private function validated(Request $request, bool $partial): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];
        $data = $request->validate([
            'title' => array_merge($req, ['string', 'min:2', 'max:160']),
            'description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'youtube_url' => array_merge($req, ['string', 'max:300']),
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('youtube_url', $data)) {
            $id = Training::youtubeId($data['youtube_url']);
            if (! $id) {
                throw ValidationException::withMessages(['youtube_url' => 'Paste a YouTube video link, like https://www.youtube.com/watch?v=...']);
            }
            $data['youtube_url'] = trim($data['youtube_url']);
            $data['youtube_id'] = $id;
        }
        foreach (['title', 'description'] as $k) {
            if (array_key_exists($k, $data)) {
                $data[$k] = filled($data[$k]) ? trim($data[$k]) : null;
            }
        }

        return $data;
    }
}