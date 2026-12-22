<?php

namespace App\Http;

use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PrivateImage
{
    public function store(Request $request, Registry $registry, int $unit)
    {
        $registry->units($request->user(), 'private-image')->where('id', $unit)->firstOrFail();
        $request->validate(['image' => 'required|file|max:2048|mimes:jpg,jpeg,png|dimensions:max_width=2400,max_height=2400']);
        $image = @imagecreatefromstring($request->file('image')->get());
        abort_unless($image, 422);
        ob_start();
        $ok = imagejpeg($image, null, 85);
        $bytes = ob_get_clean();
        abort_unless($ok && $bytes, 422);
        $id = (string) Str::uuid();
        $path = 'units/'.$id.'.jpg';
        abort_unless(\App\Images::put($path, $bytes), 500);
        try {
            DB::transaction(function () use ($unit, $id) {
                DB::table('private_images')->insert(['id' => $id, 'unit_id' => $unit, 'user_id' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
                Registry::audit('image.stored', compact('unit', 'id'));
            });
        } catch (\Throwable $error) {
            \App\Images::delete($path);
            throw $error;
        }

        return response()->json(compact('id'), 201);
    }

    public function read(Request $request, Registry $registry, string $id)
    {
        $registry->units($request->user(), 'private-image')
            ->join('private_images', 'private_images.unit_id', 'units.id')->where('private_images.id', $id)->firstOrFail();
        Registry::audit('image.read', compact('id'));

        $bytes = \App\Images::get('units/'.$id.'.jpg');
        abort_unless($bytes !== null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'attachment; filename="image.jpg"', 'X-Content-Type-Options' => 'nosniff']);
    }
}
