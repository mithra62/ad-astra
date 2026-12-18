<?php

namespace Tests\Feature\Api;

use AdAstra\Models\EntryBehavior;
use AdAstra\Models\EntryGroup;
use AdAstra\Models\EntryType;
use AdAstra\Models\FieldLayout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

/**
 * Feature coverage for the EntryTypes and EntryBehaviors API controllers.
 *
 * Gates: reads require "read entry types" (404 without); store/update
 * authorize() require "create entry type" / "edit entry type" (403); destroy
 * aborts 403 without "delete entry type".
 */
class EntryTypesApiTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    private const PERMISSIONS = ['read entry types', 'create entry type', 'edit entry type', 'delete entry type'];

    private function unassignedType(array $attributes = []): EntryType
    {
        return EntryType::factory()->create(array_merge(['entry_group_id' => null], $attributes));
    }

    public function test_index_rejects_guests_with_401(): void
    {
        $this->getJson('/api/v1/entry-types')->assertUnauthorized();
    }

    public function test_index_lists_types_with_their_relations(): void
    {
        $layout = FieldLayout::factory()->create();
        $type = EntryType::factory()->create(['field_layout_id' => $layout->id]);

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entry-types')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links', 'pagination_info'])
            ->assertJsonPath('data.0.id', $type->id)
            ->assertJsonPath('data.0.entry_group.id', $type->entry_group_id)
            ->assertJsonPath('data.0.field_layout.id', $layout->id)
            ->assertJsonPath('data.0.entries_count', 0);
    }

    public function test_index_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/entry-types')->assertNotFound();
    }

    public function test_index_filters_by_entry_group(): void
    {
        $mine = EntryType::factory()->create();
        EntryType::factory()->create();

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entry-types?entry_group_id=' . $mine->entry_group_id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $mine->id);
    }

    public function test_index_unassigned_returns_only_types_without_a_group(): void
    {
        $free = $this->unassignedType();
        EntryType::factory()->create();

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entry-types?unassigned=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $free->id);
    }

    public function test_index_assignable_to_returns_unassigned_types_plus_the_groups_own(): void
    {
        $group = EntryGroup::factory()->create();
        $own = EntryType::factory()->create(['entry_group_id' => $group->id]);
        $free = $this->unassignedType();
        $other = EntryType::factory()->create();

        $this->actingAsSuperAdmin();

        $ids = $this->getJson('/api/v1/entry-types?assignable_to=' . $group->id)
            ->assertOk()
            ->json('data.*.id');

        $this->assertEqualsCanonicalizing([$own->id, $free->id], $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_show_returns_the_type(): void
    {
        $type = EntryType::factory()->create();

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/entry-types/{$type->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $type->id)
            ->assertJsonPath('data.handle', $type->handle);
    }

    public function test_show_returns_404_for_missing_type(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entry-types/999999')->assertNotFound();
    }

    public function test_store_creates_an_unassigned_type(): void
    {
        $layout = FieldLayout::factory()->create();
        $behavior = EntryBehavior::factory()->create();

        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/entry-types', [
            'name' => 'Article',
            'handle' => 'article',
            'field_layout_id' => $layout->id,
            'entry_behavior_id' => $behavior->id,
            'has_entry_tree' => true,
            'max_depth' => 3,
            'allowed_parent_types' => ['page'],
            'default_template' => 'entries/article',
        ])
            ->assertCreated()
            ->assertJsonPath('data.handle', 'article')
            ->assertJsonPath('data.entry_group_id', null)
            ->assertJsonPath('data.has_entry_tree', true)
            ->assertJsonPath('data.max_depth', 3)
            ->assertJsonPath('data.allowed_parent_types', ['page'])
            ->assertJsonPath('data.entry_behavior.id', $behavior->id);

        $this->assertDatabaseHas('entry_types', ['handle' => 'article', 'field_layout_id' => $layout->id]);
    }

    public function test_store_validates_required_fields(): void
    {
        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/entry-types', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'handle', 'field_layout_id']);
    }

    public function test_store_denies_user_without_create_permission_with_403(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->postJson('/api/v1/entry-types', ['name' => 'X', 'handle' => 'x'])->assertForbidden();
    }

    public function test_update_changes_the_type(): void
    {
        $type = EntryType::factory()->create(['name' => 'Old', 'handle' => 'old']);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/entry-types/{$type->id}", [
            'name' => 'New',
            'handle' => 'old',
            'has_entry_tree' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.has_entry_tree', true);

        $this->assertDatabaseHas('entry_types', ['id' => $type->id, 'name' => 'New']);
    }

    public function test_update_rejects_a_handle_used_by_another_type(): void
    {
        EntryType::factory()->create(['handle' => 'taken']);
        $type = EntryType::factory()->create(['handle' => 'mine']);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/entry-types/{$type->id}", ['name' => 'Mine', 'handle' => 'taken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['handle']);
    }

    public function test_update_returns_404_for_missing_type(): void
    {
        $this->actingAsSuperAdmin();

        $this->putJson('/api/v1/entry-types/999999', ['name' => 'X', 'handle' => 'x'])->assertNotFound();
    }

    public function test_update_denies_user_without_edit_permission_with_403(): void
    {
        $type = EntryType::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->putJson("/api/v1/entry-types/{$type->id}", ['name' => 'X', 'handle' => 'x'])->assertForbidden();
    }

    public function test_destroy_deletes_the_type(): void
    {
        $type = EntryType::factory()->create();

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/entry-types/{$type->id}")->assertNoContent();

        $this->assertDatabaseMissing('entry_types', ['id' => $type->id]);
    }

    public function test_destroy_returns_404_for_missing_type(): void
    {
        $this->actingAsSuperAdmin();

        $this->deleteJson('/api/v1/entry-types/999999')->assertNotFound();
    }

    public function test_destroy_denies_user_without_delete_permission_with_403(): void
    {
        $type = EntryType::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->deleteJson("/api/v1/entry-types/{$type->id}")->assertForbidden();

        $this->assertDatabaseHas('entry_types', ['id' => $type->id]);
    }

    // -------------------------------------------------------------------------
    // entry behaviors
    // -------------------------------------------------------------------------

    public function test_behaviors_index_lists_behaviors_by_name(): void
    {
        EntryBehavior::query()->delete();
        EntryBehavior::factory()->create(['name' => 'Zebra']);
        EntryBehavior::factory()->create(['name' => 'Apple']);

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entry-behaviors')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Apple')
            ->assertJsonStructure(['data' => [['id', 'name', 'handle', 'class', 'description']]]);
    }

    public function test_behaviors_index_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/entry-behaviors')->assertNotFound();
    }
}
