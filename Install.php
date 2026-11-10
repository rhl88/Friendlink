<?php

namespace App\Apps\Friendlink;

use App\Apps\Friendlink\Models\FriendLinkGroup;
use App\Apps\Friendlink\Services\FriendLinkMailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class Install
{
    public function install(): void
    {
        $this->runMigrations();
        $this->seedDefaultGroups();
    }

    public function uninstall(): void
    {
        $this->rollbackMigrations();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
        $this->ensureMailTemplates();
    }

    /**
     * 确保友情链接邮件模板存在（创建到 SMTP邮箱 模板库）
     *
     * 安装阶段不主动建模板：SMTP邮箱 应用可能尚未安装，且用户未必需要邮件通知；
     * 模板在后台「应用设置」开启任一邮件开关时自动创建，此处在升级时补建，
     * 保证已开启过邮件开关的老版本用户升级后模板就绪。
     */
    protected function ensureMailTemplates(): void
    {
        try {
            app(FriendLinkMailService::class)->ensureTemplates();
        } catch (\Throwable $e) {
            Log::warning('[friendlink][install] 升级时创建邮件模板失败', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function seedDefaultGroups(): void
    {
        if (!Schema::hasTable('app_friendlink_groups')) {
            return;
        }

        $groups = [
            ['name' => '默认分组', 'code' => 'default', 'sort' => 0, 'status' => 1],
            ['name' => '合作伙伴', 'code' => 'partner', 'sort' => 1, 'status' => 1],
            ['name' => '推荐站点', 'code' => 'recommend', 'sort' => 2, 'status' => 1],
        ];

        foreach ($groups as $group) {
            if (!FriendLinkGroup::where('code', $group['code'])->exists()) {
                FriendLinkGroup::create($group);
            }
        }
    }

    protected function runMigrations(): void
    {
        $migrationsPath = __DIR__ . '/Migrations';
        $migrationFiles = glob($migrationsPath . '/*.php');

        foreach ($migrationFiles as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (method_exists($migration, 'up')) {
                try {
                    $migration->up();

                    DB::table('migrations')->insert([
                        'migration' => $migrationName,
                        'batch' => DB::table('migrations')->max('batch') + 1,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('应用迁移执行失败', [
                        'app' => 'friendlink',
                        'file' => basename($file),
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    protected function rollbackMigrations(): void
    {
        $migrationsPath = __DIR__ . '/Migrations';
        $migrationFiles = glob($migrationsPath . '/*.php');

        foreach (array_reverse($migrationFiles) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (!DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (method_exists($migration, 'down')) {
                try {
                    $migration->down();

                    DB::table('migrations')->where('migration', $migrationName)->delete();
                } catch (\Throwable $e) {
                    Log::error('Friendlink迁移回滚失败', [
                        'file' => basename($file),
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }
}
