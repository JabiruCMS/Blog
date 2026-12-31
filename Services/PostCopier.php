<?php

namespace Modules\Blog\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Blog\Entities\Post;
use Modules\Blog\Entities\Status;
use Modules\Blog\Events\PostWasCreated;
use Modules\Blog\Repositories\PostRepository;
use Modules\Bocian\Repositories\BlockRepository;

/**
 * Makes a draft copy of a post: its texts in every language, tags, media and content blocks
 */
class PostCopier
{
    public function __construct(
        private readonly PostRepository $posts,
        private readonly BlockRepository $blocks,
    ) {
    }

    public function copy(Post $post): Post
    {
        return DB::transaction(function () use ($post) {
            $attributes = Arr::except($post->getAttributes(), [$post->getKeyName(), 'created_at', 'updated_at']);
            $attributes['status'] = Status::DRAFT;

            /** @var Post $copy */
            $copy = $post->newInstance();
            $copy->fill($attributes);

            // Language by language, so that a text in a language the site no longer offers is copied too
            foreach ($post->translations as $translation) {
                $texts = Arr::except($translation->getAttributes(), ['id', 'post_id', 'locale']);
                $texts['title'] = trans('blog::post.copy title', ['title' => $translation->title], $translation->locale);
                $texts['slug'] = $this->freeSlug($post, $translation->slug . '-copy', $translation->locale);
                $copy->translateOrNew($translation->locale)->fill($texts);
            }
            $copy->save();

            $copy->tags()->attach($post->tags->modelKeys());
            $this->copyFiles($post, $copy);

            foreach ($this->blocks->loadBlocks(get_class($post), $post->id) as $block) {
                $blockCopy = $block->replicate();
                $blockCopy->entity_id = $copy->id;
                $blockCopy->save();

                $this->copyFiles($block, $blockCopy);
            }

            event(new PostWasCreated($copy, []));

            return $this->posts->find($copy->id);
        });
    }

    /**
     * Links the copy to the same files, in the same zones and order; the files themselves are not duplicated
     */
    private function copyFiles(Model $from, Model $to): void
    {
        foreach ($from->files()->withPivot('order')->get() as $file) {
            $to->files()->attach($file->id, [
                'imageable_type' => get_class($to),
                'zone' => $file->pivot->zone,
                'order' => $file->pivot->order,
            ]);
        }
    }

    private function freeSlug(Post $post, string $slug, string $locale): string
    {
        $candidate = $slug;
        for ($number = 2; $post->newQuery()->whereTranslation('slug', $candidate, $locale)->exists(); $number++) {
            $candidate = "{$slug}-{$number}";
        }

        return $candidate;
    }
}
