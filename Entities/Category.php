<?php

namespace Modules\Blog\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\Bocian\Support\Translatable;
use Modules\Core\Traits\NamespacedEntity;
use Modules\Tag\Contracts\TaggableInterface;
use Modules\Tag\Traits\TaggableTrait;

class Category extends Model implements TaggableInterface
{
    use Translatable, NamespacedEntity, TaggableTrait;

    public $translatedAttributes = ['name', 'slug', 'description'];
    protected $fillable = ['name', 'slug', 'description'];
    protected $table = 'blog__categories';

    // Categories share the posts' tag namespace: one set of tags can be put on both posts and categories
    protected static $entityNamespace = 'asgardcms/post';

    public function posts()
    {
        return $this->hasMany(Post::class);
    }
}
