<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreMediaRequest;
use App\Http\Resources\MediaResource;
use App\Models\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;

class CreatorContentController extends Controller
{
    /**
     * Menampilkan daftar konten di Creator Studio (mendukung ?search= & pagination).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $media = Media::query()
            ->when($request->search, function ($query, $search) {
                $query->where('title', 'like', '%' . $search . '%');
            })
            ->latest('id')
            ->paginate(10);

        return MediaResource::collection($media);
    }

    /**
     * Menampilkan detail satu konten di Creator Studio beserta relasi users.
     */
    public function show(Media $media): MediaResource
    {
        $media->load('users');

        return new MediaResource($media);
    }

    /**
     * Membuat konten baru di Creator Studio dan menyimpan file thumbnail ke disk public.
     */
    public function store(StoreMediaRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (empty($validated['status'])) {
            $validated['status'] = 'completed';
        }

        if ($request->hasFile('thumbnail')) {
            $validated['thumbnail'] = $request->file('thumbnail')->store('thumbnails', 'public');
        }

        $media = Media::create($validated)->refresh();

        return (new MediaResource($media))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Memperbarui konten (mendukung PATCH/PUT parsial dan penggantian file thumbnail).
     */
    public function update(StoreMediaRequest $request, Media $media): MediaResource
    {
        $validated = $request->validated();

        if ($request->hasFile('thumbnail')) {
            if ($media->thumbnail) {
                Storage::disk('public')->delete($media->thumbnail);
            }

            $validated['thumbnail'] = $request->file('thumbnail')->store('thumbnails', 'public');
        } else {
            unset($validated['thumbnail']);
        }

        $media->update($validated);

        return new MediaResource($media->fresh());
    }

    /**
     * Menghapus konten beserta file thumbnail terkait dari disk public.
     */
    public function destroy(Media $media): JsonResponse
    {
        if ($media->thumbnail) {
            Storage::disk('public')->delete($media->thumbnail);
        }

        $media->delete();

        return response()->json([
            'message' => 'Konten berhasil dihapus',
        ], 200);
    }
}
