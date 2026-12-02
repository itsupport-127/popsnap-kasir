<?php

namespace Tests\Feature\Photobox;

use App\Events\PhotoboxUpdated;
use App\Services\GalleryStatus;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Galeri memberi sinyal "isi galeri berubah" -> kasir menyiarkan sinyal realtime dan membuang cache status galeri. */
class GalleryChangedTest extends TestCase
{
    public function test_endpoint_is_off_without_key_and_rejects_wrong_key(): void
    {
        Event::fake([PhotoboxUpdated::class]);
        config(['services.popsnap_gallery.key' => null]);
        $this->postJson('/api/photobox/gallery-changed')->assertStatus(401);
        $this->withToken('apa-saja')->postJson('/api/photobox/gallery-changed')->assertStatus(401);

        config(['services.popsnap_gallery.key' => 'kunci-bersama']);
        $this->withToken('salah')->postJson('/api/photobox/gallery-changed')->assertStatus(401);
        $this->postJson('/api/photobox/gallery-changed')->assertStatus(401);
        Event::assertNotDispatched(PhotoboxUpdated::class);
    }

    public function test_valid_signal_broadcasts_gallery_update_and_bumps_cache_version(): void
    {
        Event::fake([PhotoboxUpdated::class]);
        config(['services.popsnap_gallery.key' => 'kunci-bersama', 'broadcasting.default' => 'reverb']);
        $v = GalleryStatus::version();

        $this->withToken('kunci-bersama')->postJson('/api/photobox/gallery-changed')->assertOk()->assertJson(['ok' => true]);

        Event::assertDispatched(PhotoboxUpdated::class, fn ($e) => $e->kind === 'gallery');
        $this->assertSame($v + 1, GalleryStatus::version(), 'cache status galeri harus dianggap basi');
    }
}
