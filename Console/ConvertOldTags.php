<?php

namespace Modules\Blog\Console;

use Illuminate\Console\Command;
use Modules\Blog\Services\OldTagConverter;

/**
 * Runs the conversion of the older blog module's tags again by hand; a migration runs it once by itself
 */
class ConvertOldTags extends Command
{
    protected $signature = 'blog:convert-tags';
    protected $description = 'Copy the tags of the older blog module (blog__tags) and their posts into the Tag module';

    public function __construct(
        private readonly OldTagConverter $converter,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (!$this->converter->hasOldTags()) {
            $this->info('This site has no tags of the older blog module, nothing to convert.');

            return self::SUCCESS;
        }

        $result = $this->converter->convert();

        foreach ($result['skipped'] as $oldId) {
            $this->warn("Old tag #{$oldId} has no name in any language, skipped.");
        }
        $this->info("Tags: {$result['created']} created, {$result['existing']} were already in the Tag module. Posts tagged: {$result['posts']}.");
        $this->line('The old tables blog__tags, blog__tag_translations and blog__post_tag are left as they are.');

        return self::SUCCESS;
    }
}
