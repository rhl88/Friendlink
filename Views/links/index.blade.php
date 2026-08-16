<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>友情链接管理</title>
    <link rel="stylesheet" href="{{ asset('CmsProUi/component/pear/css/pear.css') }}">
    <link rel="stylesheet" href="{{ asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/admin.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/variables.css') }}">
    <link rel="stylesheet" href="{{ asset('Admin/css/reset.css') }}">
</head>
<body>
<div class="pear-container">
    <div class="layui-card">
        <div class="layui-card-body">
            <form class="layui-form" lay-filter="linkFilter">
                <div class="layui-form-item layui-inline-group">
                    <div class="layui-inline">
                        <label class="layui-form-label">关键词</label>
                        <div class="layui-input-inline" style="width:180px;">
                            <input type="text" name="keyword" placeholder="网站名称/URL" class="layui-input">
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">分组</label>
                        <div class="layui-input-inline" style="width:140px;">
                            <select name="group_id" id="filterGroup">
                                <option value="">全部分组</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">状态</label>
                        <div class="layui-input-inline" style="width:120px;">
                            <select name="status">
                                <option value="">全部状态</option>
                                <option value="0">禁用</option>
                                <option value="1">启用</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <label class="layui-form-label">申请</label>
                        <div class="layui-input-inline" style="width:120px;">
                            <select name="apply_status">
                                <option value="">全部</option>
                                <option value="apply">待审核</option>
                                <option value="approved">已通过</option>
                                <option value="rejected">已拒绝</option>
                            </select>
                        </div>
                    </div>
                    <div class="layui-inline">
                        <button class="layui-btn layui-btn-sm" lay-submit lay-filter="btnSearch"><i class="fa fa-search"></i> 查询</button>
                        <button type="reset" class="layui-btn layui-btn-sm layui-btn-primary"><i class="fa fa-refresh"></i> 重置</button>
                    </div>
                </div>
            </form>
            <table id="link-table" lay-filter="link-table"></table>
        </div>
    </div>
</div>

<script type="text/html" id="link-toolbar">
    <button class="layui-btn layui-btn-sm" lay-event="add"><i class="fa fa-plus"></i> 添加链接</button>
    <button class="layui-btn layui-btn-sm layui-btn-danger" lay-event="batchDel" id="btnBatchDel" style="display:none;"><i class="fa fa-trash"></i> 批量删除</button>
</script>

<script type="text/html" id="link-status-tpl">
@verbatim
{{# if(d.status == 1){ }}
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="link-status" {{ d.status == 1 ? 'checked' : '' }} />
{{# } else { }}
    <input type="checkbox" name="status" value="{{ d.id }}" lay-skin="switch" lay-text="启用|禁用" lay-filter="link-status" {{ d.status == 1 ? 'checked' : '' }} />
{{# } }}
@endverbatim
</script>

<script type="text/html" id="link-apply-tpl">
@verbatim
{{# if(d.apply_status === 'none'){ }}
    <span class="layui-badge layui-bg-gray">后台添加</span>
{{# } else if(d.apply_status === 'apply'){ }}
    <span class="layui-badge layui-bg-blue">待审核</span>
{{# } else if(d.apply_status === 'approved'){ }}
    <span class="layui-badge layui-bg-green">已通过</span>
{{# } else if(d.apply_status === 'rejected'){ }}
    <span class="layui-badge">已拒绝</span>
{{# } }}
@endverbatim
</script>

<script type="text/html" id="link-logo-tpl">
@verbatim
{{# if(d.logo){ }}
    <img src="{{ d.logo }}" style="max-height:30px;max-width:60px;vertical-align:middle;" onerror="this.style.display='none'">
{{# } else { }}
    <span style="color:#999;">无</span>
{{# } }}
@endverbatim
</script>

<script type="text/html" id="link-bar">
@verbatim
{{# if(d.apply_status === 'apply'){ }}
    <a class="layui-btn layui-btn-xs layui-btn-warm" lay-event="review">审核</a>
{{# } }}
    <a class="layui-btn layui-btn-xs" lay-event="edit">编辑</a>
    <a class="layui-btn layui-btn-xs layui-btn-danger" lay-event="del">删除</a>
@endverbatim
</script>

<script src="{{ asset('CmsProUi/component/layui/layui.js') }}"></script>
<script src="{{ asset('CmsProUi/component/pear/pear.js') }}"></script>
<script>
layui.use(['table', 'form', 'jquery', 'layer'], function(){
    var table = layui.table,
        form = layui.form,
        $ = layui.jquery,
        layer = layui.layer;

    $.ajaxSetup({ headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' } });

    $.get('/admin/friendlink/api/groups/all', function(res) {
        if (res.code === 0) {
            (res.data || []).forEach(function(g) {
                $('#filterGroup').append('<option value="'+g.id+'">'+g.name+'</option>');
            });
            form.render('select');
        }
    });

    var cols = [[
        { type: 'checkbox', fixed: 'left' },
        { title: 'ID', field: 'id', align: 'center', width: 70, sort: true },
        { title: 'Logo', field: 'logo', align: 'center', width: 80, templet: '#link-logo-tpl' },
        { title: '网站名称', field: 'title', minWidth: 120 },
        { title: '网站地址', field: 'url', minWidth: 180, templet: function(d){ return '<a href="'+d.url+'" target="_blank" style="color:#1e9fff;">'+d.url+'</a>'; } },
        { title: '分组', field: 'group', align: 'center', width: 100, templet: function(d){ return d.group ? d.group.name : '<span style="color:#999;">未分组</span>'; } },
        { title: '点击', field: 'clicks', align: 'center', width: 70, sort: true },
        { title: '排序', field: 'sort', align: 'center', width: 70, sort: true },
        { title: '申请状态', field: 'apply_status', align: 'center', width: 100, templet: '#link-apply-tpl' },
        { title: '状态', field: 'status', align: 'center', width: 100, templet: '#link-status-tpl' },
        { title: '操作', toolbar: '#link-bar', align: 'center', width: 180, fixed: 'right' }
    ]];

    var inst = table.render({
        elem: '#link-table',
        url: '/admin/friendlink/api/links',
        page: { layout: ['count','prev','page','next','limit'], groups: 5, limit: 15, limits: [10,15,30,50] },
        cols: cols,
        skin: false,
        toolbar: '#link-toolbar',
        defaultToolbar: [{ title:'刷新', layEvent:'refresh', icon:'layui-icon-refresh' }, 'filter', 'print', 'exports'],
        parseData: function(res) {
            return {
                code: res.code === 0 ? 0 : 1,
                msg: res.message || '',
                count: res.data && res.data.pagination ? res.data.pagination.total : 0,
                data: res.data ? res.data.items : []
            };
        }
    });

    form.on('switch(link-status)', function(obj) {
        var id = this.value;
        $.ajax({
            url: '/admin/friendlink/api/links/' + id,
            type: 'PUT',
            contentType: 'application/json',
            data: JSON.stringify({ status: obj.elem.checked ? 1 : 0 }),
            success: function(res) {
                if (res.code === 0) { layer.msg('状态更新成功', {icon:1}); }
                else { layer.msg(res.message, {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render(); }
            },
            error: function() { layer.msg('请求失败', {icon:2}); $(obj.elem).prop('checked', !obj.elem.checked); form.render(); }
        });
    });

    form.on('submit(btnSearch)', function(data) {
        table.reload('link-table', { where: data.field, page: {curr:1} });
        return false;
    });

    table.on('toolbar(link-table)', function(obj) {
        if (obj.event === 'add') {
            openLinkForm();
        } else if (obj.event === 'refresh') {
            table.reload('link-table');
        } else if (obj.event === 'batchDel') {
            var checkStatus = table.checkStatus('link-table');
            var data = checkStatus.data;
            if (data.length === 0) { layer.msg('请选择要删除的链接', {icon:2}); return; }
            layer.confirm('确定删除选中的 ' + data.length + ' 条链接？', {icon:3}, function(idx) {
                layer.close(idx);
                var ids = data.map(function(item){ return item.id; });
                var loadIdx = layer.load();
                $.ajax({
                    url: '/admin/friendlink/api/links/batch',
                    type: 'DELETE',
                    contentType: 'application/json',
                    data: JSON.stringify({ ids: ids }),
                    success: function(res) {
                        layer.close(loadIdx);
                        if (res.code === 0) {
                            layer.msg('批量删除成功', {icon:1}, function(){ table.reload('link-table'); $('#btnBatchDel').hide(); });
                        } else {
                            layer.msg(res.message, {icon:2});
                        }
                    },
                    error: function() { layer.close(loadIdx); layer.msg('请求失败', {icon:2}); }
                });
            });
        }
    });

    // 监听表格选择变化，控制批量删除按钮显示/隐藏
    table.on('checkbox(link-table)', function(obj) {
        var checkStatus = table.checkStatus('link-table');
        $('#btnBatchDel').toggle(checkStatus.data.length > 0);
    });

    table.on('tool(link-table)', function(obj) {
        if (obj.event === 'edit') {
            openLinkForm(obj.data);
        } else if (obj.event === 'review') {
            openReviewDialog(obj.data);
        } else if (obj.event === 'del') {
            layer.confirm('确定删除此链接？', {icon:3}, function(idx) {
                layer.close(idx);
                var loadIdx = layer.load();
                $.ajax({ url:'/admin/friendlink/api/links/'+obj.data.id, type:'DELETE', dataType:'json',
                    success: function(res) {
                        layer.close(loadIdx);
                        if (res.code === 0) { layer.msg('删除成功', {icon:1}, function(){ table.reload('link-table'); }); }
                        else { layer.msg(res.message, {icon:2}); }
                    },
                    error: function() { layer.close(loadIdx); layer.msg('请求失败', {icon:2}); }
                });
            });
        }
    });

    function openLinkForm(data) {
        var isEdit = !!data;
        var title = isEdit ? '编辑链接' : '添加链接';
        var groupOptions = '';

        $.ajax({
            url: '/admin/friendlink/api/groups/all',
            async: false,
            success: function(res) {
                if (res.code === 0) {
                    (res.data || []).forEach(function(g) {
                        var selected = isEdit && data.group_id == g.id ? ' selected' : '';
                        groupOptions += '<option value="'+g.id+'"'+selected+'>'+g.name+'</option>';
                    });
                }
            }
        });

        var html = '<div style="padding:20px;">'
            + '<form class="layui-form" lay-filter="linkForm">'
            + '<div class="layui-form-item"><label class="layui-form-label">网站名称</label><div class="layui-input-block"><input type="text" name="title" lay-verify="required" placeholder="请输入网站名称" class="layui-input" value="'+(isEdit?data.title:'')+'"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">网站地址</label><div class="layui-input-block"><input type="text" name="url" lay-verify="required|url" placeholder="请输入网站地址" class="layui-input" value="'+(isEdit?data.url:'')+'"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">Logo</label><div class="layui-input-block"><input type="text" name="logo" placeholder="Logo图片地址" class="layui-input" value="'+(isEdit&&data.logo?data.logo:'')+'"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">所属分组</label><div class="layui-input-block"><select name="group_id"><option value="">不分组</option>'+groupOptions+'</select></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">网站描述</label><div class="layui-input-block"><textarea name="description" placeholder="网站简短描述" class="layui-textarea" style="height:80px;">'+(isEdit&&data.description?data.description:'')+'</textarea></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">联系邮箱</label><div class="layui-input-block"><input type="text" name="contact_email" placeholder="联系邮箱" class="layui-input" value="'+(isEdit&&data.contact_email?data.contact_email:'')+'"></div></div>'
            + '<div class="layui-form-item"><label class="layui-form-label">排序</label><div class="layui-input-block"><input type="number" name="sort" placeholder="数字越小越靠前" class="layui-input" value="'+(isEdit?data.sort:0)+'"></div></div>'
            + '<div class="layui-form-item" style="text-align:center;margin-top:20px;">'
            + '<button type="button" class="layui-btn" id="btnSubmitLink">提交</button>'
            + '<button type="reset" class="layui-btn layui-btn-primary">重置</button>'
            + '</div>'
            + '</form></div>';

        layer.open({
            type: 1,
            title: title,
            shade: 0.1,
            area: ['550px', '520px'],
            content: html,
            success: function(layero) {
                form.render('select', 'linkForm');
                layero.find('#btnSubmitLink').on('click', function() {
                    var formData = {};
                    layero.find('input[name],select[name],textarea[name]').each(function() {
                        var name = $(this).attr('name');
                        var val = $(this).val();
                        if (name === 'sort') val = parseInt(val) || 0;
                        if (name === 'group_id' && !val) val = null;
                        formData[name] = val;
                    });

                    if (!formData.title) { layer.msg('请输入网站名称', {icon:2}); return; }
                    if (!formData.url) { layer.msg('请输入网站地址', {icon:2}); return; }

                    var ajaxOpts = {
                        contentType: 'application/json',
                        data: JSON.stringify(formData),
                        success: function(res) {
                            if (res.code === 0) {
                                layer.msg(isEdit ? '更新成功' : '创建成功', {icon:1}, function() {
                                    layer.closeAll();
                                    table.reload('link-table');
                                });
                            } else {
                                layer.msg(res.message, {icon:2});
                            }
                        },
                        error: function() { layer.msg('请求失败', {icon:2}); }
                    };

                    if (isEdit) {
                        ajaxOpts.url = '/admin/friendlink/api/links/' + data.id;
                        ajaxOpts.type = 'PUT';
                    } else {
                        ajaxOpts.url = '/admin/friendlink/api/links';
                        ajaxOpts.type = 'POST';
                    }

                    $.ajax(ajaxOpts);
                });
            }
        });
    }

    function openReviewDialog(data) {
        layer.open({
            type: 1,
            title: '审核链接：' + data.title,
            area: ['450px', '350px'],
            content: '<div style="padding:20px;">'
                + '<div style="margin-bottom:10px;"><strong>网站：</strong>' + data.title + '</div>'
                + '<div style="margin-bottom:10px;"><strong>地址：</strong><a href="'+data.url+'" target="_blank">'+data.url+'</a></div>'
                + (data.description ? '<div style="margin-bottom:10px;"><strong>描述：</strong>' + data.description + '</div>' : '')
                + (data.contact_email ? '<div style="margin-bottom:15px;"><strong>邮箱：</strong>' + data.contact_email + '</div>' : '')
                + '<div class="layui-form-item"><label class="layui-form-label">审核备注</label><div class="layui-input-block"><textarea id="reviewNote" placeholder="拒绝时请填写原因" class="layui-textarea" style="height:80px;"></textarea></div></div>'
                + '<div style="text-align:center;margin-top:15px;">'
                + '<button class="layui-btn" id="btnApprove">通过</button> '
                + '<button class="layui-btn layui-btn-danger" id="btnReject">拒绝</button>'
                + '</div></div>',
            success: function(layero) {
                layero.find('#btnApprove').on('click', function() {
                    $.ajax({ url:'/admin/friendlink/api/links/'+data.id+'/review', type:'PUT', contentType:'application/json', data:JSON.stringify({action:'approve'}),
                        success: function(res) { if(res.code===0){layer.msg('审核通过',{icon:1},function(){layer.closeAll();table.reload('link-table');});}else{layer.msg(res.message,{icon:2});} }
                    });
                });
                layero.find('#btnReject').on('click', function() {
                    var note = layero.find('#reviewNote').val();
                    if(!note){layer.msg('请填写拒绝原因',{icon:2});return;}
                    $.ajax({ url:'/admin/friendlink/api/links/'+data.id+'/review', type:'PUT', contentType:'application/json', data:JSON.stringify({action:'reject',apply_note:note}),
                        success: function(res) { if(res.code===0){layer.msg('已拒绝',{icon:1},function(){layer.closeAll();table.reload('link-table');});}else{layer.msg(res.message,{icon:2});} }
                    });
                });
            }
        });
    }
});
</script>
</body>
</html>
