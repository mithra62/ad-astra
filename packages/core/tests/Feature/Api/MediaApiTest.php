<?php

namespace Tests\Feature\Api;

use AdAstra\Models\Media;
use AdAstra\Models\Media\Library;
use AdAstra\Models\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

/**
 * Feature coverage for the Media API controller.
 *
 * Gates: list, show, picker and download require "read media" (404 without);
 * upload authorize() requires "upload media" (403); update and destroy abort
 * 403 without "edit media" / "delete media".
 */
class MediaApiTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    private const PERMISSIONS = ['read media', 'upload media', 'edit media', 'delete media'];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function upload(Library $library, array $data): \Illuminate\Testing\TestResponse
    {
        return $this->post("/api/v1/media-libraries/{$library->id}/media", $data, ['Accept' => 'application/json']);
    }

    // -------------------------------------------------------------------------
    // listing
    // -------------------------------------------------------------------------

    public function test_index_rejects_guests_with_401(): void
    {
        $this->getJson('/api/v1/media')->assertUnauthorized();
    }

    public function test_index_lists_media_and_filters_by_library(): void
    {
        $mine = Media::factory()->pdf()->create();
        Media::factory()->pdf()->create();

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links', 'pagination_info'])
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/media?library_id=' . $mine->library_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id)
            ->assertJsonPath('data.0.library.id', $mine->library_id)
            ->assertJsonPath('data.0.is_image', false);
    }

    public function test_index_searches_name_and_original_name_treating_wildcards_literally(): void
    {
        $byName = Media::factory()->pdf()->create(['name' => 'Annual report', 'original_name' => 'a.pdf']);
        $byFile = Media::factory()->pdf()->create(['name' => 'Other', 'original_name' => 'report-2026.pdf']);
        $literal = Media::factory()->pdf()->create(['name' => '100% cotton', 'original_name' => 'c.pdf']);

        $this->actingAsSuperAdmin();

        $ids = $this->getJson('/api/v1/media?q=report')->assertOk()->json('data.*.id');
        $this->assertEqualsCanonicalizing([$byName->id, $byFile->id], $ids);

        // "%" must match a literal percent sign, not every row.
        $this->getJson('/api/v1/media?q=' . urlencode('0%'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $literal->id);
    }

    public function test_index_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/media')->assertNotFound();
    }

    public function test_library_index_lists_only_that_librarys_media(): void
    {
        $mine = Media::factory()->pdf()->create();
        Media::factory()->pdf()->create();

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/media-libraries/{$mine->library_id}/media")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_library_index_returns_404_for_missing_library(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media-libraries/999999/media')->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // upload
    // -------------------------------------------------------------------------

    public function test_upload_stores_the_file_and_creates_the_record(): void
    {
        $library = Library::factory()->create();

        $this->actingAsSuperAdmin();

        $response = $this->upload($library, [
            'file' => UploadedFile::fake()->image('photo.jpg'),
            'name' => 'Lobby photo',
        ])
            ->assertCreated()
            ->assertJsonPath('data.library_id', $library->id)
            ->assertJsonPath('data.name', 'Lobby photo')
            ->assertJsonPath('data.original_name', 'photo.jpg')
            ->assertJsonPath('data.is_image', true);

        $media = Media::findOrFail($response->json('data.id'));
        Storage::disk('local')->assertExists($media->path);
    }

    public function test_upload_enforces_the_librarys_allowed_types(): void
    {
        $library = Library::factory()->create(['allowed_types' => ['image/png']]);

        $this->actingAsSuperAdmin();

        $this->upload($library, ['file' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->assertDatabaseCount('media', 0);
    }

    public function test_upload_requires_a_file(): void
    {
        $library = Library::factory()->create();

        $this->actingAsSuperAdmin();

        $this->upload($library, [])->assertUnprocessable()->assertJsonValidationErrors(['file']);
    }

    public function test_upload_returns_404_for_missing_library(): void
    {
        $this->actingAsSuperAdmin();

        $this->post(
            '/api/v1/media-libraries/999999/media',
            ['file' => UploadedFile::fake()->image('photo.jpg')],
            ['Accept' => 'application/json']
        )->assertNotFound();
    }

    public function test_upload_denies_user_without_upload_permission_with_403(): void
    {
        $library = Library::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->upload($library, ['file' => UploadedFile::fake()->image('photo.jpg')])->assertForbidden();

        $this->assertDatabaseCount('media', 0);
    }

    // -------------------------------------------------------------------------
    // picker
    // -------------------------------------------------------------------------

    public function test_picker_returns_media_of_the_requested_libraries_newest_first(): void
    {
        $library = Library::factory()->create();
        $older = Media::factory()->pdf()->create(['library_id' => $library->id]);
        $newer = Media::factory()->pdf()->create(['library_id' => $library->id]);
        Media::factory()->pdf()->create();

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media/picker?library_id[]=' . $library->id)
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'original_name', 'mime_type', 'size', 'library_id', 'library_name', 'url', 'thumbnail_url', 'is_image']],
                'meta' => ['total', 'current_page', 'last_page', 'per_page'],
            ])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 24)
            ->assertJsonPath('data.0.id', $newer->id)
            ->assertJsonPath('data.1.id', $older->id)
            ->assertJsonPath('data.0.library_name', $library->name)
            ->assertJsonPath('data.0.thumbnail_url', null);
    }

    public function test_picker_searches_within_the_libraries(): void
    {
        $library = Library::factory()->create();
        $match = Media::factory()->pdf()->create(['library_id' => $library->id, 'name' => 'Season poster']);
        Media::factory()->pdf()->create(['library_id' => $library->id, 'name' => 'Menu']);

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media/picker?q=poster&library_id[]=' . $library->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_picker_requires_library_ids(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media/picker')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['library_id']);
    }

    public function test_picker_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/media/picker?library_id[]=1')->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // show / update / destroy / download
    // -------------------------------------------------------------------------

    public function test_show_returns_the_media_item(): void
    {
        $media = Media::factory()->pdf()->create();

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/media/{$media->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $media->id)
            ->assertJsonPath('data.mime_type', 'application/pdf')
            ->assertJsonPath('data.categories', []);
    }

    public function test_show_returns_404_for_missing_media(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media/999999')->assertNotFound();
    }

    public function test_update_changes_the_name_and_status(): void
    {
        $library = Library::factory()->withStatusGroup()->create();
        $status = Status::factory()->create([
            'status_group_id' => $library->status_group_id,
            'handle' => 'approved',
            'is_public' => true,
        ]);
        $media = Media::factory()->pdf()->create(['library_id' => $library->id, 'name' => 'Old']);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/media/{$media->id}", ['name' => 'New', 'status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.status_handle', 'approved')
            ->assertJsonPath('data.status_is_public', true);

        $this->assertDatabaseHas('media', ['id' => $media->id, 'name' => 'New', 'status_id' => $status->id]);
    }

    public function test_update_rejects_a_status_from_outside_the_librarys_status_group(): void
    {
        $library = Library::factory()->withStatusGroup()->create();
        Status::factory()->create(['handle' => 'foreign']);
        $media = Media::factory()->pdf()->create(['library_id' => $library->id]);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/media/{$media->id}", ['status' => 'foreign'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_update_returns_404_for_missing_media(): void
    {
        $this->actingAsSuperAdmin();

        $this->putJson('/api/v1/media/999999', ['name' => 'New'])->assertNotFound();
    }

    public function test_update_denies_user_without_edit_permission_with_403(): void
    {
        $media = Media::factory()->pdf()->create(['name' => 'Old']);

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->putJson("/api/v1/media/{$media->id}", ['name' => 'New'])->assertForbidden();

        $this->assertDatabaseHas('media', ['id' => $media->id, 'name' => 'Old']);
    }

    public function test_destroy_soft_deletes_the_media_item(): void
    {
        $media = Media::factory()->pdf()->create();

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/media/{$media->id}")->assertNoContent();

        $this->assertSoftDeleted('media', ['id' => $media->id]);
        $this->getJson("/api/v1/media/{$media->id}")->assertNotFound();
    }

    public function test_destroy_denies_user_without_delete_permission_with_403(): void
    {
        $media = Media::factory()->pdf()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->deleteJson("/api/v1/media/{$media->id}")->assertForbidden();

        $this->assertNotSoftDeleted('media', ['id' => $media->id]);
    }

    public function test_download_streams_the_file_under_its_original_name(): void
    {
        $media = Media::factory()->pdf()->create(['original_name' => 'brochure.pdf']);
        Storage::disk('local')->put($media->path, 'PDF-BYTES');

        $this->actingAsSuperAdmin();

        $response = $this->get("/api/v1/media/{$media->id}/download", ['Accept' => 'application/json'])
            ->assertOk()
            ->assertDownload('brochure.pdf');

        $this->assertSame('PDF-BYTES', $response->streamedContent());
    }

    public function test_download_returns_404_when_the_file_is_missing_from_disk(): void
    {
        $media = Media::factory()->pdf()->create();

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/media/{$media->id}/download")->assertNotFound();
    }

    public function test_download_denies_user_without_read_permission_with_404(): void
    {
        $media = Media::factory()->pdf()->create();
        Storage::disk('local')->put($media->path, 'PDF-BYTES');

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson("/api/v1/media/{$media->id}/download")->assertNotFound();
    }
}
