<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Storage;

/** Serves a product's menu picture. Public: the menu is public. */
class ProductImageController extends Controller
{
    public function show(Product $product): Response
    {
        $cache = ['Cache-Control' => 'public, max-age=31536000, immutable'];

        // Pictures are stored in the database. Older ones may still be on the disk.
        if ($product->image_data !== null && @getimagesizefromstring($product->image_data) !== false) {
            return response($product->image_data, 200, $cache + [
                'Content-Type' => $product->image_mime ?: 'image/webp',
            ]);
        }

        if ($product->image_path && Storage::disk('public')->exists($product->image_path)) {
            return Storage::disk('public')->response($product->image_path, null, $cache);
        }

        abort(404);
    }
}
