<?php

namespace Tests\Feature\Api;

use AdAstra\Jobs\ProcessMediaLibraryRemoval;
use AdAstra\Models\Category\Group as CategoryGroup;
use AdAstra\Models\FieldLayout;
use AdAstra\Models\Media;
use AdAstra\Models\Media\Library;
use AdAstra\Models\StatusGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Api\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

/**
 * Feature coverage for the MediaLibraries API controller.
 *
 * Gates: reads require "read media libraries" (404 without); store/update
 * authorize() require "create media library" / "edit media library" (403);
 * destroy aborts 403 without "delete media library".
 */
class MediaLibrariesApiTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    private const PERMISSIONS = [
        'read media libraries',
        'create media library',
        'edit media library',
        'delete media library',
    ];

    public function test_index_rejects_guests_with_401(): void
    {
        $this->getJson('/api/v1/media-libraries')->assertUnauthorized();
    }

    public function test_index_lists_libraries_with_counts_and_totals(): void
    {
        $library = Library::factory()->create();
        Media::factory()->create(['library_id' => $library->id, 'size' => 100]);
        Media::factory()->create(['library_id' => $library->id, 'size' => 250]);

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media-libraries')
            ->assertOk()
            ->assertJsonStructure(['data', 'totals', 'meta', 'links', 'pagination_info'])
            ->assertJsonPath('data.0.id', $library->id)
            ->assertJsonPath('data.0.media_count', 2)
            ->assertJsonPath('totals.libraries', 1)
            ->assertJsonPath('totals.media', 2)
            ->assertJsonPath('totals.size', 350);
    }

    public function test_index_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/media-libraries')->assertNotFound();
    }

    public function test_options_returns_disk_names_without_their_configuration(): void
    {
        config(['filesystems.disks.secretive' => ['driver' => 's3', 'key' => 'AKIA-NOT-FOR-CLIENTS', 'secret' => 'hunter2']]);

        $this->actingAsSuperAdmin();

        $response = $this->getJson('/api/v1/media-libraries/options')
            ->assertOk()
            ->assertJsonStructure(['data' => ['disks', 'allowed_types']]);

        $this->assertContains('secretive', $response->json('data.disks'));
        $this->assertStringNotContainsString('AKIA-NOT-FOR-CLIENTS', $response->getContent());
        $this->assertStringNotContainsString('hunter2', $response->getContent());
    }

    public function test_options_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/media-libraries/options')->assertNotFound();
    }

    public function test_show_returns_the_library(): void
    {
        $library = Library::factory()->create();

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/media-libraries/{$library->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $library->id)
            ->assertJsonPath('data.adapter', 'local')
            ->assertJsonPath('data.media_count', 0);
    }

    public function test_show_returns_404_for_missing_library(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/media-libraries/999999')->assertNotFound();
    }

    public function test_store_creates_a_library_with_its_relations(): void
    {
        $statusGroup = StatusGroup::factory()->create();
        $categoryGroup = CategoryGroup::factory()->create();
        $layout = FieldLayout::factory()->create();

        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/media-libraries', [
            'name' => 'Images',
            'handle' => 'images',
            'adapter' => 'local',
            'allowed_types' => ['image/jpeg', 'image/png'],
            'max_size' => 5,
            'status_group_id' => $statusGroup->id,
            'field_layout_id' => $layout->id,
            'category_groups' => [$categoryGroup->id],
        ])
            ->assertCreated()
            ->assertJsonPath('data.handle', 'images')
            ->assertJsonPath('data.allowed_types', ['image/jpeg', 'image/png'])
            ->assertJsonPath('data.max_size', 5)
            ->assertJsonPath('data.status_group.id', $statusGroup->id)
            ->assertJsonPath('data.field_layout_id', $layout->id)
            ->assertJsonPath('data.category_groups.0.id', $categoryGroup->id);

        $this->assertDatabaseHas('media_libraries', ['handle' => 'images', 'field_layout_id' => $layout->id]);
    }

    public function test_store_validates_required_fields_and_the_field_layout(): void
    {
        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/media-libraries', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'handle', 'adapter']);

        $this->postJson('/api/v1/media-libraries', [
            'name' => 'Images',
            'handle' => 'images',
            'adapter' => 'local',
            'field_layout_id' => 999999,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['field_layout_id']);

        $this->assertDatabaseMissing('media_libraries', ['handle' => 'images']);
    }

    public function test_store_denies_user_without_create_permission_with_403(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->postJson('/api/v1/media-libraries', ['name' => 'X', 'handle' => 'x', 'adapter' => 'local'])
            ->assertForbidden();
    }

    public function test_update_changes_the_library_and_may_keep_its_own_handle(): void
    {
        $library = Library::factory()->create(['name' => 'Old', 'handle' => 'keep']);
        $library->categoryGroups()->attach(CategoryGroup::factory()->create());

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/media-libraries/{$library->id}", [
            'name' => 'New',
            'handle' => 'keep',
            'adapter' => 'local',
            'max_size' => 20,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.max_size', 20)
            ->assertJsonPath('data.category_groups', []);
    }

    public function test_update_returns_404_for_missing_library(): void
    {
        $this->actingAsSuperAdmin();

        $this->putJson('/api/v1/media-libraries/999999', ['name' => 'X', 'handle' => 'x', 'adapter' => 'local'])
            ->assertNotFound();
    }

    public function test_update_denies_user_without_edit_permission_with_403(): void
    {
        $library = Library::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->putJson("/api/v1/media-libraries/{$library->id}", ['name' => 'X', 'handle' => 'x', 'adapter' => 'local'])
            ->assertForbidden();
    }

    public function test_destroy_deletes_the_library_and_queues_media_removal(): void
    {
        Queue::fake();
        $library = Library::factory()->create();

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/media-libraries/{$library->id}")->assertNoContent();

        $this->assertDatabaseMissing('media_libraries', ['id' => $library->id]);
        Queue::assertPushed(ProcessMediaLibraryRemoval::class);
    }

    public function test_destroy_denies_user_without_delete_permission_with_403(): void
    {
        $library = Library::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->deleteJson("/api/v1/media-libraries/{$library->id}")->assertForbidden();

        $this->assertDatabaseHas('media_libraries', ['id' => $library->id]);
    }
}
