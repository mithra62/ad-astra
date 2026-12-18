<?php

namespace Tests\Feature\Api;

use AdAstra\Models\Category;
use AdAstra\Models\Category\Group as CategoryGroup;
use AdAstra\Models\Entry;
use AdAstra\Models\EntryAuthor;
use AdAstra\Models\EntryGroup;
use AdAstra\Models\EntryTree;
use AdAstra\Models\EntryType;
use AdAstra\Models\FieldLayout;
use AdAstra\Models\FieldLayout\Tab;
use AdAstra\Models\FieldLayout\TabElement;
use AdAstra\Models\Status;
use AdAstra\Models\User;
use AdAstra\Services\EntryTreeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Api\Concerns\AuthenticatesApiUsers;
use Tests\Feature\Api\Concerns\CreatesFields;
use Tests\TestCase;

/**
 * Feature coverage for what an entry editor needs beyond plain entry CRUD:
 * the entry group schema, the group "show" extras, the list filters, Entry
 * Tree data on entry responses, the by-ID entry routes and the parent picker.
 *
 * Plain entry CRUD under /entry-groups/{group}/entries is covered by
 * EntriesApiTest.
 */
class EntryEditorApiTest extends TestCase
{
    use AuthenticatesApiUsers;
    use CreatesFields;
    use RefreshDatabase;

    private const PERMISSIONS = ['read entries', 'create entry', 'edit entry', 'delete entry'];

    private function group(array $attributes = []): EntryGroup
    {
        $group = EntryGroup::factory()->create($attributes);

        Status::factory()->default()->create([
            'status_group_id' => $group->status_group_id,
            'handle' => 'draft',
            'sort_order' => 1,
        ]);

        return $group;
    }

    private function typeFor(EntryGroup $group, array $attributes = []): EntryType
    {
        return EntryType::factory()->create(array_merge(['entry_group_id' => $group->id], $attributes));
    }

    private function entryIn(EntryGroup $group, array $attributes = [], ?EntryType $type = null): Entry
    {
        return Entry::factory()->create(array_merge([
            'entry_group_id' => $group->id,
            'entry_type_id' => ($type ?? $this->typeFor($group))->id,
        ], $attributes));
    }

    private function treeEntryIn(EntryGroup $group, string $handle, ?Entry $parent = null, array $attributes = []): Entry
    {
        $entry = $this->entryIn(
            $group,
            array_merge(['handle' => $handle], $attributes),
            $this->typeFor($group, ['has_entry_tree' => true])
        );

        $parentNode = $parent ? EntryTree::where('entry_id', $parent->id)->firstOrFail() : null;
        app(EntryTreeService::class)->createTreeNode($entry, $handle, $parentNode, null, false);

        return $entry;
    }

    // -------------------------------------------------------------------------
    // entry group schema
    // -------------------------------------------------------------------------

    public function test_schema_returns_everything_an_entry_form_needs(): void
    {
        $groupLayout = FieldLayout::factory()->create(['name' => 'A group layout']);
        $typeLayout = FieldLayout::factory()->create(['name' => 'B type layout']);
        $element = TabElement::factory()->create([
            'field_layout_tab_id' => Tab::factory()->create(['field_layout_id' => $typeLayout->id])->id,
            'field_id' => $this->field(['handle' => 'summary'])->id,
            'required' => true,
        ]);
        FieldLayout::factory()->create(['name' => 'Unrelated']);

        $group = $this->group(['field_layout_id' => $groupLayout->id]);
        $type = $this->typeFor($group, ['field_layout_id' => $typeLayout->id]);
        // A second type on the same layout must not repeat the layout.
        $this->typeFor($group, ['field_layout_id' => $typeLayout->id]);

        $published = Status::factory()->create([
            'status_group_id' => $group->status_group_id,
            'handle' => 'published',
            'sort_order' => 2,
        ]);

        $categoryGroup = CategoryGroup::factory()->create();
        $group->categoryGroups()->attach($categoryGroup);
        $category = Category::factory()->create(['group_id' => $categoryGroup->id]);

        $named = EntryAuthor::factory()->create(['display_name' => 'Zed Named']);
        $unnamed = EntryAuthor::factory()->create([
            'user_id' => User::factory()->create(['name' => 'Fallback Name'])->id,
        ]);
        EntryAuthor::factory()->pending()->create();

        $this->actingAsSuperAdmin();

        $response = $this->getJson("/api/v1/entry-groups/{$group->id}/schema")
            ->assertOk()
            ->assertJsonPath('data.group.id', $group->id)
            ->assertJsonCount(2, 'data.entry_types')
            ->assertJsonPath('data.entry_types.0.entry_behavior.id', $type->entry_behavior_id)
            ->assertJsonCount(2, 'data.field_layouts')
            ->assertJsonPath('data.field_layouts.0.id', $groupLayout->id)
            ->assertJsonPath('data.field_layouts.1.id', $typeLayout->id)
            ->assertJsonPath('data.field_layouts.1.tabs.0.elements.0.id', $element->id)
            ->assertJsonPath('data.field_layouts.1.tabs.0.elements.0.required', true)
            ->assertJsonPath('data.field_layouts.1.tabs.0.elements.0.field.handle', 'summary')
            ->assertJsonPath('data.statuses.0.handle', 'draft')
            ->assertJsonPath('data.statuses.1.id', $published->id)
            ->assertJsonPath('data.category_groups.0.id', $categoryGroup->id)
            ->assertJsonPath('data.category_groups.0.categories.0.id', $category->id)
            ->assertJsonCount(2, 'data.authors');

        $authors = collect($response->json('data.authors'))->keyBy('id');
        $this->assertSame('Zed Named', $authors[$named->user_id]['display_name']);
        $this->assertSame('Fallback Name', $authors[$unnamed->user_id]['display_name']);
    }

    public function test_schema_returns_404_for_missing_group(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entry-groups/999999/schema')->assertNotFound();
    }

    public function test_schema_denies_user_without_read_permission_with_404(): void
    {
        $group = $this->group();

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson("/api/v1/entry-groups/{$group->id}/schema")->assertNotFound();
    }

    // -------------------------------------------------------------------------
    // entry group show extras
    // -------------------------------------------------------------------------

    public function test_group_show_includes_types_category_groups_and_status_counts(): void
    {
        $group = $this->group();
        $type = $this->typeFor($group);
        $categoryGroup = CategoryGroup::factory()->create();
        $group->categoryGroups()->attach($categoryGroup);

        $draft = Status::where('status_group_id', $group->status_group_id)->where('handle', 'draft')->firstOrFail();
        $published = Status::factory()->create(['status_group_id' => $group->status_group_id, 'handle' => 'published']);
        $this->entryIn($group, ['status_id' => $draft->id, 'status_handle' => 'draft'], $type);
        $this->entryIn($group, ['status_id' => $draft->id, 'status_handle' => 'draft'], $type);
        $this->entryIn($group, ['status_id' => $published->id, 'status_handle' => 'published'], $type);

        $this->actingAsSuperAdmin();

        $response = $this->getJson("/api/v1/entry-groups/{$group->id}")
            ->assertOk()
            ->assertJsonPath('data.entry_types.0.id', $type->id)
            ->assertJsonPath('data.category_groups.0.id', $categoryGroup->id);

        $counts = collect($response->json('status_counts'))->pluck('count', 'status_handle')->all();
        $this->assertSame(['draft' => 2, 'published' => 1], $counts);
    }

    // -------------------------------------------------------------------------
    // entry list filters
    // -------------------------------------------------------------------------

    public function test_entry_index_filters_by_status_type_and_title(): void
    {
        $group = $this->group();
        $article = $this->typeFor($group, ['handle' => 'article']);
        $page = $this->typeFor($group, ['handle' => 'page']);

        $a = $this->entryIn($group, ['title' => 'Winter lineup', 'status_handle' => 'draft'], $article);
        $b = $this->entryIn($group, ['title' => 'Summer lineup', 'status_handle' => 'published'], $article);
        $c = $this->entryIn($group, ['title' => '50% off popcorn', 'status_handle' => 'published'], $page);

        $this->actingAsSuperAdmin();
        $base = "/api/v1/entry-groups/{$group->id}/entries";

        $this->assertEqualsCanonicalizing(
            [$b->id, $c->id],
            $this->getJson("{$base}?status=published")->assertOk()->json('data.*.id')
        );
        $this->assertEqualsCanonicalizing(
            [$a->id, $b->id],
            $this->getJson("{$base}?type=article")->assertOk()->json('data.*.id')
        );
        $this->assertEqualsCanonicalizing(
            [$a->id, $b->id],
            $this->getJson("{$base}?q=lineup")->assertOk()->json('data.*.id')
        );
        $this->assertSame(
            [$b->id],
            $this->getJson("{$base}?q=lineup&status=published&type=article")->assertOk()->json('data.*.id')
        );
        // "%" must match a literal percent sign, not every title.
        $this->assertSame(
            [$c->id],
            $this->getJson($base . '?q=' . urlencode('0%'))->assertOk()->json('data.*.id')
        );
    }

    public function test_entry_index_rows_carry_their_type_and_tree_uri(): void
    {
        $group = $this->group();
        $entry = $this->treeEntryIn($group, 'about');

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/entry-groups/{$group->id}/entries")
            ->assertOk()
            ->assertJsonPath('data.0.id', $entry->id)
            ->assertJsonPath('data.0.entry_type.id', $entry->entry_type_id)
            ->assertJsonPath('data.0.tree.uri', 'about');
    }

    // -------------------------------------------------------------------------
    // tree data on a single entry
    // -------------------------------------------------------------------------

    public function test_show_includes_tree_placement_and_parent(): void
    {
        $group = $this->group();
        $parent = $this->treeEntryIn($group, 'about', null, ['title' => 'About us']);
        $child = $this->treeEntryIn($group, 'team', $parent);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/entry-groups/{$group->id}/entries/{$child->id}")
            ->assertOk()
            ->assertJsonPath('data.tree.uri', 'about/team')
            ->assertJsonPath('data.tree.handle', 'team')
            ->assertJsonPath('data.tree.depth', 1)
            ->assertJsonPath('data.tree.is_home', false)
            ->assertJsonPath('data.tree.parent_entry_id', $parent->id)
            ->assertJsonPath('data.tree.parent.id', $parent->id)
            ->assertJsonPath('data.tree.parent.title', 'About us')
            ->assertJsonPath('data.tree.parent.uri', 'about');
    }

    public function test_show_has_a_null_tree_for_an_entry_outside_the_tree(): void
    {
        $group = $this->group();
        $entry = $this->entryIn($group);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/entries/{$entry->id}")
            ->assertOk()
            ->assertJsonPath('data.tree', null);
    }

    // -------------------------------------------------------------------------
    // entries by ID
    // -------------------------------------------------------------------------

    public function test_by_id_routes_reject_guests_with_401(): void
    {
        $entry = $this->entryIn($this->group());

        $this->getJson("/api/v1/entries/{$entry->id}")->assertUnauthorized();
        $this->putJson("/api/v1/entries/{$entry->id}", [])->assertUnauthorized();
        $this->deleteJson("/api/v1/entries/{$entry->id}")->assertUnauthorized();
    }

    public function test_show_by_id_returns_the_entry_without_knowing_its_group(): void
    {
        $group = $this->group();
        $entry = $this->entryIn($group, ['title' => 'Findable']);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/entries/{$entry->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $entry->id)
            ->assertJsonPath('data.title', 'Findable')
            ->assertJsonPath('data.entry_group_id', $group->id);
    }

    public function test_update_by_id_changes_the_entry(): void
    {
        $entry = $this->entryIn($this->group(), ['title' => 'Old', 'handle' => 'keep']);

        $this->actingAsSuperAdmin();

        $this->putJson("/api/v1/entries/{$entry->id}", ['title' => 'New', 'handle' => 'keep'])
            ->assertOk()
            ->assertJsonPath('data.title', 'New');

        $this->assertDatabaseHas('entries', ['id' => $entry->id, 'title' => 'New']);
    }

    public function test_destroy_by_id_deletes_the_entry(): void
    {
        $entry = $this->entryIn($this->group());

        $this->actingAsSuperAdmin();

        $this->deleteJson("/api/v1/entries/{$entry->id}")->assertNoContent();

        $this->assertNull(Entry::find($entry->id));
    }

    public function test_by_id_routes_return_404_for_missing_entry(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entries/999999')->assertNotFound();
        $this->putJson('/api/v1/entries/999999', ['title' => 'X', 'handle' => 'x'])->assertNotFound();
        $this->deleteJson('/api/v1/entries/999999')->assertNotFound();
    }

    public function test_by_id_routes_enforce_the_entry_permissions(): void
    {
        $entry = $this->entryIn($this->group(), ['title' => 'Old', 'handle' => 'keep']);

        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson("/api/v1/entries/{$entry->id}")->assertNotFound();
        $this->putJson("/api/v1/entries/{$entry->id}", ['title' => 'New', 'handle' => 'keep'])->assertForbidden();
        $this->deleteJson("/api/v1/entries/{$entry->id}")->assertForbidden();

        $this->assertDatabaseHas('entries', ['id' => $entry->id, 'title' => 'Old']);
    }

    // -------------------------------------------------------------------------
    // parent picker
    // -------------------------------------------------------------------------

    public function test_parent_picker_lists_the_groups_tree_entries_by_title(): void
    {
        $group = $this->group();
        $zebra = $this->treeEntryIn($group, 'zebra', null, ['title' => 'Zebra']);
        $apple = $this->treeEntryIn($group, 'apple', null, ['title' => 'Apple']);
        $this->entryIn($group, ['title' => 'Not in the tree']);
        $this->treeEntryIn($this->group(), 'elsewhere');

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/entries/parent-picker?entry_group_id={$group->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'title', 'uri']], 'meta' => ['total', 'current_page', 'last_page', 'per_page']])
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $apple->id)
            ->assertJsonPath('data.0.uri', 'apple')
            ->assertJsonPath('data.1.id', $zebra->id);
    }

    public function test_parent_picker_excludes_an_entry_and_searches_titles(): void
    {
        $group = $this->group();
        $self = $this->treeEntryIn($group, 'self', null, ['title' => 'Pricing page']);
        $other = $this->treeEntryIn($group, 'other', null, ['title' => 'Pricing archive']);
        $this->treeEntryIn($group, 'about', null, ['title' => 'About']);

        $this->actingAsSuperAdmin();

        $this->getJson("/api/v1/entries/parent-picker?entry_group_id={$group->id}&exclude={$self->id}&q=pricing")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $other->id);
    }

    public function test_parent_picker_requires_an_entry_group(): void
    {
        $this->actingAsSuperAdmin();

        $this->getJson('/api/v1/entries/parent-picker')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['entry_group_id']);
    }

    public function test_parent_picker_denies_user_without_read_permission_with_404(): void
    {
        $this->actingAsUserWithout(self::PERMISSIONS);

        $this->getJson('/api/v1/entries/parent-picker?entry_group_id=1')->assertNotFound();
    }
}
