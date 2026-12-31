<?php

namespace Modules\Blog\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\Entities\Post;
use Modules\Blog\Repositories\PostRepository;
use Modules\Tag\Repositories\TagRepository;

/**
 * The older asgardcms/blog-module kept its own tags (blog__tags). This module uses the Tag module, so a site that
 * comes from the old one has them copied over: by a migration, and by `blog:convert-tags` when asked again.
 * What is already in the Tag module is left alone, and the old tables stay as they are.
 */
class OldTagConverter
{
    private const TABLES = ['blog__tags', 'blog__tag_translations', 'blog__post_tag'];

    public function __construct(
        private readonly PostRepository $posts,
        private readonly TagRepository $tags,
    ) {
    }

    /**
     * Whether this site has the tables of the older module at all
     */
    public function hasOldTags(): bool
    {
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{created: int, existing: int, posts: int, skipped: int[]} tags made, tags that were there,
     *                                              posts tagged, old tags without a name in any language
     */
    public function convert(): array
    {
        return DB::transaction(function () {
            $namespace = Post::getEntityNamespace();
            $translations = DB::table('blog__tag_translations')->orderBy('id')->get()->groupBy('tag_id');
            $result = ['created' => 0, 'existing' => 0, 'posts' => 0, 'skipped' => []];
            $newIds = [];

            foreach (DB::table('blog__tags')->orderBy('id')->pluck('id') as $oldId) {
                $texts = $translations->get($oldId);
                if (!$texts) {
                    $result['skipped'][] = $oldId;
                    continue;
                }

                $tag = $this->tags->allForNamespace($namespace)->first(
                    fn ($tag) => $tag->translations->pluck('slug')->intersect($texts->pluck('slug'))->isNotEmpty()
                );

                if ($tag) {
                    $result['existing']++;
                } else {
                    // Language by language: filling a model with ['cs' => [...]] keeps only the languages the
                    // translation package knows, and in the console that is not the site's list.
                    $tag = $this->tags->create(['namespace' => $namespace]);
                    foreach ($texts as $text) {
                        $tag->translateOrNew($text->locale)->fill(['name' => $text->name, 'slug' => $text->slug]);
                    }
                    $tag->save();
                    $result['created']++;
                }

                $newIds[$oldId] = $tag->id;
            }

            foreach (DB::table('blog__post_tag')->orderBy('post_id')->get()->groupBy('post_id') as $postId => $rows) {
                $post = $this->posts->find($postId);
                $tagIds = $rows->pluck('tag_id')->map(fn ($oldId) => $newIds[$oldId] ?? null)->filter()->unique()->all();
                if (!$post || !$tagIds) {
                    continue;
                }

                $post->tags()->syncWithoutDetaching($tagIds);
                $result['posts']++;
            }

            return $result;
        });
    }
}
