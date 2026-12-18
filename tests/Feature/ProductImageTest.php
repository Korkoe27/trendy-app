<?php

namespace Tests\Feature;

use App\Livewire\Pages\Products;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Menu pictures: resized to WebP and kept in the database, served from a public route. */
class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $grants, string $name): User
    {
        $roleId = DB::table('roles')->insertGetId(['name' => 'Role '.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        foreach ($grants as $module => $actions) {
            DB::table('permissions')->insert([
                'role_id' => $roleId,
                'module_id' => DB::table('modules')->where('name', $module)->value('id')
                    ?? DB::table('modules')->insertGetId(['name' => $module, 'created_at' => now(), 'updated_at' => now()]),
                'can_view' => in_array('view', $actions), 'can_create' => in_array('create', $actions),
                'can_modify' => in_array('modify', $actions), 'can_delete' => in_array('delete', $actions),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return User::forceCreate([
            'name' => $name, 'username' => strtolower($name).uniqid(), 'phone' => '+23324'.random_int(1000000, 9999999),
            'role_id' => $roleId, 'password' => '482913', 'must_change_password' => false,
        ]);
    }

    private function beer(): Product
    {
        $drinks = DB::table('categories')->insertGetId(['name' => 'drinks', 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('products')->insertGetId([
            'name' => 'Club Beer', 'category_id' => $drinks, 'selling_price' => 25, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Product::findOrFail($id);
    }

    private function uploadPicture(Product $product, int $width = 1600, int $height = 1200): void
    {
        $this->actingAs($this->userWith(['products' => ['view', 'modify']], 'Stock Keeper'));

        Livewire::test(Products::class)
            ->call('editProduct', $product->id)
            ->set('image', UploadedFile::fake()->image('beer.jpg', $width, $height))
            ->call('updateProduct')
            ->assertHasNoErrors();
    }

    public function test_an_upload_is_saved_in_the_database_as_a_small_webp(): void
    {
        $beer = $this->beer();

        $this->uploadPicture($beer);

        $fresh = $beer->fresh();
        $this->assertSame('image/webp', $fresh->image_mime);
        $this->assertNull($fresh->image_path);

        $info = getimagesizefromstring($fresh->image_data);
        $this->assertSame('image/webp', $info['mime']);
        $this->assertSame(400, $info[0]);
        $this->assertSame(300, $info[1]);
    }

    public function test_a_large_phone_jpeg_is_accepted(): void
    {
        $beer = $this->beer();
        $this->actingAs($this->userWith(['products' => ['view', 'modify']], 'Stock Keeper'));

        Livewire::test(Products::class)
            ->call('editProduct', $beer->id)
            ->set('image', UploadedFile::fake()->image('phone.jpg', 4000, 3000)->size(4000))
            ->call('updateProduct')
            ->assertHasNoErrors();

        $this->assertSame('image/webp', $beer->fresh()->image_mime);
    }

    public function test_a_picture_over_ten_megabytes_is_refused(): void
    {
        $beer = $this->beer();
        $this->actingAs($this->userWith(['products' => ['view', 'modify']], 'Stock Keeper'));

        Livewire::test(Products::class)
            ->call('editProduct', $beer->id)
            ->set('image', UploadedFile::fake()->image('huge.jpg')->size(11000))
            ->call('updateProduct')
            ->assertHasErrors(['image']);
    }

    public function test_a_broken_jpeg_shows_a_message_on_the_picture_field(): void
    {
        $beer = $this->beer();
        $this->actingAs($this->userWith(['products' => ['view', 'modify']], 'Stock Keeper'));

        // Starts like a JPEG but the body is garbage, so it cannot be read.
        $broken = UploadedFile::fake()->createWithContent('broken.jpg', "\xFF\xD8\xFF\xE0".str_repeat("\x00", 200));

        Livewire::test(Products::class)
            ->call('editProduct', $beer->id)
            ->set('image', $broken)
            ->call('updateProduct')
            ->assertHasErrors(['image']);

        $this->assertNull($beer->fresh()->image_mime);
    }

    public function test_the_picture_is_served_as_webp_and_cached(): void
    {
        $beer = $this->beer();
        $this->uploadPicture($beer);

        $this->get(route('products.image', ['product' => $beer->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
;

        $cache = $this->get(route('products.image', ['product' => $beer->id]))->headers->get('Cache-Control');
        foreach (['public', 'max-age=31536000', 'immutable'] as $directive) {
            $this->assertStringContainsString($directive, $cache);
        }
    }

    public function test_a_product_without_a_picture_has_no_image(): void
    {
        $beer = $this->beer();

        $this->get(route('products.image', ['product' => $beer->id]))->assertNotFound();
        $this->assertNull($beer->imageUrl());
    }

    public function test_an_old_picture_whose_file_is_gone_gives_no_broken_image(): void
    {
        // Pictures saved to the disk before database storage are lost on a deploy: no URL, no broken image.
        $beer = $this->beer();
        $beer->update(['image_path' => 'products/gone.jpg']);

        $this->assertNull($beer->fresh()->imageUrl());
    }

    public function test_the_picture_url_is_relative_so_the_host_and_scheme_do_not_matter(): void
    {
        $beer = $this->beer();
        $this->uploadPicture($beer);

        $this->assertStringStartsWith('/products/'.$beer->id.'/image?v=', $beer->fresh()->imageUrl());
    }

    public function test_removing_the_picture_stops_it_being_served(): void
    {
        $beer = $this->beer();
        $this->uploadPicture($beer);

        $this->actingAs($this->userWith(['products' => ['view', 'modify']], 'Stock Keeper'));
        Livewire::test(Products::class)->call('removeImage', $beer->id);

        $this->get(route('products.image', ['product' => $beer->id]))->assertNotFound();
        $this->assertNull($beer->fresh()->image_mime);
    }

    public function test_an_older_picture_still_on_the_disk_is_still_served(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('products/old-beer.jpg', 'old-bytes');
        $beer = $this->beer();
        $beer->update(['image_path' => 'products/old-beer.jpg']);

        $this->get(route('products.image', ['product' => $beer->id]))->assertOk();
    }

    public function test_the_menu_points_at_the_picture(): void
    {
        $beer = $this->beer();
        $this->uploadPicture($beer);

        $this->get('/order')->assertOk()->assertSee('/products/'.$beer->id.'/image', false);
    }

    /** PostgreSQL returns bytea as a stream resource; the picture must still come back as its bytes. */
    public function test_a_picture_that_comes_back_from_postgres_as_a_stream_is_read_as_its_bytes(): void
    {
        $bytes = "RIFF\x00\x00\x00\x00WEBPVP8 some-picture-bytes\xff\xfe";
        $product = Product::find($this->beer()->id);

        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $bytes);
        rewind($stream);
        $product->setRawAttributes(array_merge($product->getAttributes(), [
            'image_data' => $stream, 'image_mime' => 'image/webp',
        ]));

        $this->assertSame($bytes, $product->image_data);
        $this->assertSame($bytes, $product->image_data, 'reading it again gives the same bytes');
        $this->assertNotNull($product->imageUrl());
    }

    public function test_the_picture_is_stored_as_nul_free_base64_for_postgres(): void
    {
        $beer = $this->beer();
        $this->uploadPicture($beer);

        $stored = DB::table('products')->where('id', $beer->id)->value('image_data');

        $this->assertIsString($stored);
        $this->assertStringNotContainsString("\0", $stored, 'raw bytea parameters are cut off at NUL on PostgreSQL');

        $bytes = base64_decode($stored, true);
        $this->assertNotFalse($bytes);
        $this->assertSame('image/webp', getimagesizefromstring($bytes)['mime']);
        $this->assertSame($bytes, $beer->fresh()->image_data);
    }

    public function test_the_cleanup_migration_clears_truncated_picture_stubs(): void
    {
        $beer = $this->beer();
        DB::table('products')->where('id', $beer->id)->update([
            'image_data' => "RIFF\x1c\x3e", // cut off at the first NUL byte
            'image_mime' => 'image/webp',
        ]);

        $migration = require base_path('database/migrations/2026_12_18_120000_clear_corrupted_product_images.php');
        $migration->up();

        $beer->refresh();
        $this->assertNull($beer->image_data);
        $this->assertNull($beer->image_mime);
        $this->assertNull($beer->imageUrl());
        $this->get(route('products.image', ['product' => $beer->id]))->assertNotFound();
    }
}
