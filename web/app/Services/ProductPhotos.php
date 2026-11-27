<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductPhotos
{
    /** @return array{path:string,thumbnail_path:string,mime_type:string,size:int,width:int,height:int} */
    public function store(UploadedFile $file, int $productId): array
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            throw ValidationException::withMessages(['images' => 'Photo processing is unavailable. Please contact SBC support before uploading.']);
        }
        $dimensions = @getimagesize($file->path());
        if (! $dimensions || $dimensions[0] * $dimensions[1] > 8000000) {
            throw ValidationException::withMessages(['images' => 'Choose photos of 8 megapixels or less, or resize them before uploading.']);
        }
        $source = @imagecreatefromstring($file->get());
        if (! $source) {
            throw ValidationException::withMessages(['images' => 'This photo could not be decoded. Choose a different JPG, PNG or WebP image.']);
        }
        $paths = [];
        try {
            if ($file->getMimeType() === 'image/jpeg' && function_exists('exif_read_data')) {
                $orientation = (@exif_read_data($file->path()))['Orientation'] ?? 1;
                if (in_array($orientation, [2, 4, 5, 7], true)) {
                    imageflip($source, in_array($orientation, [4], true) ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
                }
                $angle = match ($orientation) {
                    3 => 180,5,6 => -90,7,8 => 90,default => 0
                };
                if ($angle) {
                    $rotated = imagerotate($source, $angle, 0);
                    if ($rotated) {
                        imagedestroy($source);
                        $source = $rotated;
                    }
                }
            }
            $name = Str::uuid()->toString();
            $main = $this->encode($source, 1800);
            $thumb = $this->encode($source, 480);
            if (strlen($main['bytes']) > 2 * 1024 * 1024) {
                throw ValidationException::withMessages(['images' => 'The prepared photo is still too large. Choose a smaller image.']);
            }
            $path = 'products/'.$productId.'/'.$name.'.webp';
            $thumbnail = 'products/'.$productId.'/'.$name.'-thumb.webp';
            foreach ([$path => $main['bytes'], $thumbnail => $thumb['bytes']] as $target => $bytes) {
                $paths[] = $target;
                if (! Storage::disk('local')->put($target, $bytes)) {
                    throw new \RuntimeException('Unable to store product photo.');
                }
            }

            return ['path' => $path, 'thumbnail_path' => $thumbnail, 'mime_type' => 'image/webp', 'size' => strlen($main['bytes']), 'width' => $main['width'], 'height' => $main['height']];
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($paths);
            throw $error;
        } finally {
            imagedestroy($source);
        }
    }

    /** @return array{bytes:string,width:int,height:int} */
    private function encode(GdImage $source, int $limit): array
    {
        $ratio = min(1, $limit / max(imagesx($source), imagesy($source)));
        $width = max(1, (int) round(imagesx($source) * $ratio));
        $height = max(1, (int) round(imagesy($source) * $ratio));
        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $width, $height, imagesx($source), imagesy($source));
        ob_start();
        try {
            if (! imagewebp($canvas, null, 82)) {
                throw new \RuntimeException('Unable to encode product photo.');
            } $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($canvas);
        }

        return ['bytes' => $bytes, 'width' => $width, 'height' => $height];
    }
}
