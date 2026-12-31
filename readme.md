# Blog module

updated AsgardCMS Blog module, with support for new Laravel, more data for posts and various fixes

## Posts

Besides its texts in each language, a post has:

* **Order in category** (`order`). Editors set it by dragging on the page "Order of posts" (Blog in the menu),
  which has a list for each category and one for posts without a category; dragging a post into another list moves
  it to that category. The number is also a field in the post form. A post nobody has placed yet (0) comes first in
  its category, newest on top; the placed ones follow in their order.
  `PostRepository::allTranslatedInByCategory($lang, $categoryId)` returns them that way, `Post::ordered()` is the query
  scope behind it, and "Back to date order" on that page forgets the places of one category.
* **Media zones**: `thumbnail`, `gallery` and `social` (the image for social networks, beside `og_title` and
  `og_description`). In a theme: `$post->filesByZone('social')->first()`.
* **Tags** from the Tag module.
* **Copy** in the list of posts: a draft with the post's texts in every language, its tags, media and content blocks.

A category has a name, a slug and a **description** in each language.

## Coming from asgardcms/blog-module

The older module shares this one's tables, class names and addresses, so posts, categories, media and content blocks
stay where they are. To switch a site:

1. Require `jabirucms/blog-module` instead of `asgardcms/blog-module`.
2. `php artisan module:migrate Blog`. The migrations skip the columns the old module already made (`order`, the
   category `description`) and drop the per-post `locale` column, which this module does not use: a post is
   translated, it does not belong to one language.
3. `php artisan blog:convert-tags`. The old module kept its own tags in `blog__tags`; this copies them, in every
   language, and their posts into the Tag module. It can be run again and leaves the old tables in place.
4. In the site's own code:
   * `Modules\Blog\Repositories\Eloquent\EloquentPostRepository` is gone: extend or inject
     `Modules\Blog\Repositories\PostRepository`.
   * `Modules\Blog\Entities\Tag` is gone: a post's tags are `Modules\Tag\Entities\Tag`.
   * `allTranslatedInByCategory()` takes the language first: `($lang, $categoryId)`.
   * `allInLanguages()`, `latestInLanguage()` and the language permissions of posts have no counterpart.

