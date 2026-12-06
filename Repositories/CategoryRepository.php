<?php

namespace Modules\Blog\Repositories;

use Illuminate\Support\Arr;
use Modules\Blog\Entities\Category;
use Modules\Bocian\Support\EloquentRepositoryHelper;
use Modules\Core\Repositories\Eloquent\EloquentBaseRepository;

class CategoryRepository extends EloquentBaseRepository
{
    public function __construct(Category $model)
    {
        parent::__construct($model);
    }

    use EloquentRepositoryHelper;

    public function create($data)
    {
        $category = parent::create($data);
        $category->setTags(Arr::get($data, 'tags'));

        return $category;
    }

    public function update($category, $data)
    {
        $category = parent::update($category, $data);
        $category->setTags(Arr::get($data, 'tags'));

        return $category;
    }

    public function destroy($category)
    {
        $category->tags()->detach();

        return parent::destroy($category);
    }
}
