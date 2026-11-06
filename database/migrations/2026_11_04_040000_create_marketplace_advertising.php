<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('marketplace_ad_creatives')) {
            Schema::create('marketplace_ad_creatives', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->uuid('public_id')->unique();
                $table->string('name', 120);
                $table->string('alt_text', 240);
                $table->text('destination_url')->nullable();
                $table->string('gif_path', 255)->nullable();
                $table->string('fallback_path', 255)->nullable();
                $table->unsignedInteger('gif_width')->nullable();
                $table->unsignedInteger('gif_height')->nullable();
                $table->unsignedInteger('gif_frames')->default(0);
                $table->unsignedBigInteger('gif_bytes')->default(0);
                $table->boolean('active')->default(false);
                $table->timestamps();
                $table->index('active', 'marketplace_ad_creatives_active_index');
            });
        }

        if (! Schema::hasTable('marketplace_ad_placements')) {
            Schema::create('marketplace_ad_placements', function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('placement_key', 64)->unique();
                $table->string('name', 120);
                $table->string('page_template', 160);
                $table->boolean('enabled')->default(false);
                $table->boolean('mobile_supported')->default(true);
                $table->boolean('desktop_supported')->default(true);
                $table->unsignedBigInteger('mobile_creative_id')->nullable();
                $table->unsignedBigInteger('desktop_creative_id')->nullable();
                $table->unsignedBigInteger('shared_creative_id')->nullable();
                $table->boolean('mobile_enabled')->default(true);
                $table->boolean('desktop_enabled')->default(true);
                $table->boolean('shared_enabled')->default(true);
                $table->boolean('mobile_shared_fallback')->default(false);
                $table->boolean('desktop_shared_fallback')->default(false);
                $table->boolean('use_global')->default(false);
                $table->unsignedSmallInteger('first_mobile_after')->default(4);
                $table->unsignedSmallInteger('first_desktop_after')->default(6);
                $table->unsignedSmallInteger('repeat_mobile_after')->default(18);
                $table->unsignedSmallInteger('repeat_desktop_after')->default(18);
                $table->timestamps();
                $table->foreign('mobile_creative_id', 'marketplace_ad_placements_mobile_fk')->references('id')->on('marketplace_ad_creatives')->nullOnDelete();
                $table->foreign('desktop_creative_id', 'marketplace_ad_placements_desktop_fk')->references('id')->on('marketplace_ad_creatives')->nullOnDelete();
                $table->foreign('shared_creative_id', 'marketplace_ad_placements_shared_fk')->references('id')->on('marketplace_ad_creatives')->nullOnDelete();
                $table->index('enabled', 'marketplace_ad_placements_enabled_index');
            });
        }

        if (! Schema::hasTable('marketplace_ad_settings')) {
            Schema::create('marketplace_ad_settings', function (Blueprint $table): void {
                $table->unsignedTinyInteger('id')->primary();
                $table->unsignedBigInteger('global_creative_id')->nullable();
                $table->boolean('global_enabled')->default(false);
                $table->timestamps();
                $table->foreign('global_creative_id', 'marketplace_ad_settings_global_fk')->references('id')->on('marketplace_ad_creatives')->nullOnDelete();
            });
        }

        if (Schema::hasTable('marketplace_ad_placements')) {
            $now = now();
            $placements = array_map(fn (array $placement): array => $placement + ['created_at' => $now, 'updated_at' => $now], $this->placements());
            DB::table('marketplace_ad_placements')->insertOrIgnore($placements);
        }

        if (Schema::hasTable('marketplace_ad_settings')) {
            DB::table('marketplace_ad_settings')->insertOrIgnore([
                'id' => 1,
                'global_enabled' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function placements(): array
    {
        return [
            ['placement_key' => 'homepage_feed', 'name' => 'Homepage question feed', 'page_template' => 'Public landing · after 2 mobile / 6 desktop questions', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 2, 'first_desktop_after' => 6, 'repeat_mobile_after' => 5, 'repeat_desktop_after' => 9],
            ['placement_key' => 'question_detail', 'name' => 'Question detail · main content', 'page_template' => 'Before question on mobile · below question on desktop', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 0, 'first_desktop_after' => 0, 'repeat_mobile_after' => 0, 'repeat_desktop_after' => 0],
            ['placement_key' => 'question_detail_sidebar', 'name' => 'Question detail · sidebar', 'page_template' => 'Public question · desktop rail', 'enabled' => false, 'mobile_supported' => false, 'desktop_supported' => true, 'first_mobile_after' => 0, 'first_desktop_after' => 1, 'repeat_mobile_after' => 0, 'repeat_desktop_after' => 0],
            ['placement_key' => 'question_answers', 'name' => 'Question detail · answer groups', 'page_template' => 'Public discussion · after 3 answers, then every 4', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 3, 'first_desktop_after' => 3, 'repeat_mobile_after' => 4, 'repeat_desktop_after' => 4],
            ['placement_key' => 'topic_feed', 'name' => 'Relevant topic feed', 'page_template' => 'Product-relevant public topic page', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 2, 'first_desktop_after' => 6, 'repeat_mobile_after' => 4, 'repeat_desktop_after' => 18],
            ['placement_key' => 'search_feed', 'name' => 'Relevant search results', 'page_template' => 'Product-relevant public search results', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 5, 'first_desktop_after' => 5, 'repeat_mobile_after' => 18, 'repeat_desktop_after' => 18],
            ['placement_key' => 'public_profile', 'name' => 'Public profile', 'page_template' => 'After the profile header, then between recent questions', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 0, 'first_desktop_after' => 0, 'repeat_mobile_after' => 4, 'repeat_desktop_after' => 4],
            ['placement_key' => 'guide_end', 'name' => 'Relevant guide', 'page_template' => 'After guide conclusion', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 1, 'first_desktop_after' => 1, 'repeat_mobile_after' => 0, 'repeat_desktop_after' => 0],
            ['placement_key' => 'member_feed', 'name' => 'Member discussion feed', 'page_template' => 'Member dashboard · after 2 mobile / 6 desktop questions', 'enabled' => false, 'mobile_supported' => true, 'desktop_supported' => true, 'first_mobile_after' => 2, 'first_desktop_after' => 6, 'repeat_mobile_after' => 5, 'repeat_desktop_after' => 9],
        ];
    }

    public function down(): void
    {
        // Preserve advertising configuration and uploaded assets if rolled back.
    }
};
