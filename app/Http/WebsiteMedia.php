<?php

namespace App\Http;

use App\Models\WebMedia;
use App\Publishing;
use App\Registry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WebsiteMedia
{
    public function __construct(private Publishing $cms) {}

    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:120']);
        $files = $this->cms->media()->when($request->q, fn ($q, $s) => $q->where(fn ($m) => $m->where('alt', 'like', "%$s%")->orWhere('caption', 'like', "%$s%")))->latest('id')->simplePaginate(18)->withQueryString();

        return view('cms.media', ['files' => $files, 'upload' => $this->cms->can('upload')]);
    }

    public function store(Request $r)
    {
        $data = $r->validate(['file' => 'required|file|max:5120|mimes:jpg,jpeg,png,webp,pdf|extensions:jpg,jpeg,png,webp,pdf', 'alt' => 'required|string|max:255', 'caption' => 'nullable|string|max:255', 'rights' => 'required|string|max:255']);
        self::keep($this->cms, $r->file('file'), collect($data)->except('file')->all());

        return redirect('/admin/website/media')->with('status', 'File ready for editorial review.');
    }

    /** Stores a picture as WebP in two sizes, the right way up and without the details a phone hides in it, or a checked PDF. */
    public static function keep(Publishing $cms, $file, array $data): WebMedia
    {
        $unit = $cms->scope('upload');
        $bytes = $file->get();
        $kind = $file->getMimeType() === 'application/pdf' ? 'pdf' : 'image';
        $asset = new WebMedia($data + ['kind' => $kind, 'key' => Str::uuid()->toString(), 'author_id' => auth()->id(), 'unit_id' => $unit]);
        if ($kind === 'pdf') {
            if (strtolower($file->extension()) !== 'pdf' || ! str_starts_with($bytes, '%PDF-') || ! str_ends_with(trim($bytes), '%%EOF') || preg_match('~/(JavaScript|JS|Launch|EmbeddedFile|OpenAction|RichMedia|Encrypt)\b~i', $bytes)) {
                throw ValidationException::withMessages(['file' => 'Use a complete, unencrypted PDF without active content.']);
            }
            abort_unless(\App\Images::put($asset->path(), $bytes), 500);
        } else {
            $size = @getimagesizefromstring($bytes);
            if (! $size || $size[0] > 6500 || $size[1] > 6500) {
                throw ValidationException::withMessages(['file' => $size ? 'The picture is larger than 6,500 pixels. Use a smaller one.' : 'This file is not a picture.']);
            }
            try {
                $image = \Intervention\Image\ImageManager::gd()->read($bytes);
                foreach ([1600, 640] as $i => $width) {
                    abort_unless(\App\Images::put($asset->path((bool) $i), (string) $image->scaleDown($width)->toWebp(84)), 500);
                }
            } catch (\Intervention\Image\Exceptions\RuntimeException) {
                throw ValidationException::withMessages(['file' => 'The picture could not be opened. Choose another one.']);
            }
        }
        DB::transaction(function () use ($asset) {
            $asset->save();
            Registry::audit('cms.media', ['media' => $asset->id]);
        });

        return $asset;
    }

    public function preview(string $key)
    {
        return $this->deliver($this->cms->media()->where('key', $key)->firstOrFail());
    }

    public function published(string $key)
    {
        return $this->deliver(WebMedia::where('key', $key)->whereHas('revisions', fn ($q) => $q->published())->firstOrFail());
    }

    private function deliver(WebMedia $file)
    {
        if ($file->kind === 'pdf') {
            $pdf = \App\Images::get($file->path());
            abort_unless($pdf !== null, 404);

            return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.(Str::slug($file->alt) ?: 'document').'.pdf"', 'X-Content-Type-Options' => 'nosniff']);
        }

        $bytes = \App\Images::get($file->path(request()->boolean('small')));
        abort_unless($bytes !== null, 404);

        return response($bytes, 200, ['Content-Type' => 'image/webp', 'X-Content-Type-Options' => 'nosniff']);
    }
}
