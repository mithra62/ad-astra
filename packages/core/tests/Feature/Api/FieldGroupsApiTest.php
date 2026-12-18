<?php

namespace Tests\Feature\Api;

use AdAstra\Models\Field;
use AdAstra\Models\Field\Group as FieldGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

/**
 * Feature coverage for the FieldGroups API controller.
 *
 * Gates: reads require "read field groups" (404 without); store/update
 * authorize() require "create field group" / "edit field group" (403);
 * destroy aborts 403 without "delete field group".
 */
class FieldGroupsApiTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    private const PERMISSIONS = ['read field groups', 'create field group', 'edit field group', 'delete field group'];

    public function test_index_rejects_guests_with_401(): void
    {
        $this->getJson('/api/v1/field-groups')->assertUnauthorized();
    }

    public function test_index_lists_groups_with_field_counts(): void
    {
        $group = FieldGroup::factory()->create();
        $group->fields()->attach(Field::factory()->create());

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-groups')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links', 'pagination_info'])
            ->assertJsonPath('data.0.id', $group->id)
            ->assertJsonPath('data.0.fields_count', 1);
    }

    public function test_index_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/field-groups')->assertNotFound();
    }

    public function test_show_returns_the_group(): void
    {
        $group = FieldGroup::factory()->create();

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-groups/{$group->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $group->id)
            ->assertJsonPath('data.fields_count', 0);
    }

    public function test_show_returns_404_for_missing_group(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-groups/999999')->assertNotFound();
    }

    public function test_store_creates_a_group(): void
    {
        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/field-groups', [
            'name' => 'SEO',
            'handle' => 'seo',
            'description' => 'Search fields',
        ])
            ->assertCreated()
            ->assertJsonPath('data.handle', 'seo')
            ->assertJsonPath('data.description', 'Search fields');

        $this->assertDatabaseHas('field_groups', ['handle' => 'seo']);
    }

    public function test_store_rejects_a_duplicate_handle(): void
    {
        FieldGroup::factory()->create(['handle' => 'seo']);

        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/field-groups', ['name' => 'Other', 'handle' => 'seo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['handle']);
    }

    public function test_store_denies_user_without_create_permission_with_403(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->postJson('/api/v1/field-groups', ['name' => 'SEO', 'handle' => 'seo'])->assertForbidden();
    }

    public function test_update_changes_the_group_and_may_keep_its_own_handle(): void
    {
        $group = FieldGroup::factory()->create(['name' => 'Old', 'handle' => 'keep']);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/field-groups/{$group->id}", ['name' => 'New', 'handle' => 'keep'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New');

        $this->assertDatabaseHas('field_groups', ['id' => $group->id, 'name' => 'New']);
    }

    public function test_update_returns_404_for_missing_group(): void
    {
        $this->actingAsSuperAdmin();

        $this->putJson('/api/v1/field-groups/999999', ['name' => 'X', 'handle' => 'x'])->assertNotFound();
    }

    public function test_update_denies_user_without_edit_permission_with_403(): void
    {
        $group = FieldGroup::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->putJson("/api/v1/field-groups/{$group->id}", ['name' => 'X', 'handle' => 'x'])->assertForbidden();
    }

    public function test_destroy_deletes_the_group(): void
    {
        $group = FieldGroup::factory()->create();

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/field-groups/{$group->id}")->assertNoContent();

        $this->assertDatabaseMissing('field_groups', ['id' => $group->id]);
    }

    public function test_destroy_denies_user_without_delete_permission_with_403(): void
    {
        $group = FieldGroup::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->deleteJson("/api/v1/field-groups/{$group->id}")->assertForbidden();
    }
}
