<?php

namespace Modules\Blog\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\Entities\Post;
use Modules\Blog\Repositories\PostRepository;
use Modules\Tag\Repositories\TagRepository;

/**
 * The older asgardcms/blog-module kept its own tags (blog__tags). This module uses the Tag module, so a site
 * that comes from the old one runs this once. It can be run again: what is already there is left alone.
 */
class ConvertOldTags extends Command
{
    protected $signature = 'blog:convert-tags';
    protected $description = 'Copy the tags of the older blog module (blog__tags) and their posts into the Tag module';

    public function __construct(
        private readonly PostRepository $posts,
        private readonly TagRepository $tags,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        foreach (['blog__tags', 'blog__tag_translations', 'blog__post_tag'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->info("No table {$table}: this site has no tags of the older blog module, nothing to convert.");

                return self::SUCCESS;
            }
        }

        [$created, $existing, $links] = DB::transaction(fn () => $this->convert());

        $this->info("Tags: {$created} created, {$existing} were already in the Tag module. Posts tagged: {$links}.");
        $this->line('The old tables blog__tags, blog__tag_translations and blog__post_tag are left as they are.');

        return self::SUCCESS;
    }

    /**
     * @return array{int, int, int} created tags, tags that existed, posts tagged
     */
    private function convert(): array
    {
        $namespace = Post::getEntityNamespace();
        $translations = DB::table('blog__tag_translations')->orderBy('id')->get()->groupBy('tag_id');
        $created = $existing = 0;
        $newIds = [];

        foreach (DB::table('blog__tags')->orderBy('id')->pluck('id') as $oldId) {
            $texts = $translations->get($oldId);
            if (!$texts) {
                $this->warn("Old tag #{$oldId} has no name in any language, skipped.");
                continue;
            }

            $tag = $this->tags->allForNamespace($namespace)->first(
                fn ($tag) => $tag->translations->pluck('slug')->intersect($texts->pluck('slug'))->isNotEmpty()
            );

            if ($tag) {
                $existing++;
            } else {
                // Language by language: filling a model with ['cs' => [...]] keeps only the languages the
                // translation package knows, and in the console that is not the site's list.
                $tag = $this->tags->create(['namespace' => $namespace]);
                foreach ($texts as $text) {
                    $tag->translateOrNew($text->locale)->fill(['name' => $text->name, 'slug' => $text->slug]);
                }
                $tag->save();
                $created++;
            }

            $newIds[$oldId] = $tag->id;
        }

        $links = 0;
        foreach (DB::table('blog__post_tag')->orderBy('post_id')->get()->groupBy('post_id') as $postId => $rows) {
            $post = $this->posts->find($postId);
            $tagIds = $rows->pluck('tag_id')->map(fn ($oldId) => $newIds[$oldId] ?? null)->filter()->unique()->all();
            if (!$post || !$tagIds) {
                continue;
            }

            $post->tags()->syncWithoutDetaching($tagIds);
            $links++;
        }

        return [$created, $existing, $links];
    }
}
