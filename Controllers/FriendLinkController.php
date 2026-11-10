<?php

namespace App\Apps\Friendlink\Controllers;

use App\Apps\Friendlink\Services\FriendLinkMailService;
use App\Apps\Friendlink\Services\FriendLinkService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

class FriendLinkController extends Controller
{
    /**
     * Logo 允许的图片扩展名白名单
     *
     * 含 svg：友情链接 Logo 多为站点矢量图标，必须支持。
     * 站点级「图片允许扩展名」（upload_image_extensions）在部分环境未包含 svg，
     * 因此本应用不依赖该全局配置，独立存放并按本白名单校验。
     */
    private const LOGO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg'];

    /**
     * Logo 单文件大小上限（KB）
     */
    private const LOGO_MAX_KB = 2048;

    /**
     * Logo 存储子目录（相对 public/uploads）
     */
    private const LOGO_STORE_DIR = 'friendlink/logo';

    protected FriendLinkService $service;

    protected FriendLinkMailService $mailService;

    public function __construct(FriendLinkService $service, FriendLinkMailService $mailService)
    {
        $this->service = $service;
        $this->mailService = $mailService;
    }

    public function linkIndex()
    {
        return view('friendlink::links.index');
    }

    public function linkList(Request $request)
    {
        $result = $this->service->getLinks($request->all());

        return response()->json($result);
    }

    public function linkShow($id)
    {
        $result = $this->service->getLink($id);

        return response()->json($result);
    }

    public function linkStore(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:100',
            'url' => 'required|url|max:500',
            'display_url' => 'nullable|url|max:500',
            'group_id' => 'nullable|integer',
            'logo' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:100',
        ]);

        $result = $this->service->storeLink($request->all());

        return response()->json($result);
    }

    public function linkUpdate(Request $request, $id)
    {
        $result = $this->service->updateLink($id, $request->all());

        return response()->json($result);
    }

    public function linkDestroy($id)
    {
        $result = $this->service->destroyLink($id);

        return response()->json($result);
    }

    /**
     * 上传友情链接 Logo（支持传统图片格式与 SVG）
     *
     * 独立存储于 public/uploads/friendlink/logo/{Y/m/d}/，返回可直接写入 logo 字段的相对 URL。
     * 不复用系统附件服务：系统上传白名单由「图片允许扩展名」配置决定，默认不含 svg，
     * 而站点 Logo 大量使用矢量图标，本应用需自行保证 svg 可用。
     */
    public function linkLogoUpload(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:' . self::LOGO_MAX_KB,
        ], [
            'file.required' => '请选择要上传的 Logo 文件',
            'file.max' => 'Logo 文件大小不能超过 ' . self::LOGO_MAX_KB . 'KB',
        ]);

        $file = $request->file('file');
        if (! $file instanceof UploadedFile) {
            return response()->json(ApiResponse::error(40001, '未接收到上传文件'));
        }

        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, self::LOGO_EXTENSIONS, true)) {
            return response()->json(ApiResponse::error(
                40001,
                '仅支持 ' . implode(' / ', self::LOGO_EXTENSIONS) . ' 格式的图片'
            ));
        }

        // SVG 需额外校验内容，防止伪装成图片的可执行脚本
        if ($extension === 'svg') {
            $content = (string) file_get_contents($file->getRealPath());
            if (stripos($content, '<svg') === false) {
                return response()->json(ApiResponse::error(40001, 'SVG 文件内容不合法'));
            }

            if (preg_match('/<\s*script|on\w+\s*=|javascript:/i', $content)) {
                return response()->json(ApiResponse::error(40001, 'SVG 内含脚本或事件属性，已拒绝上传'));
            }
        }

        try {
            $relativeDir = self::LOGO_STORE_DIR . '/' . date('Y/m/d');
            $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
            $path = $file->storeAs($relativeDir, $fileName, 'public_uploads');

            if (! $path) {
                return response()->json(ApiResponse::error(50001, 'Logo 保存失败，请检查上传目录权限'));
            }

            return response()->json(ApiResponse::success([
                'url' => '/uploads/' . $path,
                'path' => $path,
                'name' => $file->getClientOriginalName(),
                'extension' => $extension,
            ], '上传成功'));
        } catch (\Throwable $e) {
            return response()->json(ApiResponse::error(50001, 'Logo 上传失败：' . $e->getMessage()));
        }
    }

    /**
     * 手动发送友情链接通知邮件
     *
     * 支持三种场景：invalid（链接失效）/ approved（审核通过）/ rejected（审核失败），
     * 收件人取自链接的 contact_email，正文来自 SMTP邮箱 中对应的 friendlink_* 模板。
     */
    public function linkNotify(Request $request, $id)
    {
        $request->validate([
            'scene' => 'required|in:invalid,approved,rejected',
            'reason' => 'nullable|string|max:200',
        ], [
            'scene.required' => '请选择通知场景',
            'scene.in' => '不支持的通知场景',
        ]);

        $result = $this->service->notifyLink(
            (int) $id,
            (string) $request->input('scene'),
            (string) $request->input('reason', '')
        );

        return response()->json($result);
    }

    public function linkBatchDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $result = $this->service->batchDestroyLinks($request->input('ids'));

        return response()->json($result);
    }

    /**
     * 批量检测友情链接是否回链本站主域名
     */
    public function linkDetect(Request $request)
    {
        $request->validate([
            'ids' => 'nullable|array',
            'ids.*' => 'integer',
        ]);

        $result = $this->service->detectLinks((array) $request->input('ids', []));

        return response()->json($result);
    }

    public function linkReview(Request $request, $id)
    {
        $request->validate([
            'action' => 'required|in:approve,reject',
            'apply_note' => 'nullable|string|max:255',
        ]);

        $result = $this->service->reviewLink($id, $request->all());

        return response()->json($result);
    }

    public function linkClick($id)
    {
        $result = $this->service->incrementClicks($id);

        return response()->json($result);
    }

    public function linkApply(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:100',
            'url' => 'required|url|max:500',
            'display_url' => 'nullable|url|max:500',
            'group_id' => 'nullable|integer',
            'logo' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:100',
        ]);

        $result = $this->service->applyLink($request->all());

        return response()->json($result);
    }

    public function groupIndex()
    {
        return view('friendlink::groups.index');
    }

    public function groupList(Request $request)
    {
        $result = $this->service->getGroups($request->all());

        return response()->json($result);
    }

    public function groupAll()
    {
        $result = $this->service->getAllGroups();

        return response()->json($result);
    }

    public function groupShow($id)
    {
        $result = $this->service->getGroup($id);

        return response()->json($result);
    }

    public function groupStore(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:50',
            'code' => 'required|string|max:50|regex:/^[a-z][a-z0-9_]*$/',
        ]);

        $result = $this->service->storeGroup($request->all());

        return response()->json($result);
    }

    public function groupUpdate(Request $request, $id)
    {
        $result = $this->service->updateGroup($id, $request->all());

        return response()->json($result);
    }

    public function groupDestroy($id)
    {
        $result = $this->service->destroyGroup($id);

        return response()->json($result);
    }
}
