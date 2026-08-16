<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_friendlink_groups')) {
            return;
        }

        Schema::create('app_friendlink_groups', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->string('name', 50)->comment('分组名称');
            $table->string('code', 50)->unique()->comment('分组编码（唯一标识）');
            $table->unsignedInteger('sort')->default(0)->comment('排序值，越小越靠前');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->index('status');
        });
        DB::statement("ALTER TABLE `app_friendlink_groups` COMMENT '友情链接-分组表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_friendlink_groups');
    }
};
