<?php

use Illuminate\Database\Migrations\Migration;
use Modules\Blog\Services\OldTagConverter;

return new class extends Migration
{
    /**
     * A site that used the older asgardcms/blog-module has its tags in blog__tags; they move to the Tag module here,
     * so that a deploy needs no command of its own. Everywhere else there is nothing to do.
     */
    public function up(): void
    {
        $converter = app(OldTagConverter::class);

        if ($converter->hasOldTags()) {
            $converter->convert();
        }
    }

    public function down(): void
    {
        // the old tables were never touched; the copied tags stay in the Tag module
    }
};
