<?php

namespace Modules\Blog\Tests;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Blog\Entities\Category;
use Modules\Blog\Entities\Post;
use Modules\Blog\Entities\Status;
use Modules\Blog\Repositories\CategoryRepository;
use Modules\Blog\Repositories\PostRepository;
use Modules\Blog\Services\PostCopier;
use Modules\Bocian\Entities\Block;
use Modules\Media\Entities\File;
use Tests\TestCase;

/**
 * Post order, category description and the copy of a post.
 * Runs with the project's PHPUnit: php vendor/bin/phpunit Modules/Blog/Tests/OrderDescriptionCopyTest.php
 */
class OrderDescriptionCopyTest extends TestCase
{
    use DatabaseTransactions;

    private PostRepository $posts;
    private string $locale;

    protected function setUp(): void
    {
        parent::setUp();

        $this->posts = app(PostRepository::class);
        $this->locale = app()->getLocale();
    }

    public function test_in_a_category_unplaced_posts_come_first_by_date_and_the_others_in_their_order(): void
    {
        $category = $this->makeCategory('ordered');
        $this->makePost('newest without order', $category, ['post_date' => '2026-03-01']);
        $this->makePost('second', $category, ['post_date' => '2026-01-01', 'order' => 2]);
        $this->makePost('first', $category, ['post_date' => '2026-01-02', 'order' => 1]);
        $this->makePost('older without order', $category, ['post_date' => '2026-02-01', 'order' => '']);

        $titles = $this->posts->allTranslatedInByCategory($this->locale, $category->id)->pluck('title')->all();

        $this->assertSame(['newest without order', 'older without order', 'first', 'second'], $titles);
    }

    public function test_without_a_category_posts_stay_ordered_by_date(): void
    {
        $category = $this->makeCategory('by-date');
        $older = $this->makePost('older', $category, ['post_date' => '2026-01-01', 'order' => 1]);
        $newer = $this->makePost('newer', $category, ['post_date' => '2026-02-01', 'order' => 2]);

        $ids = $this->posts->allTranslatedInByCategory($this->locale)->pluck('id')
            ->intersect([$older->id, $newer->id])->values()->all();

        $this->assertSame([$newer->id, $older->id], $ids);
    }

    public function test_dragging_gives_every_post_of_the_list_a_place_and_moves_a_post_between_categories(): void
    {
        $from = $this->makeCategory('drag-from');
        $to = $this->makeCategory('drag-to');
        $a = $this->makePost('a', $to, ['post_date' => '2026-01-01']);
        $b = $this->makePost('b', $to, ['post_date' => '2026-01-02']);
        $moved = $this->makePost('moved', $from, ['post_date' => '2026-01-03']);
        $updatedAt = $moved->fresh()->updated_at;

        $this->posts->saveOrder($to->id, [$a->id, $moved->id, $b->id]);

        $this->assertSame(['a', 'moved', 'b'], $this->posts->allTranslatedInByCategory($this->locale, $to->id)->pluck('title')->all());
        $this->assertSame($to->id, $moved->fresh()->category_id);
        $this->assertEquals($updatedAt, $moved->fresh()->updated_at, 'A new place in the list is not an edit of the post');
        $this->assertSame([], $this->posts->allTranslatedInByCategory($this->locale, $from->id)->all());

        // a post made afterwards has no place yet and shows on top
        $this->makePost('new', $to, ['post_date' => '2025-01-01']);
        $this->assertSame(['new', 'a', 'moved', 'b'], $this->posts->allTranslatedInByCategory($this->locale, $to->id)->pluck('title')->all());

        // out of any category
        $this->posts->saveOrder(null, [$moved->id]);
        $this->assertNull($moved->fresh()->category_id);
        $this->assertTrue($this->posts->allGroupedByCategory()->get(0)->contains('id', $moved->id));
    }

    public function test_back_to_date_order_forgets_the_places_of_one_category_only(): void
    {
        $category = $this->makeCategory('reset');
        $other = $this->makeCategory('reset-other');
        $old = $this->makePost('old', $category, ['post_date' => '2026-01-01', 'order' => 1]);
        $new = $this->makePost('new', $category, ['post_date' => '2026-02-01', 'order' => 2]);
        $kept = $this->makePost('kept', $other, ['order' => 4]);

        $this->posts->resetOrder($category->id);

        $this->assertSame(['new', 'old'], $this->posts->allTranslatedInByCategory($this->locale, $category->id)->pluck('title')->all());
        $this->assertSame([0, 0, 4], [$old->fresh()->order, $new->fresh()->order, $kept->fresh()->order]);
    }

    public function test_category_keeps_its_description(): void
    {
        $category = $this->makeCategory('described', 'What this category is about');

        $this->assertSame('What this category is about', Category::query()->find($category->id)->description);
    }

    public function test_copy_is_a_draft_with_the_texts_tags_media_and_blocks_of_the_post(): void
    {
        $post = $this->makePost('Original', $this->makeCategory('copied'), ['order' => 3, 'tags' => ['alpha', 'beta']]);
        // a second language, also when the site does not offer it
        $other = $this->locale === 'cs' ? 'en' : 'cs';
        $post = $this->posts->find($post->id); // a fresh instance: Core's Translatable cannot save the same one twice
        $post->translateOrNew($other)->fill(['title' => 'Other', 'slug' => 'other-language']);
        $post->save();
        $thumbnail = $this->makeFile('thumbnail.jpg');
        $social = $this->makeFile('social.jpg');
        $post->files()->attach($thumbnail->id, ['imageable_type' => Post::class, 'zone' => 'thumbnail', 'order' => null]);
        $post->files()->attach($social->id, ['imageable_type' => Post::class, 'zone' => 'social', 'order' => null]);
        $block = Block::query()->create([
            'zone' => 'main', 'order' => 1, 'is_active' => true, 'type' => 'text', 'width' => '12', 'lang' => $this->locale,
            'entity' => Post::class, 'entity_id' => $post->id, 'design' => '', 'content' => ['text' => 'Block text'],
        ]);
        $block->files()->attach($thumbnail->id, ['imageable_type' => Block::class, 'zone' => 'image', 'order' => 1]);

        $copy = app(PostCopier::class)->copy($this->posts->find($post->id));

        $this->assertNotSame($post->id, $copy->id);
        $this->assertSame(Status::DRAFT, $copy->status);
        $this->assertSame(trans('blog::post.copy title', ['title' => 'Original']), $copy->title);
        $this->assertSame('original-copy', $copy->slug);
        $this->assertSame(trans('blog::post.copy title', ['title' => 'Other'], $other), $copy->translate($other)->title);
        $this->assertSame('other-language-copy', $copy->translate($other)->slug);
        $this->assertSame('<p>Original</p>', $copy->translate($this->locale)->content);
        $this->assertSame(3, $copy->order);
        $this->assertSame($post->category_id, $copy->category_id);
        $this->assertEqualsCanonicalizing(['alpha', 'beta'], $copy->tags->pluck('slug')->all());
        $this->assertSame($thumbnail->id, $copy->filesByZone('thumbnail')->first()->id);
        $this->assertSame($social->id, $copy->filesByZone('social')->first()->id);

        $copiedBlocks = Block::query()->where('entity', Post::class)->where('entity_id', $copy->id)->get();
        $this->assertCount(1, $copiedBlocks);
        $this->assertNotSame($block->id, $copiedBlocks[0]->id);
        $this->assertEquals($block->fresh()->content, $copiedBlocks[0]->content);
        $this->assertSame($thumbnail->id, $copiedBlocks[0]->filesByZone('image')->first()->id);

        // the original is untouched
        $original = $this->posts->find($post->id);
        $this->assertSame(Status::PUBLISHED, $original->status);
        $this->assertSame('Original', $original->title);
        $this->assertSame(1, Block::query()->where('entity', Post::class)->where('entity_id', $post->id)->count());

        // a second copy gets a slug of its own
        $this->assertSame('original-copy-2', app(PostCopier::class)->copy($original)->slug);
    }

    private function makeCategory(string $slug, ?string $description = null): Category
    {
        return app(CategoryRepository::class)->create([
            $this->locale => ['name' => $slug, 'slug' => "test-{$slug}", 'description' => $description],
        ]);
    }

    private function makePost(string $title, Category $category, array $attributes = []): Post
    {
        return $this->posts->create($attributes + [
            'category_id' => $category->id,
            'status' => Status::PUBLISHED,
            $this->locale => ['title' => $title, 'slug' => str($title)->slug()->value(), 'content' => "<p>{$title}</p>"],
        ]);
    }

    private function makeFile(string $name): File
    {
        $file = new File();
        $file->forceFill(['filename' => $name, 'path' => "/assets/media/{$name}", 'extension' => 'jpg', 'mimetype' => 'image/jpeg', 'filesize' => 1, 'folder_id' => 0])->save();

        return $file;
    }
}
