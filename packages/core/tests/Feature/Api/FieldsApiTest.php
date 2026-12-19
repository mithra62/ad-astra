<?php

namespace Tests\Feature\Api;

use AdAstra\Field\Types\Text;
use AdAstra\Field\Types\Textarea;
use AdAstra\Models\Field;
use AdAstra\Models\Field\Group as FieldGroup;
use AdAstra\Models\Field\Type as FieldType;
use AdAstra\Models\FieldLayout;
use AdAstra\Models\FieldLayout\Tab;
use AdAstra\Models\FieldLayout\TabElement;
use AdAstra\Models\FieldValue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\Concerns\AuthenticatesApiUsers;
use Tests\TestCase;

/**
 * Feature coverage for the Fields and FieldTypes API controllers.
 *
 * Fields are nested under a field group and scoped to it: a field that is not
 * in the group in the URL is a 404. Reads require "read fields" (404 without);
 * store/update authorize() require "create field" / "edit field" (403);
 * destroy aborts 403 without "delete field".
 */
class FieldsApiTest extends TestCase
{
    use AuthenticatesApiUsers;
    use RefreshDatabase;

    private const PERMISSIONS = ['read fields', 'create field', 'edit field', 'delete field'];

    /**
     * field_types.object is unique, so tests share one row per type class
     * instead of letting each factory call insert its own.
     */
    private function type(string $class = Text::class): FieldType
    {
        return FieldType::firstOrCreate(
            ['object' => $class],
            ['name' => class_basename($class), 'settings' => []]
        );
    }

    private function fieldIn(FieldGroup $group, array $attributes = []): Field
    {
        $field = Field::factory()->create(array_merge(['field_type_id' => $this->type()->id], $attributes));
        $group->fields()->attach($field);

        return $field;
    }

    public function test_index_rejects_guests_with_401(): void
    {
        $group = FieldGroup::factory()->create();

        $this->getJson("/api/v1/field-groups/{$group->id}/fields")->assertUnauthorized();
    }

    public function test_index_lists_only_the_groups_fields(): void
    {
        $group = FieldGroup::factory()->create();
        $field = $this->fieldIn($group);
        $this->fieldIn(FieldGroup::factory()->create());

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-groups/{$group->id}/fields")
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links', 'pagination_info'])
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $field->id)
            ->assertJsonPath('data.0.type.handle', $field->typeInstance()->handle());
    }

    public function test_index_returns_404_for_missing_group(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-groups/999999/fields')->assertNotFound();
    }

    public function test_index_denies_user_without_read_permission_with_404(): void
    {
        $group = FieldGroup::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson("/api/v1/field-groups/{$group->id}/fields")->assertNotFound();
    }

    public function test_show_returns_the_field_with_groups_and_layouts(): void
    {
        $group = FieldGroup::factory()->create();
        $field = $this->fieldIn($group);
        $layout = FieldLayout::factory()->create(['name' => 'Article Layout']);
        TabElement::factory()->create([
            'field_layout_tab_id' => Tab::factory()->create(['field_layout_id' => $layout->id])->id,
            'field_id' => $field->id,
        ]);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-groups/{$group->id}/fields/{$field->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $field->id)
            ->assertJsonPath('data.groups.0.id', $group->id)
            ->assertJsonPath('data.layouts.0.id', $layout->id)
            ->assertJsonPath('data.layouts.0.title', 'Article Layout');
    }

    public function test_show_returns_404_when_field_is_in_another_group(): void
    {
        $group = FieldGroup::factory()->create();
        $elsewhere = $this->fieldIn(FieldGroup::factory()->create());

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-groups/{$group->id}/fields/{$elsewhere->id}")->assertNotFound();
    }

    public function test_store_creates_a_field_in_the_group(): void
    {
        $group = FieldGroup::factory()->create();
        $type = $this->type();

        $this->actingAsSuperAdmin();

        $response = $this->postJson("/api/v1/field-groups/{$group->id}/fields", [
            'field_type_id' => $type->id,
            'name' => 'Summary',
            'handle' => 'summary',
            'instructions' => 'One paragraph.',
        ])
            ->assertCreated()
            ->assertJsonPath('data.handle', 'summary')
            ->assertJsonPath('data.field_type_id', $type->id)
            ->assertJsonPath('data.groups.0.id', $group->id);

        $this->assertTrue($group->fields()->whereKey($response->json('data.id'))->exists());
    }

    public function test_store_validates_required_fields(): void
    {
        $group = FieldGroup::factory()->create();

        $this->actingAsSuperAdmin();

        $this->postJson("/api/v1/field-groups/{$group->id}/fields", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['field_type_id', 'name', 'handle']);
    }

    public function test_store_rejects_a_duplicate_handle(): void
    {
        $group = FieldGroup::factory()->create();
        $existing = $this->fieldIn($group, ['handle' => 'summary']);

        $this->actingAsSuperAdmin();

        $this->postJson("/api/v1/field-groups/{$group->id}/fields", [
            'field_type_id' => $existing->field_type_id,
            'name' => 'Another',
            'handle' => 'summary',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['handle']);
    }

    public function test_store_returns_404_for_missing_group(): void
    {
        $type = $this->type();

        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/field-groups/999999/fields', [
            'field_type_id' => $type->id,
            'name' => 'Summary',
            'handle' => 'summary',
        ])->assertNotFound();
    }

    public function test_store_denies_user_without_create_permission_with_403(): void
    {
        $group = FieldGroup::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->postJson("/api/v1/field-groups/{$group->id}/fields", [])->assertForbidden();
    }

    public function test_update_changes_the_field_and_may_keep_its_own_handle(): void
    {
        $group = FieldGroup::factory()->create();
        $field = $this->fieldIn($group, ['name' => 'Old', 'handle' => 'keep']);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/field-groups/{$group->id}/fields/{$field->id}", [
            'field_type_id' => $field->field_type_id,
            'name' => 'New',
            'handle' => 'keep',
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('warning', null);

        $this->assertDatabaseHas('fields', ['id' => $field->id, 'name' => 'New']);
    }

    public function test_update_refuses_a_type_change_once_the_field_has_values(): void
    {
        $group = FieldGroup::factory()->create();
        $field = $this->fieldIn($group);
        FieldValue::factory()->create(['field_id' => $field->id]);
        $otherType = $this->type(Textarea::class);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/field-groups/{$group->id}/fields/{$field->id}", [
            'field_type_id' => $otherType->id,
            'name' => $field->name,
            'handle' => $field->handle,
            'settings' => $otherType->instance()->settingsDefaults(),
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['field_type_id']);

        $this->assertDatabaseHas('fields', ['id' => $field->id, 'field_type_id' => $field->field_type_id]);
    }

    public function test_update_returns_404_when_field_is_in_another_group(): void
    {
        $group = FieldGroup::factory()->create();
        $elsewhere = $this->fieldIn(FieldGroup::factory()->create());

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/field-groups/{$group->id}/fields/{$elsewhere->id}", [
            'field_type_id' => $elsewhere->field_type_id,
            'name' => 'New',
            'handle' => $elsewhere->handle,
        ])->assertNotFound();
    }

    public function test_update_denies_user_without_edit_permission_with_403(): void
    {
        $group = FieldGroup::factory()->create();
        $field = $this->fieldIn($group);

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->putJson("/api/v1/field-groups/{$group->id}/fields/{$field->id}", [])->assertForbidden();
    }

    public function test_destroy_deletes_the_field(): void
    {
        $group = FieldGroup::factory()->create();
        $field = $this->fieldIn($group);

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/field-groups/{$group->id}/fields/{$field->id}")->assertNoContent();

        $this->assertDatabaseMissing('fields', ['id' => $field->id]);
    }

    public function test_destroy_returns_404_when_field_is_in_another_group(): void
    {
        $group = FieldGroup::factory()->create();
        $elsewhere = $this->fieldIn(FieldGroup::factory()->create());

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/field-groups/{$group->id}/fields/{$elsewhere->id}")->assertNotFound();

        $this->assertDatabaseHas('fields', ['id' => $elsewhere->id]);
    }

    public function test_destroy_denies_user_without_delete_permission_with_403(): void
    {
        $group = FieldGroup::factory()->create();
        $field = $this->fieldIn($group);

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->deleteJson("/api/v1/field-groups/{$group->id}/fields/{$field->id}")->assertForbidden();
    }

    // -------------------------------------------------------------------------
    // field types
    // -------------------------------------------------------------------------

    public function test_field_types_index_lists_installed_types(): void
    {
        $type = $this->type();

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-types')
            ->assertOk()
            ->assertJsonPath('data.0.id', $type->id)
            ->assertJsonPath('data.0.handle', $type->instance()->handle())
            ->assertJsonPath('data.0.storage_column', $type->instance()->storageColumn())
            ->assertJsonPath('data.0.is_relational', false);
    }

    public function test_field_types_index_reports_a_type_whose_class_is_gone(): void
    {
        FieldType::factory()->create(['name' => 'Broken', 'object' => 'AdAstra\\Field\\Types\\DoesNotExist']);

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-types')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Broken')
            ->assertJsonPath('data.0.handle', null);
    }

    public function test_field_types_index_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/field-types')->assertNotFound();
    }

    public function test_field_type_settings_returns_the_blueprint_form_and_defaults(): void
    {
        $type = $this->type();
        $instance = $type->instance();

        $this->actingAsSuperAdmin();

        $response = $this->getJson("/api/v1/field-types/{$type->id}/settings")
            ->assertOk()
            ->assertJsonPath('data.type.id', $type->id)
            ->assertJsonStructure(['data' => ['type', 'form', 'defaults', 'values']]);

        $this->assertSame(array_keys($instance->settingsForm()), array_keys($response->json('data.form')));
        $this->assertEquals($instance->settingsDefaults(), $response->json('data.defaults'));
        $this->assertEquals($instance->settingsDefaults(), $response->json('data.values'));
    }

    public function test_field_type_settings_returns_a_fields_saved_values(): void
    {
        $type = $this->type();
        $handle = array_key_first($type->instance()->settingsForm());
        $this->assertNotNull($handle, 'The Text field type is expected to declare at least one setting.');

        $field = Field::factory()->create(['field_type_id' => $type->id, 'settings' => [$handle => 'saved']]);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-types/{$type->id}/settings?field_id={$field->id}")
            ->assertOk()
            ->assertJsonPath("data.values.{$handle}", 'saved');
    }

    public function test_field_type_settings_ignores_saved_values_of_a_field_of_another_type(): void
    {
        $type = $this->type();
        $handle = array_key_first($type->instance()->settingsForm());
        $other = $this->type(Textarea::class);
        $field = Field::factory()->create(['field_type_id' => $other->id, 'settings' => [$handle => 'saved']]);

        $this->actingAsSuperAdmin();

        $response = $this->getJson("/api/v1/field-types/{$type->id}/settings?field_id={$field->id}")->assertOk();

        $this->assertEquals($type->instance()->settingsDefaults(), $response->json('data.values'));
    }

    public function test_field_type_settings_returns_404_for_missing_type_or_field(): void
    {
        $type = $this->type();

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-types/999999/settings')->assertNotFound();
        $this->getJson("/api/v1/field-types/{$type->id}/settings?field_id=999999")->assertNotFound();
    }

    public function test_field_type_settings_returns_422_when_the_type_class_is_gone(): void
    {
        $type = FieldType::factory()->create(['object' => 'AdAstra\\Field\\Types\\DoesNotExist']);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-types/{$type->id}/settings")->assertUnprocessable();
    }
}
