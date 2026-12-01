<?php

namespace App\Http\Controllers\Setup;

use App\Http\Controllers\Controller;
use App\Http\Requests\Setup\StoreCategoryRequest;
use App\Http\Requests\Setup\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('manageSetup', Room::class);

        return Inertia::render('setup/categories', [
            'categories' => Category::query()->withCount('rooms')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $category = Category::create($request->validated());

        return $this->backWithSuccess("Category {$category->name} added.");
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return $this->backWithSuccess("Category {$category->name} updated.");
    }

    public function destroy(Category $category): RedirectResponse
    {
        Gate::authorize('manageSetup', Room::class);

        if ($category->rooms()->exists()) {
            return back()->withErrors(['name' => "{$category->name} still has rooms; move or remove them first."]);
        }

        $category->delete();

        return $this->backWithSuccess("Category {$category->name} deleted.");
    }
}
