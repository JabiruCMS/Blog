<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // a site that used the older asgardcms/blog-module has the column already
        if (Schema::hasColumn('blog__category_translations', 'description')) {
            return;
        }

        Schema::table('blog__category_translations', function (Blueprint $table) {
            $table->text('description')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('blog__category_translations', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
