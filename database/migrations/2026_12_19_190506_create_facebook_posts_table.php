<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('facebook_posts')) {
            return;
        }

        Schema::create('facebook_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('last_posted_at')->nullable();
            $table->unsignedInteger('posts_count')->default(0);
            $table->string('last_post_id')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->index(['last_posted_at', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_posts');
    }
};
