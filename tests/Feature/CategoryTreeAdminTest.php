<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryTreeAdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        CategoryResource::flushTree();
    }

    public function test_categories_are_listed_as_a_tree_with_children_under_their_parent(): void
    {
        $iphone = Product::query()->where('sku', 'ip16')->sole();
        $leaf = $iphone->category;
        $root = Category::query()->find($leaf->ancestorIds() ? last($leaf->ancestorIds()) : $leaf->id);
        $branch = [$root->id];

        for ($level = [$root->id]; $level !== [];) {
            $level = Category::query()->whereIn('parent_id', $level)->pluck('id')->all();
            $branch = [...$branch, ...$level];
        }

        $directOnRoot = Product::query()->where('category_id', $root->id)->count();
        $total = Product::query()->whereIn('category_id', $branch)->count();

        $tree = CategoryResource::tree();
        $records = Livewire::test(ListCategories::class)
            ->call('expandAllCategories')
            ->assertCanSeeTableRecords([$root, $leaf])
            ->assertSee(__('admin.categories.children_count', ['count' => $root->children()->count()]))
            ->instance()
            ->getTableRecords()
            ->pluck('id')
            ->all();

        $this->assertSame(0, $tree[$root->id]['depth']);
        $this->assertGreaterThan(0, $tree[$leaf->id]['depth']);
        $this->assertGreaterThan($directOnRoot, $tree[$root->id]['total']);
        $this->assertSame($total, $tree[$root->id]['total']);

        foreach ($records as $index => $id) {
            $parentId = Category::query()->whereKey($id)->value('parent_id');

            if ($parentId) {
                $this->assertContains($parentId, array_slice($records, 0, $index), 'Every child is listed after its parent.');
                $this->assertSame($tree[$parentId]['depth'] + 1, $tree[$id]['depth']);
            }
        }
    }

    public function test_the_list_opens_with_main_categories_and_unfolds_one_level_at_a_time(): void
    {
        $root = Category::createUnder(null, 'ტექნიკა');
        $branch = Category::createUnder($root->id, 'სამზარეულო');
        $leaf = Category::createUnder($branch->id, 'მიქსერები');
        $otherRoot = Category::createUnder(null, 'სათამაშოები');

        $page = Livewire::test(ListCategories::class)
            ->assertCanSeeTableRecords([$root, $otherRoot])
            ->assertCanNotSeeTableRecords([$branch, $leaf])
            ->callTableColumnAction('kaTranslation.title', $root)
            ->assertSet('expanded', [$root->id])
            ->assertCanSeeTableRecords([$root, $branch])
            ->assertCanNotSeeTableRecords([$leaf])
            ->callTableColumnAction('kaTranslation.title', $branch)
            ->assertCanSeeTableRecords([$branch, $leaf]);

        $records = $page->instance()->getTableRecords()->pluck('id')->all();
        $this->assertSame([$root->id, $branch->id, $leaf->id], array_slice($records, array_search($root->id, $records), 3));

        $page->callTableColumnAction('kaTranslation.title', $root)
            ->assertCanNotSeeTableRecords([$branch, $leaf])
            ->callTableColumnAction('kaTranslation.title', $otherRoot)
            ->assertRedirect(CategoryResource::getUrl('edit', ['record' => $otherRoot]))
            ->call('collapseAllCategories')
            ->assertSet('expanded', [])
            ->call('expandAllCategories')
            ->assertCanSeeTableRecords([$root, $branch, $leaf, $otherRoot])
            ->call('collapseAllCategories')
            ->searchTable('მიქსერ')
            ->assertCanSeeTableRecords([$leaf]);
    }

    public function test_several_selected_categories_move_under_another_parent_at_once(): void
    {
        $target = Category::createUnder(null, 'სამიზნე');
        $first = Category::createUnder(null, 'პირველი');
        $second = Category::createUnder(null, 'მეორე');
        $child = Category::createUnder($first->id, 'შვილი');

        Livewire::test(ListCategories::class)
            ->call('expandAllCategories')
            ->callTableBulkAction('move', [$first, $second], ['parent_id' => $target->id])
            ->assertHasNoTableBulkActionErrors()
            ->assertNotified(__('admin.categories.moved', ['count' => 2]));

        $this->assertSame($target->id, $first->fresh()->parent_id);
        $this->assertSame($target->id, $second->fresh()->parent_id);
        $this->assertSame([1, 2], [$first->fresh()->position, $second->fresh()->position]);
        $this->assertSame($first->id, $child->fresh()->parent_id);

        Livewire::test(ListCategories::class)
            ->call('expandAllCategories')
            ->callTableBulkAction('move', [$target], ['parent_id' => $first->id])
            ->assertNotified(__('admin.categories.moved', ['count' => 0]));

        $this->assertNull($target->fresh()->parent_id);
        $this->assertSame($target->id, $second->fresh()->parent_id);

        Livewire::test(ListCategories::class)
            ->call('expandAllCategories')
            ->callTableBulkAction('move', [$first, $second], ['parent_id' => CategoryResource::ROOT])
            ->assertNotified(__('admin.categories.moved', ['count' => 2]));

        $this->assertNull($first->fresh()->parent_id);
        $this->assertNull($second->fresh()->parent_id);

        Livewire::test(ListCategories::class)
            ->call('expandAllCategories')
            ->callTableBulkAction('move', [$first], ['parent_id' => null])
            ->assertHasTableBulkActionErrors(['parent_id' => 'required']);
    }

    public function test_plus_adds_a_subcategory_right_under_the_row_and_can_keep_going(): void
    {
        $parent = Product::query()->where('sku', 'ip16')->sole()->category;
        $lastPosition = (int) Category::query()->where('parent_id', $parent->id)->max('position');

        Livewire::test(ListCategories::class)
            ->call('expandAllCategories')
            ->callTableAction('addChild', $parent, ['title' => 'ქეისები'])
            ->assertHasNoTableActionErrors()
            ->assertNotified()
            ->callTableAction('addChild', $parent, ['title' => 'დამცავი მინები', 'is_active' => false], ['another' => true])
            ->assertHasNoTableActionErrors()
            ->assertSet('mountedActions.0.name', 'addChild')
            ->assertSet('mountedActions.0.data.title', null);

        $cases = Category::query()->whereHas('translations', fn ($query) => $query->where('title', 'ქეისები'))->sole();
        $glass = Category::query()->whereHas('translations', fn ($query) => $query->where('title', 'დამცავი მინები'))->sole();

        $this->assertSame($parent->id, $cases->parent_id);
        $this->assertSame($lastPosition + 1, $cases->position);
        $this->assertTrue($cases->is_active);
        $this->assertFalse($cases->translations()->where('locale', 'en')->exists());
        $this->assertSame('keisebi', $cases->translate('ka')->slug);

        $this->assertSame($parent->id, $glass->parent_id);
        $this->assertSame($lastPosition + 2, $glass->position);
        $this->assertFalse($glass->is_active);
        $this->assertSame('დამცავი მინები', $glass->translate('ka')->title);

        Livewire::test(ListCategories::class)
            ->call('expandAllCategories')
            ->callTableAction('addChild', $parent, ['title' => ''])
            ->assertHasTableActionErrors(['title' => 'required']);
    }

    public function test_dragging_reorders_only_among_siblings_and_never_moves_a_category_to_another_parent(): void
    {
        $parent = Category::query()->whereHas('children', null, '>=', 2)->whereNull('parent_id')->firstOrFail();
        [$first, $second] = $parent->children()->orderBy('position')->orderBy('id')->take(2)->get()->all();
        $roots = Category::query()->whereNull('parent_id')->orderBy('position')->orderBy('id')->pluck('id')->all();

        $order = [$second->id, ...array_reverse($roots), $first->id];

        Livewire::test(ListCategories::class)
            ->call('reorderTable', array_map('strval', $order));

        $this->assertSame($parent->id, $first->fresh()->parent_id);
        $this->assertSame($parent->id, $second->fresh()->parent_id);
        $this->assertLessThan($first->fresh()->position, $second->fresh()->position);
        $this->assertSame(
            array_reverse($roots),
            Category::query()->whereNull('parent_id')->orderBy('position')->orderBy('id')->pluck('id')->all(),
        );

        $page = Livewire::test(ListCategories::class)->call('expandAllCategories');
        $records = $page->instance()->getTableRecords()->pluck('id')->all();
        $this->assertSame(array_search($parent->id, $records) + 1, array_search($second->id, $records));

        $page->call('toggleTableReordering');
        $this->assertSame($records, $page->instance()->getTableRecords()->pluck('id')->all());
    }
}
