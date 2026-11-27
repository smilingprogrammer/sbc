<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class VisualMaterialSearch
{
    public function rank(string $path, Collection $products): Collection
    {
        $reference = $this->signature($path);
        if ($reference === null) {
            throw ValidationException::withMessages(['photo' => 'This image could not be read. Choose a JPG, PNG or WebP under 2 MB and 8 megapixels.']);
        }

        return $products->map(function (Product $product) use ($reference): ?array {
            $image = $product->images->first();
            $path = $image ? Storage::disk('local')->path($image->thumbnail_path ?: $image->path) : ($product->image_path ? public_path($product->image_path) : null);
            $signature = $path ? $this->signature($path) : null;
            if ($signature === null) {
                return null;
            }
            $distance = 0;
            foreach ($reference as $i => $value) {
                $distance += abs($value - $signature[$i]);
            }

            return ['product' => $product, 'distance' => $distance];
        })->filter()->sortBy('distance')->take(12)->pluck('product');
    }

    private function signature(string $path): ?array
    {
        if (! is_file($path) || filesize($path) > 2 * 1024 * 1024) {
            return null;
        }
        $size = @getimagesize($path);
        if (! $size || $size[0] * $size[1] > 8000000 || ! in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return null;
        }
        $image = @imagecreatefromstring(file_get_contents($path));
        if (! $image) {
            return null;
        }
        $sample = imagecreatetruecolor(8, 8);
        imagecopyresampled($sample, $image, 0, 0, 0, 0, 8, 8, imagesx($image), imagesy($image));
        $signature = [];
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $rgb = imagecolorat($sample, $x, $y);
                $signature[] = ($rgb >> 16) & 255;
                $signature[] = ($rgb >> 8) & 255;
                $signature[] = $rgb & 255;
            }
        }
        imagedestroy($image);
        imagedestroy($sample);

        return $signature;
    }
}
