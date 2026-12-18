<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->string('content_format')->default('markdown');
            $table->string('slug')->nullable()->unique();
            $table->string('seo_title')->nullable();
            $table->string('meta_description', 300)->nullable();
            $table->json('tags')->nullable();
            $table->timestamp('scheduled_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $table) => $table->dropColumn(['content_format', 'slug', 'seo_title', 'meta_description', 'tags', 'scheduled_at']));
    }
};
