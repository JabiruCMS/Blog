<?php

namespace Modules\Blog\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Blog\Entities\Post;
use Modules\Blog\Entities\Status;
use Modules\Blog\Repositories\PostRepository;
use Modules\Tag\Entities\Tag;
use Tests\TestCase;

/**
 * blog:convert-tags, for a site that comes from the older asgardcms/blog-module.
 * Creating tables ends a transaction in MySQL, so this test cleans up after itself instead of rolling back.
 * Runs with the project's PHPUnit: php vendor/bin/phpunit Modules/Blog/Tests/ConvertOldTagsTest.php
 */
class ConvertOldTagsTest extends TestCase
{
    private const TABLES = ['blog__post_tag', 'blog__tag_translations', 'blog__tags'];

    private PostRepository $posts;
    private string $locale;
    private array $createdTables = [];
    private array $postIds = [];
    private array $oldTagIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->posts = app(PostRepository::class);
        $this->locale = app()->getLocale();
        $this->createOldTables();
    }

    protected function tearDown(): void
    {
        // the links first and straight in the table: the Tag module removes a post's tags by their slug in the
        // current language, which a tag from another language does not have
        DB::table('tag__tagged')->whereIn('taggable_id', $this->postIds)->where('taggable_type', Post::class)->delete();
        foreach ($this->postIds as $id) {
            if ($post = $this->posts->find($id)) {
                $this->posts->destroy($post);
            }
        }
        Tag::query()->where('namespace', Post::getEntityNamespace())
            ->whereHas('translations', fn ($query) => $query->where('slug', 'like', 'old-tag-test-%'))
            ->get()->each->delete();
        if (Schema::hasTable('blog__post_tag')) {
            DB::table('blog__post_tag')->whereIn('tag_id', $this->oldTagIds)->delete();
            DB::table('blog__tag_translations')->whereIn('tag_id', $this->oldTagIds)->delete();
            DB::table('blog__tags')->whereIn('id', $this->oldTagIds)->delete();
        }
        foreach ($this->createdTables as $table) {
            Schema::drop($table);
        }

        parent::tearDown();
    }

    public function test_old_tags_and_their_posts_move_to_the_tag_module_once(): void
    {
        $first = $this->makePost('Tagged twice');
        $second = $this->makePost('Tagged once');
        $red = $this->oldTag(['en' => ['Red', 'old-tag-test-red'], 'cs' => ['Červená', 'old-tag-test-cervena']]);
        $blue = $this->oldTag(['en' => ['Blue', 'old-tag-test-blue']]);
        $this->oldTag([]); // a tag without a name in any language is skipped
        DB::table('blog__post_tag')->insert([
            ['post_id' => $first->id, 'tag_id' => $red],
            ['post_id' => $first->id, 'tag_id' => $blue],
            ['post_id' => $second->id, 'tag_id' => $red],
        ]);

        $this->artisan('blog:convert-tags')->assertSuccessful();
        $this->artisan('blog:convert-tags')->assertSuccessful(); // a second run adds nothing

        $tags = Tag::query()->where('namespace', Post::getEntityNamespace())
            ->whereHas('translations', fn ($query) => $query->where('slug', 'like', 'old-tag-test-%'))->get();
        $this->assertCount(2, $tags);
        $redTag = $tags->first(fn (Tag $tag) => $tag->translate('en')->slug === 'old-tag-test-red');
        $this->assertSame('Červená', $redTag->translate('cs')->name);

        $this->assertEqualsCanonicalizing(
            ['old-tag-test-red', 'old-tag-test-blue'],
            $this->posts->find($first->id)->tags->map(fn (Tag $tag) => $tag->translate('en')->slug)->all()
        );
        $this->assertSame([$redTag->id], $this->posts->find($second->id)->tags->modelKeys());
        $this->assertSame(3, DB::table('tag__tagged')->whereIn('taggable_id', $this->postIds)->where('taggable_type', Post::class)->count());
    }

    public function test_the_migration_converts_them_without_a_command(): void
    {
        $post = $this->makePost('Tagged by the migration');
        $green = $this->oldTag(['cs' => ['Zelená', 'old-tag-test-zelena']]);
        DB::table('blog__post_tag')->insert(['post_id' => $post->id, 'tag_id' => $green]);

        $migration = require base_path('Modules/Blog/Database/Migrations/2026_12_30_000200_convert_tags_of_the_older_blog_module.php');
        $migration->up();

        $tags = $this->posts->find($post->id)->tags;
        $this->assertCount(1, $tags);
        $this->assertSame('Zelená', $tags->first()->translate('cs')->name);
    }

    private function makePost(string $title): Post
    {
        $post = $this->posts->create([
            'status' => Status::PUBLISHED,
            $this->locale => ['title' => $title, 'slug' => 'old-tag-test-' . str($title)->slug()->value()],
        ]);
        $this->postIds[] = $post->id;

        return $post;
    }

    /**
     * @param array<string, array{string, string}> $translations locale => [name, slug]
     */
    private function oldTag(array $translations): int
    {
        $id = DB::table('blog__tags')->insertGetId(['created_at' => now(), 'updated_at' => now()]);
        foreach ($translations as $locale => [$name, $slug]) {
            DB::table('blog__tag_translations')->insert(['tag_id' => $id, 'locale' => $locale, 'name' => $name, 'slug' => $slug]);
        }

        return $this->oldTagIds[] = $id;
    }

    /**
     * The older module's three tables, as its migrations made them; a site that has them keeps its own
     */
    private function createOldTables(): void
    {
        if (!Schema::hasTable('blog__tags')) {
            Schema::create('blog__tags', function (Blueprint $table) {
                $table->increments('id');
                $table->timestamps();
            });
            $this->createdTables[] = 'blog__tags';
        }
        if (!Schema::hasTable('blog__tag_translations')) {
            Schema::create('blog__tag_translations', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->string('slug');
                $table->integer('tag_id')->unsigned();
                $table->string('locale')->index();
            });
            array_unshift($this->createdTables, 'blog__tag_translations');
        }
        if (!Schema::hasTable('blog__post_tag')) {
            Schema::create('blog__post_tag', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('tag_id');
                $table->integer('post_id');
            });
            array_unshift($this->createdTables, 'blog__post_tag');
        }
    }
}
