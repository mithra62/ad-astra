<?php

namespace Tests\Feature;

use AdAstra\EntryTypes\EntryBehaviorRegistry;
use AdAstra\Models\Entry;
use AdAstra\Models\EntryBehavior;
use AdAstra\Models\EntryGroup;
use AdAstra\Models\EntryTree;
use AdAstra\Models\EntryType;
use AdAstra\Models\Status;
use AdAstra\Models\StatusGroup;
use AdAstra\Models\User;
use AdAstra\Services\EntryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\Stubs\SpyEntryType;
use Tests\TestCase;

/**
 * EntryService::create() must write the entry and its Entry Tree node as one
 * unit: a tree failure rolls the entry back (no orphaned entry without a tree
 * row), and afterCreate only runs, with the node in place, once both commit.
 *
 * Drives EntryService directly, bypassing StoreEntryRequest, because that is
 * the path (facades, seeders, custom code) where tree validation can fail
 * after the entry row has been written.
 */
class EntryCreateTreeAtomicityTest extends TestCase
{
    use RefreshDatabase;

    private EntryService $service;
    private EntryType $typeA;
    private EntryType $typeB;

    public function test_tree_handle_collision_rolls_back_the_entry(): void
    {
        $this->service->create($this->typeA->handle, ['title' => 'About', 'handle' => 'about']);

        // Entry handles are unique per group, so this passes entry validation,
        // but a second root node with handle "about" is rejected by the tree.
        try {
            $this->service->create($this->typeB->handle, ['title' => 'About B', 'handle' => 'about']);
            $this->fail('Expected the duplicate root tree handle to be rejected.');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->assertSame(1, Entry::where('handle', 'about')->count());
        $this->assertDatabaseMissing('entries', ['title' => 'About B']);
        $this->assertSame(1, EntryTree::count());
    }

    public function test_after_create_does_not_run_when_the_tree_node_fails(): void
    {
        $this->service->create($this->typeA->handle, ['title' => 'About', 'handle' => 'about']);
        SpyEntryType::reset();

        try {
            $this->service->create($this->typeB->handle, ['title' => 'About B', 'handle' => 'about']);
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->assertSame(1, SpyEntryType::$beforeCreateCalls);
        $this->assertSame(0, SpyEntryType::$afterCreateCalls);
    }

    public function test_failed_home_placement_keeps_the_existing_home_node(): void
    {
        $home = $this->service->create($this->typeA->handle, ['title' => 'Home', 'handle' => 'home-page', 'is_home' => true]);
        $parent = $this->service->create($this->typeA->handle, ['title' => 'Parent', 'handle' => 'parent']);

        // createFromData demotes the current home node before createTreeNode
        // rejects a home node with a parent. The demotion must roll back too.
        try {
            $this->service->create($this->typeB->handle, [
                'title' => 'New Home',
                'handle' => 'new-home',
                'is_home' => true,
                'parent_entry_id' => $parent->id,
            ]);
            $this->fail('Expected a non-root home node to be rejected.');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->assertDatabaseMissing('entries', ['handle' => 'new-home']);
        $this->assertTrue((bool) $home->entryTree()->first()->is_home);
        $this->assertSame(1, EntryTree::where('is_home', true)->count());
    }

    public function test_after_create_sees_the_tree_node(): void
    {
        $entry = $this->service->create($this->typeA->handle, ['title' => 'About', 'handle' => 'about']);

        $this->assertSame(1, SpyEntryType::$afterCreateCalls);
        $this->assertTrue(SpyEntryType::$afterCreateSawTree);
        $this->assertNotNull($entry->entryTree()->first());
    }

    protected function setUp(): void
    {
        parent::setUp();

        SpyEntryType::reset();

        $this->service = app(EntryService::class);
        $this->actingAs(User::factory()->create());

        $statusGroup = StatusGroup::factory()->create();
        Status::factory()->create([
            'status_group_id' => $statusGroup->id,
            'handle' => 'draft',
            'is_default' => true,
            'is_public' => false,
        ]);

        $alias = 'behavior.spy-' . uniqid();
        EntryBehaviorRegistry::register([$alias => SpyEntryType::class]);
        $behavior = EntryBehavior::create([
            'name' => 'Spy',
            'handle' => 'spy-' . uniqid(),
            'class' => $alias,
        ]);

        // Two groups so the same entry handle is legal in each.
        $this->typeA = $this->makeTreeType($statusGroup, $behavior, 'a');
        $this->typeB = $this->makeTreeType($statusGroup, $behavior, 'b');
    }

    private function makeTreeType(StatusGroup $statusGroup, EntryBehavior $behavior, string $suffix): EntryType
    {
        $group = EntryGroup::factory()->create(['status_group_id' => $statusGroup->id]);

        return EntryType::factory()->create([
            'entry_group_id' => $group->id,
            'handle' => 'tree-type-' . $suffix . '-' . uniqid(),
            'entry_behavior_id' => $behavior->id,
            'has_entry_tree' => true,
        ]);
    }
}
