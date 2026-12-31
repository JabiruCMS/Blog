<?php

namespace Modules\Blog\Entities;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laracasts\Presenter\PresentableTrait;
use Modules\Blog\Presenters\PostPresenter;
use Modules\Bocian\Support\MediaHelper;
use Modules\Bocian\Support\Translatable;
use Modules\Core\Traits\NamespacedEntity;
use Modules\Media\Entities\File;
use Modules\Media\Support\Traits\MediaRelation;
use Modules\Tag\Contracts\TaggableInterface;
use Modules\Tag\Traits\TaggableTrait;

/**
 * @property int $id
 * @property int $category_id
 * @property int $status
 * @property string $title
 * @property string $slug
 * @property string $content
 * @property Carbon $post_date
 * @property int $order position among the posts of its category; 0 = not set
 * @property string $meta_title
 * @property string $meta_description
 * @property string $meta_keywords
 * @property string $og_title
 * @property string $og_description
 * @property Category $category
 * @property File|string $thumbnail
 */
class Post extends Model implements TaggableInterface
{
    use Translatable, MediaRelation, MediaHelper, PresentableTrait, NamespacedEntity, TaggableTrait;

    public $translatedAttributes = ['title', 'intro', 'slug', 'content', 'meta_title', 'meta_description', 'meta_keywords', 'og_title', 'og_description',];
    protected $fillable = ['id', 'category_id', 'status', 'order', 'title', 'intro', 'slug', 'content', 'post_date', 'meta_title', 'meta_description', 'meta_keywords', 'og_title', 'og_description',];

    protected $table = 'blog__posts';
    protected $presenter = PostPresenter::class;
    protected $casts = [
        'status' => 'int',
        'order' => 'int',
        'post_date' => 'datetime',
    ];
    protected static $entityNamespace = 'asgardcms/post';

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the thumbnail image for the current blog post
     * @return File|string
     */
    public function getThumbnailAttribute()
    {
        $thumbnail = $this->files()->where('zone', 'thumbnail')->first();

        if ($thumbnail === null) {
            return '';
        }

        return $thumbnail;
    }

    /**
     * An empty field of the form means "not set"
     */
    public function setOrderAttribute($value): void
    {
        $this->attributes['order'] = max(0, (int) $value);
    }

    /**
     * Posts with an order first, by that order; the others after them, newest first
     */
    public function scopeOrdered(Builder $query): Builder
    {
        $order = $query->getQuery()->getGrammar()->wrap($this->qualifyColumn('order'));

        return $query
            ->orderByRaw("CASE WHEN {$order} = 0 THEN 1 ELSE 0 END")
            ->orderBy($this->qualifyColumn('order'))
            ->orderBy($this->qualifyColumn('post_date'), 'DESC')
            ->orderBy($this->qualifyColumn('id'), 'DESC');
    }

    /**
     * Check if the post is in draft
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->whereStatus(Status::DRAFT);
    }

    /**
     * Check if the post is pending review
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereStatus(Status::PENDING);
    }

    /**
     * Check if the post is published
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereStatus(Status::PUBLISHED);
    }

    /**
     * Check if the post is unpublish
     */
    public function scopeUnpublished(Builder $query): Builder
    {
        return $query->whereStatus(Status::UNPUBLISHED);
    }

    /**
     * @param $method
     * @param $parameters
     * @return mixed
     */
    public function __call($method, $parameters)
    {
        #i: Convert array to dot notation
        $config = implode('.', ['asgard.blog.config.post.relations', $method]);

        #i: Relation method resolver
        if (config()->has($config)) {
            $function = config()->get($config);

            return $function($this);
        }

        #i: No relation found, return the call to parent (Eloquent) to handle it.
        return parent::__call($method, $parameters);
    }
}
