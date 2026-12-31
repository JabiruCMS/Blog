<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // a site that used the older asgardcms/blog-module has the column already
        if (Schema::hasColumn('blog__posts', 'order')) {
            return;
        }

        Schema::table('blog__posts', function (Blueprint $table) {
            $table->unsignedInteger('order')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('blog__posts', function (Blueprint $table) {
            $table->dropColumn('order');
        });
    }
};
