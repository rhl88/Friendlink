<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_friendlink_links')) {
            return;
        }

        Schema::create('app_friendlink_links', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('group_id')->nullable()->comment('分组ID，关联app_friendlink_groups表');
            $table->string('title', 100)->comment('链接标题');
            $table->string('url', 500)->comment('链接地址');
            $table->string('logo', 500)->nullable()->comment('Logo图片URL');
            $table->string('description', 255)->nullable()->comment('链接描述');
            $table->string('contact_email', 100)->nullable()->comment('联系邮箱');
            $table->unsignedInteger('sort')->default(0)->comment('排序值，越小越靠前');
            $table->unsignedInteger('clicks')->default(0)->comment('点击量');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->string('apply_status', 20)->default('none')->comment('申请状态：pending/approved/rejected');
            $table->string('apply_note', 255)->nullable()->comment('申请备注');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('group_id');
            $table->index('status');
            $table->index('apply_status');
        });
        DB::statement("ALTER TABLE `app_friendlink_links` COMMENT '友情链接-链接表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_friendlink_links');
    }
};
