<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>友情链接 - 应用设置</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
    <style>
        .layui-form-label { white-space: nowrap; }
        .item-tips { font-size: 12px; color: #86909c; line-height: 1.6; margin-top: 4px; }
        .bottom-bar {
            position: fixed; bottom: 0; left: 0; right: 0;
            height: 52px; background: #fff; border-top: 1px solid #e5e6eb;
            text-align: center; z-index: 999;
        }
        .bottom-bar .layui-btn { min-width: 120px; margin-top: 9px; }
        .env-tip {
            padding: 10px 14px; border-radius: 4px; font-size: 13px; margin: 0 0 16px;
        }
        .env-tip.ok { background: #e8ffea; border: 1px solid #aff0b5; color: #0f8f3f; }
        .env-tip.warn { background: #fff7e8; border: 1px solid #ffe4ba; color: #d25f00; }
        .tpl-list { margin: 6px 0 0 0; padding: 0; list-style: none; }
        .tpl-list li { line-height: 1.9; color: #4e5969; font-size: 12px; }
        .tpl-list code {
            background: #f2f3f5; padding: 1px 6px; border-radius: 3px; color: #1d2129;
        }
    </style>
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-header">友情链接 · 应用设置</div>
        <div class="layui-card-body">
            <div class="env-tip" id="envTip" style="display:none;"></div>

            <form class="layui-form" lay-filter="settingForm" onsubmit="return false;">
                <div class="layui-tab layui-tab-brief" lay-filter="settingsTab">
                    <ul class="layui-tab-title">
                        <li class="layui-this">基础设置</li>
                        <li>申请通知</li>
                        <li>邮件通知</li>
                    </ul>
                    <div class="layui-tab-content">

                        {{-- ========== Tab 1：基础设置 ========== --}}
                        <div class="layui-tab-item layui-show">
                            <div class="layui-form-item">
                                <label class="layui-form-label">开启前台申请</label>
                                <div class="layui-input-block" style="padding-top:9px;">
                                    <input type="checkbox" name="enable_apply" lay-skin="switch" lay-text="开启|关闭">
                                    <div class="item-tips">关闭后前台提交的友情链接申请将被拒绝</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">申请需审核</label>
                                <div class="layui-input-block" style="padding-top:9px;">
                                    <input type="checkbox" name="apply_need_review" lay-skin="switch" lay-text="开启|关闭">
                                    <div class="item-tips">开启后前台申请进入待审核状态，需在「链接管理」中审核；关闭后直接按默认状态上线</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">申请检测</label>
                                <div class="layui-input-block" style="padding-top:9px;">
                                    <input type="checkbox" name="apply_detect_link" lay-skin="switch" lay-text="开启|关闭" lay-filter="applyDetect">
                                    <div class="item-tips">
                                        开启后提交申请时先 GET 抓取目标站页面，确认页面中<strong>已存在指向本站的链接</strong>才允许提交。
                                    </div>
                                    <div class="item-tips" style="color:#d25f00;" id="applyDetectTip" hidden>
                                        <i class="fa fa-exclamation-triangle"></i>
                                        抓取目标站会带来 3~6 秒等待；对方站点无法访问、访问超时或未找到本站链接时，申请会被直接拒绝。
                                        适用于要求「先加本站链接再申请」的友链策略。
                                    </div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">新链接默认</label>
                                <div class="layui-input-block">
                                    <div style="width:180px;">
                                        <select name="default_status">
                                            <option value="1">启用</option>
                                            <option value="0">禁用</option>
                                        </select>
                                    </div>
                                    <div class="item-tips">前台申请无需审核、或关闭审核时，新链接采用的状态</div>
                                </div>
                            </div>
                        </div>

                        {{-- ========== Tab 2：申请通知 ========== --}}
                        <div class="layui-tab-item">
                            <div class="layui-form-item">
                                <label class="layui-form-label">开启通知</label>
                                <div class="layui-input-block" style="padding-top:9px;">
                                    <input type="checkbox" name="apply_notify_enable" lay-skin="switch" lay-text="开启|关闭">
                                    <div class="item-tips">前台提交友情链接申请、且需审核时，发送邮件通知站长；依赖「SMTP邮箱」应用发信，可用性见页面顶部提示</div>
                                </div>
                            </div>
                            <div class="layui-form-item">
                                <label class="layui-form-label">通知邮箱</label>
                                <div class="layui-input-block">
                                    <input type="text" name="apply_notify_email" placeholder="admin@example.com" class="layui-input" autocomplete="off" maxlength="100" style="width:400px;">
                                    <div class="item-tips">接收新申请通知的邮箱地址；留空或格式不正确时不发送，并在后台日志中记录</div>
                                </div>
                            </div>
                        </div>

                        {{-- ========== Tab 3：邮件通知 ========== --}}
                        <div class="layui-tab-item">
                            <div class="layui-form-item">
                                <label class="layui-form-label">站点名称</label>
                                <div class="layui-input-block">
                                    <input type="text" name="site_name" placeholder="留空则回退系统应用名称" class="layui-input" autocomplete="off" maxlength="100" style="width:400px;">
                                    <div class="item-tips">邮件模板中 <code>@{{site_name}}</code> 占位符的取值</div>
                                </div>
                            </div>

                            <div class="layui-form-item">
                                <label class="layui-form-label">审核通过发信</label>
                                <div class="layui-input-block" style="padding-top:9px;">
                                    <input type="checkbox" name="mail_audit_approved" lay-skin="switch" lay-text="开启|关闭">
                                    <div class="item-tips">审核通过时自动向链接的「联系邮箱」发送通知邮件；开启后会自动创建友情链接邮件模板</div>
                                </div>
                            </div>

                            <div class="layui-form-item">
                                <label class="layui-form-label">审核拒绝发信</label>
                                <div class="layui-input-block" style="padding-top:9px;">
                                    <input type="checkbox" name="mail_audit_rejected" lay-skin="switch" lay-text="开启|关闭">
                                    <div class="item-tips">审核拒绝时自动发送通知邮件，正文会带上拒绝原因</div>
                                </div>
                            </div>

                            <div class="layui-form-item">
                                <label class="layui-form-label">邮件模板</label>
                                <div class="layui-input-block">
                                    <button type="button" class="layui-btn layui-btn-sm layui-btn-primary" id="btnRebuildTpl">
                                        <i class="fa fa-refresh"></i> 重建友情链接邮件模板
                                    </button>
                                    <div class="item-tips">
                                        模板创建在「SMTP邮箱 → 邮件模板」，可直接在那边编辑主题与正文。本操作仅补齐缺失的模板，不会覆盖已编辑内容。
                                    </div>
                                    <ul class="tpl-list">
                                        <li>新申请通知：<code>friendlink_apply_notify</code>（发给上方「通知邮箱」）</li>
                                        <li>审核通过：<code>friendlink_audit_approved</code></li>
                                        <li>审核未通过：<code>friendlink_audit_rejected</code></li>
                                        <li>链接失效：<code>friendlink_link_invalid</code>（在链接管理「通知」按钮中手动发送）</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- 底部固定保存按钮栏 --}}
    <div class="bottom-bar">
        <button type="button" class="layui-btn layui-btn-normal" id="saveBtn">
            <i class="layui-icon layui-icon-ok"></i> 保存设置
        </button>
    </div>
</div>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['form', 'layer', 'jquery', 'element'], function () {
    var form = layui.form, layer = layui.layer, $ = layui.jquery;
    var API = '/admin/friendlink/api';
    var CSRF = '{{ csrf_token() }}';

    $.ajaxSetup({
        headers: { 'X-CSRF-TOKEN': CSRF },
        statusCode: {
            401: function () {
                layer.msg('登录已过期，请重新登录', { icon: 2, time: 1500 }, function () {
                    top.location.href = '/admin/login';
                });
            }
        }
    });

    // switch 类型的配置键：未勾选时浏览器不提交，提交前需显式转 '1'/'0'
    var switchFields = ['enable_apply', 'apply_need_review', 'apply_detect_link', 'apply_notify_enable', 'mail_audit_approved', 'mail_audit_rejected'];

    // 申请检测开关：开启时展开风险提示，让管理员清楚会有抓取等待与拒绝行为
    function toggleApplyDetectTip(checked) {
        $('#applyDetectTip').prop('hidden', !checked);
    }

    form.on('switch(applyDetect)', function (data) {
        toggleApplyDetectTip(data.elem.checked);
    });

    // ── 读取当前配置并回填 ──
    function loadSettings() {
        $.get(API + '/settings', function (res) {
            if (res.code !== 0 || !res.data) {
                layer.msg(res.message || '加载配置失败', { icon: 2 });
                return;
            }

            var data = res.data;

            $.each(data, function (key, val) {
                // switch 是 checkbox，禁止用 .val() 写值：layui switch 的默认 value 是 'on'，
                // 一旦被 .val('0'/'1') 覆盖，form.val() 取到的就不再是 'on'，
                // 保存时会把「已开启」误判为关闭。switch 状态统一由下方 .prop('checked') 回填。
                if (switchFields.indexOf(key) !== -1) {
                    return;
                }
                $('[name="' + key + '"]').val(val === null ? '' : val);
            });

            $.each(switchFields, function (i, key) {
                $('[name="' + key + '"]').prop('checked', data[key] === '1' || data[key] === 1);
            });

            form.render();

            // 回填后同步检测开关的风险提示
            toggleApplyDetectTip(data.apply_detect_link === '1');

            // 邮件环境提示：SMTP邮箱 未启用时提前告知，避免开开关后才发现发不出去
            var tip = $('#envTip');
            if (data.smtpmail_available === '1') {
                tip.attr('class', 'env-tip ok').html(
                    '<i class="fa fa-check-circle"></i> 已检测到「SMTP邮箱」应用，邮件通知功能可用。'
                );
            } else {
                tip.attr('class', 'env-tip warn').html(
                    '<i class="fa fa-exclamation-circle"></i> 未检测到已启用的「SMTP邮箱」应用，邮件通知暂时无法发出。'
                    + '请先在「应用市场」安装并启用 SMTP邮箱，并配置发信账号。'
                );
            }
            tip.show();
        }).fail(function () {
            layer.msg('加载配置失败', { icon: 2 });
        });
    }

    // ── 保存配置 ──
    $('#saveBtn').on('click', function () {
        var data = form.val('settingForm');
        // switch 直接读原生 checkbox 的 checked 状态归一化，不依赖 form.val() 的取值：
        // layui switch 的 value 可能被回填/浏览器保留为非 'on' 值（如 '0'/'1'），
        // 用 checked 判断才是「开关是否开启」的唯一可靠依据。
        switchFields.forEach(function (key) {
            data[key] = $('[name="' + key + '"]').prop('checked') ? '1' : '0';
        });

        var loading = layer.load();
        $.ajax({
            url: API + '/settings',
            type: 'PUT',
            data: data,
            dataType: 'json',
            success: function (res) {
                layer.close(loading);
                if (res.code === 0) {
                    layer.msg(res.message || '保存成功', { icon: 1, time: 2000 });
                } else {
                    layer.msg(res.message || '保存失败', { icon: 2 });
                }
            },
            error: function (xhr) {
                layer.close(loading);
                if (xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.message) {
                    layer.msg(xhr.responseJSON.message, { icon: 2 });
                } else if (xhr.status !== 401) {
                    layer.msg('请求失败', { icon: 2 });
                }
            }
        });
    });

    // ── 重建邮件模板 ──
    $('#btnRebuildTpl').on('click', function () {
        var loading = layer.load();
        $.post(API + '/settings/templates/rebuild', {}, function (res) {
            layer.close(loading);
            layer.msg(res.message || (res.code === 0 ? '操作完成' : '操作失败'), { icon: res.code === 0 ? 1 : 2 });
        }).fail(function (xhr) {
            layer.close(loading);
            layer.msg(
                (xhr.responseJSON && xhr.responseJSON.message) || '请求失败',
                { icon: 2 }
            );
        });
    });

    loadSettings();
});
</script>
</body>
</html>