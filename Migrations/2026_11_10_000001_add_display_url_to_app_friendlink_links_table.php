<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 友情链接表新增「显示位置」字段
 *
 * 记录对方站点展示本站链接的页面地址，用于回链检测时按实际展示页面抓取校验；
 * 为空表示展示在对方首页（默认值，检测时抓取站点首页）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_friendlink_links', function (Blueprint $table) {
            $table->string('display_url', 500)
                ->nullable()
                ->default(null)
                ->after('url')
                ->comment('显示位置：对方展示本站链接的页面地址，空=首页');
        });
    }

    public function down(): void
    {
        Schema::table('app_friendlink_links', function (Blueprint $table) {
            $table->dropColumn('display_url');
        });
    }
};
