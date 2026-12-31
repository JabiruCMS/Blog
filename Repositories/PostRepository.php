<?php

namespace Modules\Blog\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Modules\Blog\Entities\Post;
use Modules\Blog\Entities\Status;
use Modules\Blog\Events\PostIsCreating;
use Modules\Blog\Events\PostIsUpdating;
use Modules\Blog\Events\PostWasCreated;
use Modules\Blog\Events\PostWasDeleted;
use Modules\Blog\Events\PostWasUpdated;
use Modules\Bocian\Support\EloquentRepositoryHelper;
use Modules\Core\Repositories\Eloquent\EloquentBaseRepository;

class PostRepository extends EloquentBaseRepository
{
    use EloquentRepositoryHelper;

    public function __construct(Post $model)
    {
        parent::__construct($model);
    }

    /**
     * @param  int    $id
     * @return object
     */
    public function find($id)
    {
        return $this->model->with('translations', 'tags')->find($id);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function all()
    {
        return $this->model->with('translations', 'tags')
            ->orderBy('post_date', 'DESC')
            ->get();
    }

    /**
     * Update a resource
     * @param $post
     * @param  array $data
     * @return mixed
     */
    public function update($post, $data)
    {
        event($event = new PostIsUpdating($post, $data));
        $post->update($event->getAttributes());

        $post->setTags(Arr::get($data, 'tags'));

        event(new PostWasUpdated($post, $data));

        return $post;
    }

    /**
     * Create a blog post
     * @param  array $data
     * @return Post
     */
    public function create($data)
    {
        try {
            event($event = new PostIsCreating($data));
            \DB::beginTransaction();

            $post = $this->model->create($event->getAttributes());
            $post->setTags(Arr::get($data, 'tags'));

            event(new PostWasCreated($post, $data));
            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollBack();
            throw $e;
        }

        return $post;
    }

    public function destroy($model)
    {
        $model->untag();

        event(new PostWasDeleted($model->id, get_class($model)));

        return $model->delete();
    }

    /**
     * Return all resources in the given language
     *
     * @param  string                                   $lang
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function allTranslatedIn($lang)
    {
        return $this->model->whereHas('translations', function (Builder $q) use ($lang) {
            $q->where('locale', "$lang");
            $q->where('title', '!=', '');
        })
            ->with('translations')
            ->with('tags')
            ->with('tags.translations')
            ->whereStatus(Status::PUBLISHED)
            ->orderBy('post_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->get();
    }

    /**
     * Return all resources in the given language and category
     *
     * @return \Illuminate\Database\Eloquent\Collection<Post>
     */
    public function allTranslatedInByCategory($lang, ?int $categoryId = null): Collection
    {
        return $this->model
            ->whereHas('translations', function (Builder $q) use ($lang) {
                $q->where('locale', "$lang");
                $q->where('title', '!=', '');
            })
            ->when($categoryId, function (Builder $query) use ($categoryId) {
                $query->where('category_id', '=', $categoryId);
            })
            ->with('translations')
            ->with('tags')
            ->with('tags.translations')
            ->whereStatus(Status::PUBLISHED)
            // inside a category: posts nobody placed yet (newest on top), then the others in their order
            ->when($categoryId, fn (Builder $query) => $query->ordered())
            ->orderBy('post_date', 'DESC')
            ->orderBy('id', 'DESC')
            ->get();
    }

    /**
     * Every post, whatever its status, grouped by category id (0 = without category) and in the order a
     * category shows them: for the page where posts are ordered by dragging
     *
     * @return Collection<int, \Illuminate\Database\Eloquent\Collection<int, Post>>
     */
    public function allGroupedByCategory(): Collection
    {
        return $this->model->with('translations')->ordered()->get()
            ->groupBy(fn (Post $post) => (int) $post->category_id);
    }

    /**
     * Put the posts of a category into the given order, first to last. A post that came from another
     * category moves to this one; null is "without category".
     *
     * @param int[] $postIds
     */
    public function saveOrder(?int $categoryId, array $postIds): void
    {
        \DB::transaction(function () use ($categoryId, $postIds) {
            foreach (array_values($postIds) as $position => $postId) {
                // not through the model: a new place in the list is not an edit, the post keeps its update time
                $this->model->newQuery()->whereKey($postId)->toBase()
                    ->update(['category_id' => $categoryId, 'order' => $position + 1]);
            }
        });
    }

    /**
     * Forget the order of a category's posts: they are listed by date again
     */
    public function resetOrder(?int $categoryId): void
    {
        $this->model->newQuery()
            ->when(
                $categoryId,
                fn (Builder $query) => $query->where('category_id', $categoryId),
                fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('category_id')->orWhere('category_id', 0)),
            )
            ->toBase()
            ->update(['order' => 0]);
    }

    /**
     * Return the latest x blog posts
     * @param int $amount
     * @return Collection
     */
    public function latest($amount = 5)
    {
        return $this->model
            ->whereStatus(Status::PUBLISHED)
            ->orderBy('post_date', 'desc')
            ->with([
                'translations',
                'category',
                'category.translations',
                'files',
            ])
            ->take($amount)
            ->get();
    }

    /**
     * Get the previous post of the given post
     * @param object $post
     * @return object
     */
    public function getPreviousOf($post)
    {
        return $this->model->where('post_date', '<', $post->created_at)
            ->whereStatus(Status::PUBLISHED)->orderBy('post_date', 'desc')->first();
    }

    /**
     * Get the next post of the given post
     * @param object $post
     * @return object
     */
    public function getNextOf($post)
    {
        return $this->model->where('post_date', '>', $post->created_at)
            ->whereStatus(Status::PUBLISHED)->first();
    }

    /**
     * Find a resource by the given slug
     *
     * @param  string $slug
     * @return object
     */
    public function findBySlug($slug)
    {
        return $this->model->whereHas('translations', function (Builder $q) use ($slug) {
            $q->where('slug', "$slug");
        })->with('translations')->whereStatus(Status::PUBLISHED)->firstOrFail();
    }

    /**
     * Returns random published and translated articles in given language
     */
    public function getRandomArticles(int $count = 3, $locale = null): Collection
    {
        $articles = $this->allTranslatedIn($locale ?? locale());

        return $articles->random(
            min($count, $articles->count())
        );
    }
}
