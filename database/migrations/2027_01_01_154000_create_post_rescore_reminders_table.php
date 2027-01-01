<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_rescore_reminders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('root_post_id');
            $table->string('frequency', 20)->default('biweekly');
            $table->unsignedTinyInteger('growth_start_month')->default(4);
            $table->unsignedTinyInteger('growth_end_month')->default(8);
            $table->unsignedTinyInteger('hard_antler_month')->default(9);
            $table->unsignedTinyInteger('hard_antler_day')->default(15);
            $table->boolean('is_active')->default(true);
            $table->timestamp('next_fire_at')->nullable();
            $table->string('next_kind', 20)->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_sent_kind', 20)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'root_post_id']);
            $table->index(['is_active', 'next_fire_at']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->foreign('root_post_id')->references('id')->on('posts')->onDelete('cascade');
        });

        DB::statement("ALTER TABLE notifications MODIFY COLUMN type ENUM(
            'like',
            'comment',
            'reply',
            'follow',
            'high_score',
            'first_score_reminder',
            'paywall_reminder',
            'feature_reminder',
            'rescore_reminder'
        ) NOT NULL");
    }

    public function down(): void
    {
        Schema::dropIfExists('post_rescore_reminders');

        DB::statement("ALTER TABLE notifications MODIFY COLUMN type ENUM(
            'like',
            'comment',
            'reply',
            'follow',
            'high_score',
            'first_score_reminder',
            'paywall_reminder',
            'feature_reminder'
        ) NOT NULL");
    }
};
