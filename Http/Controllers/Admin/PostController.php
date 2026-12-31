<?php

namespace Modules\Blog\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\Blog\Entities\Post;
use Modules\Blog\Entities\Status;
use Modules\Blog\Http\Requests\CreatePostRequest;
use Modules\Blog\Http\Requests\SavePostOrderRequest;
use Modules\Blog\Http\Requests\UpdatePostRequest;
use Modules\Blog\Repositories\CategoryRepository;
use Modules\Blog\Repositories\PostRepository;
use Modules\Blog\Services\PostCopier;
use Modules\Core\Http\Controllers\Admin\AdminBaseController;
use Modules\Media\Repositories\FileRepository;

class PostController extends AdminBaseController
{
    public function __construct(
        private readonly PostRepository $post,
        private readonly CategoryRepository $category,
        private readonly FileRepository $file,
        private readonly Status $status,
        private readonly PostCopier $postCopier,
    ) {
        parent::__construct();
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\View\View
     */
    public function index()
    {
        $posts = $this->post->all();

        return view('blog::admin.posts.index', compact('posts'));
    }

    /**
     * The page where posts are put in order by dragging: a list for each category and one for posts without
     */
    public function order()
    {
        $posts = $this->post->allGroupedByCategory();
        $lists = $this->category->all()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($category) => ['id' => $category->id, 'name' => $category->name, 'posts' => $posts->get($category->id, collect())])
            ->push(['id' => null, 'name' => trans('blog::post.order.without category'), 'posts' => $posts->get(0, collect())])
            ->values();

        return view('blog::admin.posts.order', compact('lists'));
    }

    public function saveOrder(SavePostOrderRequest $request): JsonResponse
    {
        foreach ($request->validated('lists') as $list) {
            $this->post->saveOrder($list['category'] ? (int) $list['category'] : null, $list['posts']);
        }

        return response()->json(['message' => trans('blog::messages.order saved')]);
    }

    public function resetOrder(Request $request): RedirectResponse
    {
        $this->post->resetOrder((int) $request->input('category') ?: null);

        return redirect()->route('admin.blog.post.order')
            ->withSuccess(trans('blog::messages.order reset'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\View\View
     */
    public function create()
    {
        $categories = $this->category->allTranslatedIn(app()->getLocale());
        $statuses = $this->status->lists();
        $this->assetPipeline->requireJs('ckeditor.js');

        return view('blog::admin.posts.create', compact('categories', 'statuses'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param CreatePostRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function store(CreatePostRequest $request)
    {
        $this->post->create($request->all());

        return redirect()->route('admin.blog.post.index')
            ->withSuccess(trans('blog::messages.post created'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param Post $post
     * @return \Illuminate\View\View
     */
    public function edit(Post $post)
    {
        $thumbnail = $this->file->findFileByZoneForEntity('thumbnail', $post);
        $galleryFiles = $this->file->findMultipleFilesByZoneForEntity('gallery', $post);
        $categories = $this->category->allTranslatedIn(app()->getLocale());
        $statuses = $this->status->lists();
        $this->assetPipeline->requireJs('ckeditor.js');

        return view('blog::admin.posts.edit', compact('post', 'categories', 'thumbnail', 'statuses', 'galleryFiles'));
    }

    /**
     * Make a draft copy of the post and open it
     */
    public function copy(Post $post): RedirectResponse
    {
        $copy = $this->postCopier->copy($post);

        return redirect()->route('admin.blog.post.edit', [$copy->id])
            ->withSuccess(trans('blog::messages.post copied'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param Post $post
     * @param UpdatePostRequest $request
     * @return \Illuminate\Http\RedirectResponse
     */
    public function update(Post $post, UpdatePostRequest $request)
    {
        $this->post->update($post, $request->all());

        return redirect()->route('admin.blog.post.index')
            ->withSuccess(trans('blog::messages.post updated'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  Post $post
     * @return \Illuminate\Http\RedirectResponse
     */
    public function destroy(Post $post)
    {
        $post->tags()->detach();

        $this->post->destroy($post);

        return redirect()->route('admin.blog.post.index')
            ->withSuccess(trans('blog::messages.post deleted'));
    }
}
