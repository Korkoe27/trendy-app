<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Raw image bytes written to PostgreSQL bytea through PDO were cut off at the first NUL byte
     * (the WebP size field always contains one), leaving unreadable 5–7 byte stubs. Pictures are
     * now stored base64-encoded; this clears the unrecoverable stubs so the menu shows its letter
     * placeholder instead of a broken image, ready for a fresh upload.
     */
    public function up(): void
    {
        DB::table('products')
            ->whereNotNull('image_data')
            ->orderBy('id')
            ->get(['id', 'image_data'])
            ->each(function ($row) {
                $bytes = $row->image_data;

                if (is_resource($bytes)) {
                    rewind($bytes);
                    $bytes = stream_get_contents($bytes);
                }

                $valid = is_string($bytes) && $bytes !== '' && @getimagesizefromstring($bytes) !== false;

                if (! $valid) {
                    DB::table('products')->where('id', $row->id)->update([
                        'image_data' => null,
                        'image_mime' => null,
                    ]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to restore: the truncated bytes could never be read as an image.
    }
};
