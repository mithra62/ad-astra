<?php

namespace Tests\Feature\Api;

use AdAstra\Models\EntryGroup;
use AdAstra\Models\Field\Group as FieldGroup;
use AdAstra\Models\FieldLayout;
use AdAstra\Models\FieldLayout\Tab;
use AdAstra\Models\FieldLayout\TabElement;
use AdAstra\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\Concerns\AuthenticatesApiUsers;
use Tests\Feature\Api\Concerns\CreatesFields;
use Tests\TestCase;

/**
 * Feature coverage for the FieldLayouts, FieldLayoutTabs and
 * FieldLayoutTabElements API controllers.
 *
 * Gates: reads require "read field layouts" (404 without). Layout
 * store/update authorize() require "create field layout" / "edit field layout"
 * and layout destroy "delete field layout" (403). Every tab and element write,
 * deletes included, requires "edit field layout", as in the admin.
 *
 * Scoping: a tab addressed under another layout, or an element under another
 * tab, is a 404.
 */
class FieldLayoutsApiTest extends TestCase
{
    use AuthenticatesApiUsers;
    use CreatesFields;
    use RefreshDatabase;

    private const PERMISSIONS = ['read field layouts', 'create field layout', 'edit field layout', 'delete field layout'];

    private function tabIn(FieldLayout $layout, array $attributes = []): Tab
    {
        return Tab::factory()->create(array_merge(['field_layout_id' => $layout->id], $attributes));
    }

    private function elementOn(Tab $tab, array $attributes = []): TabElement
    {
        return TabElement::factory()->create(array_merge([
            'field_layout_tab_id' => $tab->id,
            'field_id' => $this->field()->id,
        ], $attributes));
    }

    // -------------------------------------------------------------------------
    // layouts
    // -------------------------------------------------------------------------

    public function test_index_rejects_guests_with_401(): void
    {
        $this->getJson('/api/v1/field-layouts')->assertUnauthorized();
    }

    public function test_index_lists_layouts_with_tab_counts(): void
    {
        $layout = FieldLayout::factory()->create();
        $this->tabIn($layout);

        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-layouts?sort=id&direction=desc')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta', 'links', 'pagination_info'])
            ->assertJsonPath('data.0.id', $layout->id)
            ->assertJsonPath('data.0.tabs_count', 1);
    }

    public function test_index_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/field-layouts')->assertNotFound();
    }

    public function test_show_returns_the_whole_layout_tree_in_order(): void
    {
        $layout = FieldLayout::factory()->create();
        $second = $this->tabIn($layout, ['name' => 'Second', 'sort_order' => 2]);
        $first = $this->tabIn($layout, ['name' => 'First', 'sort_order' => 1]);
        $late = $this->elementOn($first, ['sort_order' => 5]);
        $early = $this->elementOn($first, ['sort_order' => 1, 'required' => true]);
        $group = EntryGroup::factory()->create(['field_layout_id' => $layout->id]);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-layouts/{$layout->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $layout->id)
            ->assertJsonPath('data.tabs.0.id', $first->id)
            ->assertJsonPath('data.tabs.1.id', $second->id)
            ->assertJsonPath('data.tabs.0.elements.0.id', $early->id)
            ->assertJsonPath('data.tabs.0.elements.0.required', true)
            ->assertJsonPath('data.tabs.0.elements.1.id', $late->id)
            ->assertJsonPath('data.tabs.0.elements.0.field.id', $early->field_id)
            ->assertJsonPath('data.tabs.0.elements.0.field.type.handle', $this->fieldType()->instance()->handle())
            ->assertJsonPath('data.entry_groups.0.id', $group->id);
    }

    public function test_show_returns_404_for_missing_layout(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/field-layouts/999999')->assertNotFound();
    }

    public function test_store_creates_a_layout_with_field_groups(): void
    {
        $fieldGroup = FieldGroup::factory()->create();

        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/field-layouts', [
            'name' => 'Article Layout',
            'handle' => 'article_layout',
            'field_groups' => [$fieldGroup->id],
        ])
            ->assertCreated()
            ->assertJsonPath('data.handle', 'article_layout')
            ->assertJsonPath('data.field_groups.0.id', $fieldGroup->id)
            ->assertJsonPath('data.tabs', []);

        $this->assertDatabaseHas('field_layouts', ['handle' => 'article_layout']);
    }

    public function test_store_rejects_a_duplicate_handle(): void
    {
        FieldLayout::factory()->create(['handle' => 'taken']);

        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/field-layouts', ['name' => 'X', 'handle' => 'taken'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['handle']);
    }

    public function test_store_denies_user_without_create_permission_with_403(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->postJson('/api/v1/field-layouts', ['name' => 'X', 'handle' => 'x'])->assertForbidden();
    }

    public function test_update_renames_the_layout_and_replaces_its_field_groups(): void
    {
        $layout = FieldLayout::factory()->create(['handle' => 'keep']);
        $layout->fieldGroups()->attach(FieldGroup::factory()->create());
        $replacement = FieldGroup::factory()->create();

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/field-layouts/{$layout->id}", [
            'name' => 'Renamed',
            'handle' => 'keep',
            'field_groups' => [$replacement->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Renamed')
            ->assertJsonCount(1, 'data.field_groups')
            ->assertJsonPath('data.field_groups.0.id', $replacement->id);
    }

    public function test_update_denies_user_without_edit_permission_with_403(): void
    {
        $layout = FieldLayout::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->putJson("/api/v1/field-layouts/{$layout->id}", ['name' => 'X', 'handle' => 'x'])->assertForbidden();
    }

    public function test_destroy_deletes_the_layout(): void
    {
        $layout = FieldLayout::factory()->create();

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/field-layouts/{$layout->id}")->assertNoContent();

        $this->assertDatabaseMissing('field_layouts', ['id' => $layout->id]);
    }

    public function test_destroy_refuses_the_layout_assigned_to_the_user_schema(): void
    {
        $layout = FieldLayout::factory()->create();
        app(Settings::class)->set('users', 'user_field_layout_id', $layout->id, null);

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/field-layouts/{$layout->id}")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['id']);

        $this->assertDatabaseHas('field_layouts', ['id' => $layout->id]);
    }

    public function test_destroy_returns_404_for_missing_layout(): void
    {
        $this->actingAsSuperAdmin();

        $this->deleteJson('/api/v1/field-layouts/999999')->assertNotFound();
    }

    public function test_destroy_denies_user_without_delete_permission_with_403(): void
    {
        $layout = FieldLayout::factory()->create();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->deleteJson("/api/v1/field-layouts/{$layout->id}")->assertForbidden();
    }

    // -------------------------------------------------------------------------
    // tabs
    // -------------------------------------------------------------------------

    public function test_tabs_index_lists_the_layouts_tabs_in_order(): void
    {
        $layout = FieldLayout::factory()->create();
        $second = $this->tabIn($layout, ['sort_order' => 2]);
        $first = $this->tabIn($layout, ['sort_order' => 1]);
        $this->tabIn(FieldLayout::factory()->create());

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-layouts/{$layout->id}/tabs")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $first->id)
            ->assertJsonPath('data.1.id', $second->id);
    }

    public function test_tab_store_adds_a_tab(): void
    {
        $layout = FieldLayout::factory()->create();

        $this->actingAsSuperAdmin();

        $this->postJson("/api/v1/field-layouts/{$layout->id}/tabs", [
            'name' => 'Content',
            'handle' => 'content',
            'sort_order' => 3,
        ])
            ->assertCreated()
            ->assertJsonPath('data.handle', 'content')
            ->assertJsonPath('data.field_layout_id', $layout->id)
            ->assertJsonPath('data.sort_order', 3)
            ->assertJsonPath('data.elements', []);
    }

    public function test_tab_store_rejects_a_handle_already_used_in_the_layout(): void
    {
        $layout = FieldLayout::factory()->create();
        $this->tabIn($layout, ['handle' => 'content']);

        $this->actingAsSuperAdmin();

        $this->postJson("/api/v1/field-layouts/{$layout->id}/tabs", ['name' => 'Again', 'handle' => 'content'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['handle']);
    }

    public function test_tab_store_returns_404_for_missing_layout(): void
    {
        $this->actingAsSuperAdmin();

        $this->postJson('/api/v1/field-layouts/999999/tabs', ['name' => 'Content', 'handle' => 'content'])
            ->assertNotFound();
    }

    public function test_tab_show_returns_404_when_tab_is_in_another_layout(): void
    {
        $layout = FieldLayout::factory()->create();
        $foreign = $this->tabIn(FieldLayout::factory()->create());

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/field-layouts/{$layout->id}/tabs/{$foreign->id}")->assertNotFound();
    }

    public function test_tab_update_changes_name_and_order(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout, ['name' => 'Old', 'handle' => 'keep', 'sort_order' => 1]);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}", [
            'name' => 'New',
            'handle' => 'keep',
            'sort_order' => 7,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'New')
            ->assertJsonPath('data.sort_order', 7);
    }

    public function test_tab_destroy_removes_the_tab(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}")->assertNoContent();

        $this->assertDatabaseMissing('field_layout_tabs', ['id' => $tab->id]);
    }

    public function test_tab_writes_deny_user_without_edit_permission_with_403(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->postJson("/api/v1/field-layouts/{$layout->id}/tabs", ['name' => 'X', 'handle' => 'x'])->assertForbidden();
        $this->putJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}", ['name' => 'X', 'handle' => 'x'])->assertForbidden();
        $this->deleteJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}")->assertForbidden();

        $this->assertDatabaseHas('field_layout_tabs', ['id' => $tab->id]);
    }

    public function test_tab_reads_deny_user_without_read_permission_with_404(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson("/api/v1/field-layouts/{$layout->id}/tabs")->assertNotFound();
        $this->getJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}")->assertNotFound();
        $this->getJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/available-fields")->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // available fields
    // -------------------------------------------------------------------------

    public function test_available_fields_excludes_fields_already_on_any_tab_of_the_layout(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $otherTab = $this->tabIn($layout);
        $placed = $this->elementOn($otherTab);
        $free = $this->field();

        $this->actingAsSuperAdmin();

        $ids = $this->getJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/available-fields")
            ->assertOk()
            ->json('data.*.id');

        $this->assertContains($free->id, $ids);
        $this->assertNotContains($placed->field_id, $ids);
    }

    public function test_available_fields_is_limited_to_the_layouts_field_groups(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $fieldGroup = FieldGroup::factory()->create();
        $layout->fieldGroups()->attach($fieldGroup);
        $inGroup = $this->field();
        $fieldGroup->fields()->attach($inGroup);
        $outside = $this->field();

        $this->actingAsSuperAdmin();

        $ids = $this->getJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/available-fields")
            ->assertOk()
            ->json('data.*.id');

        $this->assertSame([$inGroup->id], $ids);
        $this->assertNotContains($outside->id, $ids);
    }

    // -------------------------------------------------------------------------
    // elements
    // -------------------------------------------------------------------------

    public function test_element_store_places_a_field_at_the_end_of_the_tab(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $this->elementOn($tab, ['sort_order' => 4]);
        $field = $this->field();

        $this->actingAsSuperAdmin();

        $this->postJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements", [
            'field_id' => $field->id,
            'required' => true,
            'label' => 'Custom label',
        ])
            ->assertCreated()
            ->assertJsonPath('data.field_id', $field->id)
            ->assertJsonPath('data.required', true)
            ->assertJsonPath('data.label', 'Custom label')
            ->assertJsonPath('data.sort_order', 5)
            ->assertJsonPath('data.field.id', $field->id);
    }

    public function test_element_store_rejects_a_field_already_in_the_layout(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $placed = $this->elementOn($this->tabIn($layout));

        $this->actingAsSuperAdmin();

        $this->postJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements", [
            'field_id' => $placed->field_id,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['field_id']);
    }

    public function test_element_store_returns_404_when_tab_is_in_another_layout(): void
    {
        $layout = FieldLayout::factory()->create();
        $foreign = $this->tabIn(FieldLayout::factory()->create());

        $this->actingAsSuperAdmin();

        $this->postJson("/api/v1/field-layouts/{$layout->id}/tabs/{$foreign->id}/elements", [
            'field_id' => $this->field()->id,
        ])->assertNotFound();
    }

    public function test_element_show_and_update(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $element = $this->elementOn($tab, ['sort_order' => 1]);
        $url = "/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements/{$element->id}";

        $this->actingAsSuperAdmin();

        $this->getJson($url)->assertOk()->assertJsonPath('data.id', $element->id);

        $this->putJson($url, ['required' => true, 'instructions' => 'Keep it short.', 'sort_order' => 9])
            ->assertOk()
            ->assertJsonPath('data.required', true)
            ->assertJsonPath('data.instructions', 'Keep it short.')
            ->assertJsonPath('data.sort_order', 9);
    }

    public function test_element_routes_return_404_when_element_is_on_another_tab(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $elsewhere = $this->elementOn($this->tabIn($layout));
        $url = "/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements/{$elsewhere->id}";

        $this->actingAsSuperAdmin();

        $this->getJson($url)->assertNotFound();
        $this->putJson($url, ['required' => true])->assertNotFound();
        $this->deleteJson($url)->assertNotFound();

        $this->assertDatabaseHas('field_layout_tab_elements', ['id' => $elsewhere->id]);
    }

    public function test_element_destroy_removes_the_placement_but_keeps_the_field(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $element = $this->elementOn($tab);

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements/{$element->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('field_layout_tab_elements', ['id' => $element->id]);
        $this->assertDatabaseHas('fields', ['id' => $element->field_id]);
    }

    public function test_element_bulk_update_edits_adds_and_removes_in_one_call(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $kept = $this->elementOn($tab, ['sort_order' => 1]);
        $removed = $this->elementOn($tab, ['sort_order' => 2]);
        $newField = $this->field();

        $this->actingAsSuperAdmin();

        $response = $this->putJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements/bulk", [
            'elements' => [['element_id' => $kept->id, 'sort_order' => 2, 'required' => true]],
            'new_fields' => [['field_id' => $newField->id, 'sort_order' => 1]],
            'removed_elements' => [$removed->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.id', $tab->id)
            ->assertJsonCount(2, 'data.elements');

        $this->assertSame([$newField->id, $kept->field_id], $response->json('data.elements.*.field_id'));
        $this->assertDatabaseHas('field_layout_tab_elements', ['id' => $kept->id, 'required' => true, 'sort_order' => 2]);
        $this->assertDatabaseMissing('field_layout_tab_elements', ['id' => $removed->id]);
    }

    public function test_element_bulk_update_rejects_elements_from_another_tab_and_changes_nothing(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $mine = $this->elementOn($tab, ['required' => false]);
        $foreign = $this->elementOn($this->tabIn($layout));

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements/bulk", [
            'elements' => [
                ['element_id' => $mine->id, 'required' => true],
                ['element_id' => $foreign->id, 'required' => true],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['elements']);

        $this->assertDatabaseHas('field_layout_tab_elements', ['id' => $mine->id, 'required' => false]);
    }

    public function test_element_writes_deny_user_without_edit_permission_with_403(): void
    {
        $layout = FieldLayout::factory()->create();
        $tab = $this->tabIn($layout);
        $element = $this->elementOn($tab);
        $base = "/api/v1/field-layouts/{$layout->id}/tabs/{$tab->id}/elements";

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->postJson($base, ['field_id' => $element->field_id])->assertForbidden();
        $this->putJson("{$base}/{$element->id}", ['required' => true])->assertForbidden();
        $this->putJson("{$base}/bulk", ['removed_elements' => [$element->id]])->assertForbidden();
        $this->deleteJson("{$base}/{$element->id}")->assertForbidden();

        $this->assertDatabaseHas('field_layout_tab_elements', ['id' => $element->id]);
    }
}
