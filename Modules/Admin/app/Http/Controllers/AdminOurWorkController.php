<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\OurWork;
use Modules\Admin\Models\Service;

/** "Our Work" before/after photos. Uses the banner permissions. */
class AdminOurWorkController extends Controller
{
    public function index(): JsonResponse
    {
        $rows = OurWork::query()->orderBy('sort_order')->orderByDesc('created_at')->get();

        return response()->json(['data' => $rows->map->toArrayFlat()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $data['sort_order'] ??= (int) OurWork::max('sort_order') + 1;
        $work = OurWork::create($data);

        return response()->json(['message' => 'Added.', 'data' => $work->toArrayFlat()], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $work = OurWork::findOrFail($id);
        $work->update($this->validated($request, true));

        return response()->json(['message' => 'Saved.', 'data' => $work->toArrayFlat()]);
    }

    public function destroy(string $id): JsonResponse
    {
        $work = OurWork::findOrFail($id);
        $work->deletePhotos();
        $work->delete();

        return response()->json(['message' => 'Removed.', 'data' => []]);
    }

    public function uploadPhoto(Request $request, string $id, string $side): JsonResponse
    {
        $request->validate(['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096']], ['image.max' => 'The photo must be 4 MB or smaller.']);
        $work = OurWork::findOrFail($id);
        $work->replacePhoto($side, $request->file('image'));

        return response()->json(['message' => 'Photo saved.', 'data' => $work->toArrayFlat()]);
    }

    private function validated(Request $request, bool $partial = false): array
    {
        $req = $partial ? ['sometimes', 'required'] : ['required'];

        $data = $request->validate([
            'title' => array_merge($req, ['string', 'min:2', 'max:80']),
            'service_id' => ['sometimes', 'nullable', 'string', 'max:80'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($data['service_id']) && ! Service::where('id', $data['service_id'])->exists()) {
            throw ValidationException::withMessages(['service_id' => 'Choose a service.']);
        }

        return $data;
    }
}